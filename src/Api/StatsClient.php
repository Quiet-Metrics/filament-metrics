<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Api;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use SensitiveParameter;
use Throwable;

/**
 * L'API de lecture d'un seul site, côté serveur.
 *
 * Le jeton vient de la configuration et ne quitte jamais le serveur, ni dans
 * une page ni dans une clé de cache. Toute lecture rend un tableau qui porte
 * `status` : `ok`, `not_configured`, `insecure` (adresse hors https),
 * `rejected` (401, 404), une valeur de REFUSALS ou `forbidden` (403),
 * `unreadable` (422 : dates ou filtre hors de ce que l'API peut lire),
 * `whole_site` (chiffre sans détail par filtre), `busy` (plafond d'appels du
 * plugin atteint) ou `unavailable`. Jamais le corps d'une erreur.
 */
final class StatsClient
{
    public const CACHE_SECONDS = 600;

    /** Le temps réel, relu chaque minute par la page ouverte. */
    public const REALTIME_CACHE_SECONDS = 50;

    /** Un service en panne ne doit pas coûter son délai à chaque affichage. */
    public const FAILURE_CACHE_SECONDS = 60;

    /** Les trois quarts de ce que l'API accorde à un jeton : une page en demande neuf, un filtre sept. */
    public const CALLS_PER_MINUTE = 90;

    /** Service en panne : les derniers chiffres servent encore, jusqu'à six fois leur durée (une heure, cinq minutes en temps réel). */
    private const KEPT_FACTOR = 6;

    /** Plus long que le délai d'un appel, pour ne pas libérer la place avant sa fin. */
    private const LOCK_SECONDS = 10;

    /** Bien au-delà d'une réponse normale : une réponse démesurée ne doit pas remplir la page. */
    private const MAX_ROWS = 500;

    private const MAX_LABEL = 300;

    /** `reason` d'un refus de l'API => statut. */
    private const REFUSALS = [
        'terms_acceptance_required' => 'terms',
        'plan_required' => 'plan',
        'site_not_covered' => 'scope',
        'seo_not_allowed' => 'seo_denied',
        'account_closed' => 'account',
        'seo_unavailable' => 'switched_off',
    ];

    public const SEVERITIES = ['critical', 'warning', 'opportunity'];

    /** Où en est la Search Console du site ; seul `ready` porte des chiffres. */
    private const GOOGLE_STATES = ['disconnected', 'broken', 'no_property', 'importing', 'ready'];

    /** Le plus que l'API rend pour une liste SEO. */
    public const SEO_ROWS = 200;

    /** Les mesures de `summary`, celles que la page affiche. */
    public const METRICS = ['visitors', 'pageviews', 'sessions', 'bounce_rate', 'avg_duration'];

