<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Les indicateurs de la période, comparés, et les visiteurs en ligne. */
class AudienceOverview extends StatsOverviewWidget
{
    use ReadsStats;

    // Seul le temps réel est relu : le reste vient du cache dix minutes.
    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $summary = $this->stats()->summary($this->period());
        if ($summary['status'] !== 'ok') {
            return [];
        }

        $realtime = $this->stats()->realtime();
        $series = $this->stats()->timeseries($this->period());
        $points = $series['points'] ?? [];
        $label = static fn (string $metric): string => Labels::text('metrics.'.($metric === 'visitors' && $summary['from'] !== $summary['to'] ? 'visitors_summed' : $metric));

        $stats = [Stat::make(Labels::text('metrics.online'), Labels::number($realtime['visitors'] ?? null))->description(Labels::text('online_help'))];

        foreach (['visitors', 'pageviews', 'sessions', 'bounce_rate', 'avg_duration'] as $metric) {
            ['value' => $value, 'previous' => $previous] = $summary['kpis'][$metric];

            $stat = Stat::make($label($metric), match ($metric) {
                'bounce_rate' => $value === null ? Labels::number(null) : Labels::text('percent', ['value' => Labels::number($value, 1)]),
                'avg_duration' => Labels::duration($value),
                default => Labels::number($value),
            });

            if (count($points) > 1 && isset($points[0][$metric])) {
                $stat->chart(array_column($points, $metric));
            }

            $stats[] = $this->compared($stat, $metric, $value, $previous);
        }

        return $stats;
    }

    public function getDescription(): ?string
    {
        // Sur la page Audience, un échec remplace les widgets : ceci sert au
        // widget posé seul sur un autre tableau de bord.
        $status = $this->stats()->summary($this->period())['status'];

        return $status === 'ok' ? null : Labels::text('status.'.$status);
    }

    private function compared(Stat $stat, string $metric, int|float|null $value, int|float|null $previous): Stat
    {
        // Un taux se compare en points, pas en pourcentage de pourcentage.
        $isRate = $metric === 'bounce_rate';
        $change = $isRate
            ? ($value === null || $previous === null ? null : round($value - $previous, 1))
            : StatsClient::change($value, $previous);

        $base = Labels::text('bases.'.$this->period()->compare);

        if ($change === null) {
            return $stat->description(Labels::text('no_comparison'));
        }
        if ((float) $change === 0.0) {
            return $stat->description(Labels::text('flat', ['base' => $base]));
        }

        $isUp = $change > 0;

        return $stat
            ->description(Labels::text($isRate ? 'change_points' : 'change', ['sign' => $isUp ? '+' : '-', 'value' => Labels::number(abs($change), 1), 'base' => $base]))
            ->descriptionIcon($isUp ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            // Un taux de rebond qui monte est une mauvaise nouvelle.
            ->color($isUp !== $isRate ? 'success' : 'danger');
    }
}
