<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Support\Facades\FilamentColor;
use Filament\Widgets\ChartWidget;
use QuietMetrics\Filament\Labels;

/** Visiteurs et pages vues, par heure, jour, semaine ou mois selon la période. */
class AudienceChart extends ChartWidget
{
    use ReadsStats;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    protected ?string $pollingInterval = null;

    protected ?array $options = [
        'interaction' => ['mode' => 'index', 'intersect' => false],
        'plugins' => ['legend' => ['labels' => ['usePointStyle' => true, 'pointStyle' => 'line']]],
        'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
    ];

    public function getHeading(): string
    {
        return Labels::text('chart');
    }

    public function getDescription(): ?string
    {
        $series = $this->stats()->timeseries($this->period());
        if ($series['status'] !== 'ok') {
            return Labels::text('status.'.$series['status']);
        }

        // Le graphe est un canvas : cette phrase dit la même chose aux
        // lecteurs d'écran, et à tout le monde.
        $visitors = array_column($series['points'], 'visitors');
        if (count($visitors) > 2 && in_array($series['granularity'], ['week', 'month'], true)) {
            // Première et dernière sont coupées par la période : ni un minimum, ni un maximum.
            $visitors = array_slice($visitors, 1, -1);
        }

        return $visitors === [] ? null : Labels::text('chart_help.'.(in_array($series['granularity'], ['hour', 'week', 'month'], true) ? $series['granularity'] : 'day'), [
            'min' => Labels::number(min($visitors)),
            'max' => Labels::number(max($visitors)),
        ]);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $series = $this->stats()->timeseries($this->period());
        $points = $series['points'] ?? [];
        if ($points === []) {
            return [];
        }

        $format = match ($series['granularity']) {
            'hour' => 'LT',
            'month' => 'MMM YYYY',
            default => Labels::text('day_format'),
        };
        $gray = FilamentColor::getColor('gray')[400] ?? '#9ca3af';

        return [
            'datasets' => [
                ['label' => Labels::text('metrics.visitors'), 'data' => array_column($points, 'visitors'), 'fill' => true, 'tension' => 0.3],
                ['label' => Labels::text('metrics.pageviews'), 'data' => array_column($points, 'pageviews'), 'tension' => 0.3, 'borderColor' => $gray, 'backgroundColor' => $gray, 'pointBackgroundColor' => $gray, 'borderDash' => [4, 4]],
            ],
            'labels' => array_map(static fn (string $date): string => Labels::date($date, $format), array_column($points, 'date')),
        ];
    }
}