    public function __construct(private readonly Config $config, private readonly Cache $cache, private readonly RateLimiter $limiter) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Period $period): array
    {
        return $this->read('summary', ['period' => $period->value, 'compare' => $period->compare] + $period->query(), static function (array $body): ?array {
            $from = Period::date($body['period']['from'] ?? null);
            $to = Period::date($body['period']['to'] ?? null);
            if ($from === null || $to === null || ! is_array($body['kpis'] ?? null)) {
                return null;
            }

            // Une fenêtre non mesurée n'est pas une base de comparaison.
            $measured = ($body['comparison']['measured'] ?? true) !== false;

            $kpis = [];
            foreach (self::METRICS as $metric) {
                $kpis[$metric] = [
                    'value' => self::number($body['kpis'][$metric] ?? null),
                    'previous' => $measured ? self::number($body['previous'][$metric] ?? null) : null,
                ];
            }

            return [
                'site' => is_string($body['site'] ?? null) ? $body['site'] : '',
                'from' => $from,
                'to' => $to,
                'kpis' => $kpis,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function timeseries(Period $period): array
    {
        $query = array_filter(['period' => $period->value, 'granularity' => $period->granularity()]) + $period->query();

        return $this->read('timeseries', $query, static function (array $body): ?array {
            $points = [];
            foreach (self::rows($body['data'] ?? null) as $point) {
                $date = $point['date'] ?? null;
                if (Period::date($date) !== null && strtotime($date) !== false) {
                    $points[] = [
                        'date' => $date,
                        'visitors' => (int) self::number($point['visitors'] ?? null),
                        'pageviews' => (int) self::number($point['pageviews'] ?? null),
                        'sessions' => (int) self::number($point['sessions'] ?? null),
                    ];
                }
            }

            $granularity = is_string($body['granularity'] ?? null) ? $body['granularity'] : 'day';

            return ['granularity' => $granularity, 'points' => $granularity === 'hour' ? self::withoutHoursToCome($points) : $points];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function breakdown(Period $period, string $dimension, int $limit): array
    {
        return $this->read('breakdown', ['period' => $period->value, 'dimension' => $dimension, 'limit' => $limit] + $period->query(), static function (array $body) use ($limit): ?array {
            $rows = [];
            foreach (array_slice(self::rows($body['data'] ?? null), 0, $limit) as $row) {
                $rows[] = ['label' => self::label($row['label'] ?? null), 'value' => (int) self::number($row['value'] ?? null)];
            }

            return ['rows' => $rows, 'capped' => (bool) ($body['capped']['any'] ?? false)];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function goals(Period $period): array
    {
        // L'API refuse ce filtre : les conversions ne sont comptées que pour le site entier.
        if ($period->where !== []) {
            return ['status' => 'whole_site'];
        }

        return $this->read('goals', ['period' => $period->value, 'compare' => $period->compare], static function (array $body): ?array {
            $measured = ($body['comparison']['measured'] ?? true) !== false;

            $goals = [];
            foreach (self::rows($body['goals'] ?? null) as $goal) {
                if (is_string($goal['name'] ?? null)) {
                    $goals[] = [
                        'name' => mb_substr($goal['name'], 0, self::MAX_LABEL),
                        'value' => (int) self::number($goal['conversions'] ?? null),
                        'rate' => self::number($goal['conversion_rate'] ?? null),
                        'previous' => $measured ? self::number($goal['previous_conversions'] ?? null) : null,
                    ];
                }
            }

            return ['goals' => $goals];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function realtime(): array
    {
        return $this->read('realtime', [], static function (array $body): ?array {
            $visitors = self::number($body['visitors'] ?? null);

            return $visitors === null ? null : ['visitors' => (int) $visitors];
        }, self::REALTIME_CACHE_SECONDS);
    }

    /**
     * L'état SEO du site : `analysed` faux tant qu'aucune analyse n'a abouti.
     *
     * @return array<string, mixed>
     */
    public function seo(): array
    {
        return $this->read('seo', [], static function (array $body): ?array {
            if (! is_bool($body['analysed'] ?? null)) {
                return null;
            }

            $declining = [];
            foreach (self::rows($body['declining'] ?? null) as $row) {
                $windows = is_array($row['windows'] ?? null) ? array_map(self::number(...), array_values($row['windows'])) : [];
                if (count($windows) === 3 && ! in_array(null, $windows, true)) {
                    $declining[] = ['label' => self::label($row['path'] ?? null), 'windows' => $windows];
                }
            }

            return [
                'site' => is_string($body['site'] ?? null) ? $body['site'] : '',
                'analysed' => $body['analysed'],
                'verified' => ($body['verification'] ?? null) === null,
                'finished_at' => self::dateTime($body['last_crawl']['finished_at'] ?? null),
                'pages' => self::number($body['last_crawl']['pages_crawled'] ?? null),
                'errors' => self::number($body['pages']['error'] ?? null),
                'score' => self::number($body['score'] ?? null),
                'history' => array_values(array_filter(array_map(static fn (array $point): int|float|null => self::number($point['score'] ?? null), self::rows($body['score_history'] ?? null)), is_numeric(...))),
                'issues' => array_map(static fn (string $severity): int => (int) self::number($body['open_issues'][$severity] ?? null), array_combine(self::SEVERITIES, self::SEVERITIES)),
                'landings' => self::number($body['search_landings_30d'] ?? null),
                // Null : trop peu d'historique pour le dire, et non « aucune page ne recule ».
                'declining' => is_array($body['declining'] ?? null) ? $declining : null,
            ];
        });
    }

    /** `ok`, un échec de lecture, ou pourquoi le site n'a pas encore d'état SEO. */
    public function seoStatus(): string
    {
        $seo = $this->seo();

        return match (true) {
            $seo['status'] !== 'ok' || $seo['analysed'] => $seo['status'],
            $seo['verified'] => 'not_analysed',
            default => 'not_verified',
        };
    }

    /**
     * Les problèmes ouverts, du plus urgent au moins urgent, dans la langue du panel.
     *
     * @return array<string, mixed>
     */
    public function seoIssues(): array
    {
        return $this->read('seo/issues', ['limit' => self::SEO_ROWS], static fn (array $body): ?array => is_array($body['data'] ?? null) ? [
            'total' => (int) self::number($body['total'] ?? null),
            'rows' => array_map(static fn (array $row): array => [
                'severity' => in_array($row['severity'] ?? null, self::SEVERITIES, true) ? $row['severity'] : 'opportunity',
                'label' => (string) self::label($row['label'] ?? null),
                'advice' => is_string($row['advice'] ?? null) ? mb_substr($row['advice'], 0, 1000) : '',
                'path' => self::label($row['path'] ?? null),
                'views' => (int) self::number($row['views_30d'] ?? null),
            ], self::rows($body['data'])),
        ] : null, language: app()->getLocale());
    }

    /**
     * Ce qui a changé sur le site en trente jours, vu par les analyses.
     *
     * @return array<string, mixed>
     */
    public function seoChanges(): array
    {
        return $this->read('seo/changes', ['days' => 30, 'limit' => self::SEO_ROWS], static fn (array $body): ?array => is_array($body['data'] ?? null) ? [
            'rows' => array_map(static fn (array $row): array => [
                'date' => self::dateTime($row['detected_at'] ?? null),
                'label' => (string) self::label($row['label'] ?? null),
                'path' => self::label($row['path'] ?? null),
                'before' => self::label($row['before_text'] ?? null),
                'after' => self::label($row['after_text'] ?? null),
            ], self::rows($body['data'])),
        ] : null, language: app()->getLocale());
    }

    /**
     * Les positions dans Google d'après la Search Console, par requête ou par
     * page. Sans chiffre à lire, `status` dit où en est la connexion, ou
     * `not_published` : Google rend ses jours avec deux à trois jours de retard.
     *
     * @param  array<string, mixed>|null  $filters
     * @return array<string, mixed>
     */
    public function searchConsole(?array $filters): array
    {
        $period = Period::fromFilters($filters);
        $dimension = ($filters['google'] ?? null) === 'page' ? 'page' : 'query';

        $google = $this->read('search-console', ['period' => $period->value, 'dimension' => $dimension, 'limit' => self::SEO_ROWS], static function (array $body): ?array {
            if (! in_array($body['state'] ?? null, self::GOOGLE_STATES, true)) {
                return null;
            }

            $figures = static fn (mixed $totals): array => array_map(
                static fn (string $metric): int|float|null => self::number(is_array($totals) ? $totals[$metric] ?? null : null),
                ['clicks' => 'clicks', 'impressions' => 'impressions', 'ctr' => 'ctr', 'position' => 'position'],
            );
            $listed = static fn (mixed $rows, string $label): array => array_map(static fn (array $row): array => [
                'label' => (string) self::label($row[$label] ?? null),
                ...$figures($row),
                'previous' => self::number($row['previous_position'] ?? null),
            ], self::rows($rows));

            return [
                'site' => is_string($body['site'] ?? null) ? $body['site'] : '',
                'state' => $body['state'],
                'through' => Period::date($body['data_through'] ?? null),
                'from' => Period::date($body['period']['from'] ?? null),
                'to' => Period::date($body['period']['to'] ?? null),
                'totals' => $figures($body['totals'] ?? null),
                'previous' => $figures($body['previous_totals'] ?? null),
                'rows' => $listed($body['data'] ?? null, 'value'),
                'up' => $listed($body['movers']['up'] ?? null, 'label'),
                'down' => $listed($body['movers']['down'] ?? null, 'label'),
            ];
        });

        return match (true) {
            $google['status'] !== 'ok' => $google,
            $google['state'] !== 'ready' => ['status' => $google['state']],
            $google['from'] === null || $google['to'] === null || $google['through'] === null => ['status' => 'not_published'],
            default => $google,
        };
    }

    /** Une page de l'espace client de la plateforme, ou null si l'adresse n'est pas sûre. */
    public function dashboardUrl(string $path = ''): ?string
    {
        $origin = $this->origin();

        return $origin !== null && self::isSecure($origin) ? $origin.'/app'.$path : null;
    }

    /**
     * Évolution en pourcentage entier, ou null quand il n'y a rien à comparer :
     * jamais un -100 % fabriqué depuis un vide.
     */
    public static function change(int|float|null $current, int|float|null $previous): ?int
    {
        return $current === null || $previous === null || (float) $previous === 0.0
            ? null
            : (int) round(($current - $previous) / $previous * 100);
    }

    /**
     * @param  array<string, int|string>  $query
     * @param  callable(array<mixed>): ?array<string, mixed>  $shape  null : réponse 200 malformée
     * @return array<string, mixed>
     */
    private function read(string $endpoint, array $query, callable $shape, int $ttl = self::CACHE_SECONDS, ?string $language = null): array
    {
        $publicKey = trim((string) $this->config->get('quiet-metrics-filament.public_key'));
        $token = trim((string) $this->config->get('quiet-metrics-filament.read_token'));
        $origin = $this->origin();

        if ($publicKey === '' || $token === '' || $origin === null) {
            return ['status' => 'not_configured'];
        }
        if (! self::isSecure($origin)) {
            return ['status' => 'insecure'];
        }

        // Empreinte et non jeton en clair : lire le cache ne doit pas suffire
        // à l'obtenir.
        $key = 'quiet-metrics-filament:v3:'.hash('sha256', serialize([$origin, $publicKey, $token, $endpoint, $query, $language]));

        $known = $this->known($key);
        if ($known !== null && $known['until'] > now()->getTimestamp()) {
            return $known['result'];
        }

        // Un seul appel à la fois pour un même chiffre : les autres reçoivent
        // le chiffre connu, ou attendent celui qui arrive.
        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock($key.':lock', self::LOCK_SECONDS) : null;
        try {
            $isBusy = $lock?->get() === false;
        } catch (Throwable) {
            // Cache en base sans table `cache_locks` : mieux vaut un appel en double qu'un panel en panne.
            [$lock, $isBusy] = [null, false];
        }
        if ($isBusy) {
            return $known['result'] ?? $this->awaited($key);
        }

        try {
            $known = $this->known($key);
            if ($known !== null && $known['until'] > now()->getTimestamp()) {
                return $known['result'];
            }

            // Compté avant l'envoi : des appels lents et simultanés passeraient sinon le plafond.
            // Un cache qui refuse l'écriture (SQLite occupé par un autre widget) ne compte pas l'appel : la limite de l'API reste.
            $calls = rescue(fn (): int => $this->limiter->increment('quiet-metrics-filament:calls:'.hash('sha256', $token)), 0, report: false);
            $result = $calls <= self::CALLS_PER_MINUTE
                ? $this->fetch($origin.'/api/v1/stats/'.rawurlencode($publicKey).'/'.$endpoint, $token, $query, $shape, $language)
                : ['status' => 'busy'];

            return $this->remember($key, $result, $known, $ttl);
        } finally {
            // Un verrou qu'on ne peut pas rendre expire seul : le chiffre lu, lui, est bon.
            rescue(fn () => $lock?->release(), report: false);
        }
    }

    /**
     * Le chiffre qu'un autre est en train de lire, un peu plus que le délai d'un appel.
     *
     * @return array<string, mixed>
     */
    private function awaited(string $key): array
    {
        for ($i = 0; $i < 60; $i++) {
            Sleep::usleep(100_000);
            if (($known = $this->known($key)) !== null) {
                return $known['result'];
            }
        }

        return ['status' => 'unavailable'];
    }

    /**
     * Une panne ne remplace pas un chiffre connu, tant qu'il est gardé. Un
     * refus, si : un jeton révoqué ne doit plus rien montrer.
     *
     * @param  array<string, mixed>  $result
     * @param  array{result: array<string, mixed>, until: int, expires: int}|null  $known
     * @return array<string, mixed>
     */
    private function remember(string $key, array $result, ?array $known, int $ttl): array
    {
        $now = now()->getTimestamp();
        $entry = match (true) {
            $result['status'] === 'ok' => ['result' => $result, 'until' => $now + $ttl, 'expires' => $now + $ttl * self::KEPT_FACTOR],
            in_array($result['status'], ['unavailable', 'busy'], true) && ($known['result']['status'] ?? null) === 'ok' => ['until' => $now + self::FAILURE_CACHE_SECONDS] + $known,
            default => ['result' => $result, 'until' => $now + self::FAILURE_CACHE_SECONDS, 'expires' => $now + self::FAILURE_CACHE_SECONDS],
        };

        // Non gardé, le chiffre lu reste bon à montrer.
        rescue(fn () => $this->cache->put($key, $entry, $entry['expires'] - $now), report: false);

        return $entry['result'];
    }

    /**
     * @return array{result: array<string, mixed>, until: int, expires: int}|null
     */
    private function known(string $key): ?array
    {
        $entry = rescue(fn () => $this->cache->get($key), report: false);

        return is_array($entry) && isset($entry['result'], $entry['until'], $entry['expires']) ? $entry : null;
    }

    /**
     * @param  array<string, int|string>  $query
     * @param  callable(array<mixed>): ?array<string, mixed>  $shape
     * @return array<string, mixed>
     */
    private function fetch(string $url, #[SensitiveParameter] string $token, array $query, callable $shape, ?string $language): array
    {
        try {
            // Pas de redirection suivie : elle emporterait le jeton ailleurs.
            $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(5)->withHeaders(array_filter(['Accept-Language' => $language]))->get($url, $query);
            $body = $response->json();
            $data = $response->successful() && is_array($body) ? $shape($body) : null;
        } catch (Throwable) {
            return ['status' => 'unavailable'];
        }

        if (in_array($response->status(), [401, 403, 404], true)) {
            $reason = is_array($body) ? $body['reason'] ?? null : null;

            return ['status' => (is_string($reason) ? self::REFUSALS[$reason] ?? null : null) ?? ($response->status() === 403 ? 'forbidden' : 'rejected')];
        }
        if ($response->status() === 422) {
            return ['status' => 'unreadable'];
        }

        return $data === null ? ['status' => 'unavailable'] : ['status' => 'ok'] + $data;
    }

    private function origin(): ?string
    {
        $parts = parse_url((string) $this->config->get('quiet-metrics-filament.endpoint'));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** Le jeton ne part jamais en clair, sauf vers la machine elle-même. */
    private static function isSecure(string $origin): bool
    {
        return str_starts_with($origin, 'https://') || preg_match('~^http://(localhost|127\.0\.0\.1)(:\d+)?$~D', $origin) === 1;
    }

    /**
     * L'API rend les 24 heures du jour, à zéro pour celles qui n'ont pas eu
     * lieu : tracées, elles feraient une fausse chute. Elle ne dit pas le
     * fuseau du site, donc on retire les heures vides de la fin tant que la
     * journée peut encore courir quelque part (UTC-12).
     *
     * @param  list<array{date: string, visitors: int, pageviews: int, sessions: int}>  $points
     * @return list<array{date: string, visitors: int, pageviews: int, sessions: int}>
     */
    private static function withoutHoursToCome(array $points): array
    {
        while (count($points) > 1
            && ($last = $points[array_key_last($points)])['pageviews'] === 0
            && $last['visitors'] === 0
            && Carbon::parse($last['date'], 'UTC')->addHours(12)->isFuture()) {
            array_pop($points);
        }

        return $points;
    }

    private static function label(mixed $value): ?string
    {
        return is_scalar($value) ? mb_substr((string) $value, 0, self::MAX_LABEL) : null;
    }

    /** Une date avec ou sans heure, que Carbon saura lire ; null sinon. */
    private static function dateTime(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 40 && Period::date(substr($value, 0, 10)) !== null && strtotime($value) !== false ? $value : null;
    }

    /** Null aussi hors bornes : aucune mesure n'est négative, et un entier trop grand ne se convertit pas. */
    private static function number(mixed $value): int|float|null
    {
        return (is_int($value) || is_float($value)) && $value >= 0 && $value <= 1e12 ? $value : null;
    }

    /**
     * @return list<array<mixed>>
     */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_slice(array_values(array_filter($value, is_array(...))), 0, self::MAX_ROWS) : [];
    }
}
