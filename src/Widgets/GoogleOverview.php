<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Clics, impressions, taux de clic et position moyenne dans Google. */
class GoogleOverview extends StatsOverviewWidget
{
    use ComparesFigures;
    use ReadsSeo;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $google = $this->stats()->searchConsole($this->pageFilters);
        if ($google['status'] !== 'ok') {
            return [];
        }

        $stats = [];
        foreach ($google['totals'] as $metric => $value) {
            $previous = $google['previous'][$metric];
            $stat = Stat::make(Labels::text('google.metrics.'.$metric), $metric === 'ctr' && $value !== null
                ? Labels::text('percent', ['value' => Labels::number($value, 1)])
                : Labels::number($value, 1));

            // Google ne se compare ici qu'à la période précédente. Une position
            // qui baisse vers 1 est un gain : on l'écrit comme dans les tableaux.
            $stats[] = match ($metric) {
                'ctr' => $this->withChange($stat, self::difference($value, $previous), 'change_points', compare: 'previous'),
                'position' => $this->withChange($stat, self::difference($previous, $value), 'change_places', compare: 'previous'),
                default => $this->withChange($stat, StatsClient::change($value, $previous), 'change', compare: 'previous'),
            };
        }

        return $stats;
    }

    public function getDescription(): ?string
    {
        // Pour le widget posé seul : sur la page, un échec remplace les widgets.
        $status = $this->stats()->searchConsole($this->pageFilters)['status'];

        return $status === 'ok' ? null : Labels::text('status.'.$status);
    }
}
