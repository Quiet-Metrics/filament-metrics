<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget\Stat;
use QuietMetrics\Filament\Labels;

/** L'évolution écrite sous un chiffre, en toutes lettres et pas seulement en couleur. */
trait ComparesFigures
{
    private static function difference(int|float|null $value, int|float|null $previous): ?float
    {
        return $value === null || $previous === null ? null : round($value - $previous, 1);
    }

    private function withChange(Stat $stat, int|float|null $change, string $text, bool $isLowerBetter = false, ?string $compare = null): Stat
    {
        $base = Labels::text('bases.'.($compare ?? $this->period()->compare));

        if ($change === null) {
            return $stat->description(Labels::text('no_comparison'));
        }
        if ((float) $change === 0.0) {
            return $stat->description(Labels::text('flat', ['base' => $base]));
        }

        $isUp = $change > 0;

        return $stat
            ->description(Labels::text($text, ['sign' => $isUp ? '+' : '-', 'value' => Labels::number(abs($change), 1), 'base' => $base]))
            ->descriptionIcon($isUp ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($isUp !== $isLowerBetter ? 'success' : 'danger');
    }
}
