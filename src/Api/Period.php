<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Api;

use Illuminate\Support\Carbon;

/**
 * La période, la comparaison et les filtres demandés, validés.
 *
 * Les filtres viennent du navigateur (état Livewire, adresse de la page) :
 * rien n'en part vers l'API ni vers une clé de cache sans passer par ici.
 */
final readonly class Period
{
    public const PRESETS = ['today', 'yesterday', '7d', '30d', 'month', 'last_month', '12m'];

    public const DEFAULT = '30d';

    /** Ce que l'API sait filtrer, moins les événements : une page vue n'en porte pas. */
    private const FILTERABLE = ['page', 'channel', 'referrer', 'source', 'medium', 'campaign', 'country', 'region', 'lang', 'device', 'browser', 'os'];

    /** Un tableau de bord hôte a ses propres filtres, `source` ou `country` par exemple : ceux du plugin s'en distinguent. */
    public const FILTER_PREFIX = 'qm_';

    private const MAX_FILTER = 300;

    /** La borne de l'API : au-delà, elle répondrait sur 30 jours sans le dire. */
    private const MAX_DAYS = 760;

    /** @param array<string, string> $where dimension => valeur */
    private function __construct(public string $value, public string $compare, private int $days, public array $where) {}

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public static function fromFilters(?array $filters): self
    {
        $preset = $filters['period'] ?? null;
        $compare = ($filters['compare'] ?? null) === 'year' ? 'year' : 'previous';
        $where = [];
        foreach (self::FILTERABLE as $dimension) {
            $value = $filters[self::FILTER_PREFIX.$dimension] ?? null;
            if (self::canFilter($dimension, $value)) {
                $where[$dimension] = $value;
            }
        }

        if ($preset === 'custom') {
            $from = self::date($filters['from'] ?? null);
            $to = self::date($filters['to'] ?? null);
            if ($from !== null && $to !== null) {
                [$from, $to] = $from <= $to ? [$from, $to] : [$to, $from];
                // Une fin à venir ferait retomber l'API sur 30 jours.
                $to = min($to, Carbon::today()->toDateString());
                $days = (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
                if ($from <= $to && $days <= self::MAX_DAYS) {
                    return new self("custom:{$from}..{$to}", $compare, $days, $where);
                }
            }
        }

        $preset = in_array($preset, self::PRESETS, true) ? $preset : self::DEFAULT;

        return new self($preset, $compare, match ($preset) {
            'today', 'yesterday' => 1,
            '7d' => 7,
            '12m' => 365,
            default => 31,
        }, $where);
    }

    /**
     * Une valeur que l'API relira telle quelle : le « ; » y sépare les filtres,
     * et un libellé coupé à l'affichage ne désignerait plus rien.
     */
    public static function canFilter(string $dimension, mixed $value): bool
    {
        return in_array($dimension, self::FILTERABLE, true)
            && is_string($value)
            && preg_match('/^[^;\p{Cc}]{1,'.(self::MAX_FILTER - 1).'}$/Du', $value) === 1
            && ! in_array($value, ['(none)', '~autres', '??'], true);
    }

    /** @return array{filters?: string} */
    public function query(): array
    {
        $pairs = array_map(static fn (string $key, string $value): string => $key.':'.$value, array_keys($this->where), $this->where);

        return $pairs === [] ? [] : ['filters' => implode(';', $pairs)];
    }

    /** Faux quand l'API a servi d'autres dates que celles choisies. */
    public function isServedBy(string $from, string $to): bool
    {
        return ! str_starts_with($this->value, 'custom:') || $this->value === "custom:{$from}..{$to}";
    }

    /** Le pas de la courbe ; null laisse l'API servir les heures d'une journée seule. */
    public function granularity(): ?string
    {
        return match (true) {
            $this->days === 1 => null,
            $this->days <= 92 => 'day',
            $this->days <= 366 => 'week',
            default => 'month',
        };
    }

    /** `AAAA-MM-JJ` d'une date réelle, ou null. Le sélecteur peut y joindre une heure. */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T][\d:.]+)?$/D', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }
}
