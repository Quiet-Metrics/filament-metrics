<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Api;

use Illuminate\Support\Carbon;

/**
 * La période et la comparaison demandées, validées.
 *
 * Les filtres viennent du navigateur (état Livewire, adresse de la page) :
 * rien n'en part vers l'API ni vers une clé de cache sans passer par ici.
 */
final readonly class Period
{
    public const PRESETS = ['today', 'yesterday', '7d', '30d', 'month', 'last_month', '12m'];

    public const DEFAULT = '30d';

    /** La borne de l'API : au-delà, elle répondrait sur 30 jours sans le dire. */
    private const MAX_DAYS = 760;

    private function __construct(public string $value, public string $compare, private int $days) {}

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public static function fromFilters(?array $filters): self
    {
        $preset = $filters['period'] ?? null;
        $compare = ($filters['compare'] ?? null) === 'year' ? 'year' : 'previous';

        if ($preset === 'custom') {
            $from = self::date($filters['from'] ?? null);
            $to = self::date($filters['to'] ?? null);
            if ($from !== null && $to !== null) {
                [$from, $to] = $from <= $to ? [$from, $to] : [$to, $from];
                // Une fin à venir ferait retomber l'API sur 30 jours.
                $to = min($to, Carbon::today()->toDateString());
                $days = (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
                if ($from <= $to && $days <= self::MAX_DAYS) {
                    return new self("custom:{$from}..{$to}", $compare, $days);
                }
            }
        }

        $preset = in_array($preset, self::PRESETS, true) ? $preset : self::DEFAULT;

        return new self($preset, $compare, match ($preset) {
            'today', 'yesterday' => 1,
            '7d' => 7,
            '12m' => 365,
            default => 31,
        });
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
