<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Api;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * L'API de lecture d'un seul site, côté serveur.
 *
 * Le jeton vient de la configuration et ne quitte jamais le serveur, ni dans
 * une page ni dans une clé de cache. Toute lecture rend un tableau qui porte
 * `status` : `ok`, `not_configured`, `insecure` (adresse hors https),
 * `rejected` (401, 404), `terms` (nouvelle version des conditions à accepter),
 * `forbidden` (autre 403) ou `unavailable`. Jamais le corps d'une erreur.
 */
final class StatsClient
{
    /** L'API compte 120 requêtes par minute et par jeton. */
    public const CACHE_SECONDS = 600;

    /** Le temps réel, relu chaque minute par la page ouverte. */
    public const REALTIME_CACHE_SECONDS = 50;

    /** Un service en panne ne doit pas coûter son délai à chaque affichage. */
    public const FAILURE_CACHE_SECONDS = 60;

    /** Bien au-delà d'une réponse normale : une réponse démesurée ne doit pas remplir la page. */
    private const MAX_ROWS = 500;

    private const MAX_LABEL = 300;

    /** Les mesures de `summary`, celles que la page affiche. */
    public const METRICS = ['visitors', 'pageviews', 'sessions', 'bounce_rate', 'avg_duration'];

    public function __construct(private readonly Config $config, private readonly Cache $cache) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Period $period): array
    {
        return $this->read('summary', ['period' => $period->value, 'compare' => $period->compare], static function (array $body): ?array {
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
        $query = array_filter(['period' => $period->value, 'granularity' => $period->granularity()]);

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
        return $this->read('breakdown', ['period' => $period->value, 'dimension' => $dimension, 'limit' => $limit], static function (array $body) use ($limit): ?array {
            $rows = [];
            foreach (array_slice(self::rows($body['data'] ?? null), 0, $limit) as $row) {
                $label = $row['label'] ?? null;
                $rows[] = ['label' => is_scalar($label) ? mb_substr((string) $label, 0, self::MAX_LABEL) : null, 'value' => (int) self::number($row['value'] ?? null)];
            }

            return ['rows' => $rows, 'capped' => (bool) ($body['capped']['any'] ?? false)];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function goals(Period $period): array
    {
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

    /** L'espace client de la plateforme, ou null si l'adresse n'est pas sûre. */
    public function dashboardUrl(): ?string
    {
        $origin = $this->origin();

        return $origin !== null && self::isSecure($origin) ? $origin.'/app' : null;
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
    private function read(string $endpoint, array $query, callable $shape, int $ttl = self::CACHE_SECONDS): array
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
        $key = 'quiet-metrics-filament:'.hash('sha256', serialize([$origin, $publicKey, $token, $endpoint, $query]));

        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $result = $this->fetch($origin.'/api/v1/stats/'.rawurlencode($publicKey).'/'.$endpoint, $token, $query, $shape);

        // shortcut: ni verrou ni dernière bonne valeur gardée, à ajouter si des
        // dizaines de personnes ouvrent la page à la même seconde.
        $this->cache->put($key, $result, $result['status'] === 'ok' ? $ttl : self::FAILURE_CACHE_SECONDS);

        return $result;
    }

    /**
     * @param  array<string, int|string>  $query
     * @param  callable(array<mixed>): ?array<string, mixed>  $shape
     * @return array<string, mixed>
     */
    private function fetch(string $url, #[SensitiveParameter] string $token, array $query, callable $shape): array
    {
        try {
            // Pas de redirection suivie : elle emporterait le jeton ailleurs.
            $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(5)->get($url, $query);
            $body = $response->json();
            $data = $response->successful() && is_array($body) ? $shape($body) : null;
        } catch (Throwable) {
            return ['status' => 'unavailable'];
        }

        if (in_array($response->status(), [401, 404], true)) {
            return ['status' => 'rejected'];
        }
        if ($response->status() === 403) {
            return ['status' => is_array($body) && ($body['reason'] ?? null) === 'terms_acceptance_required' ? 'terms' : 'forbidden'];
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
