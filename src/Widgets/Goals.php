<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\Widget;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Les objectifs de conversion du site, leur taux et leur évolution. */
class Goals extends Widget
{
    use ReadsStats;

    protected string $view = 'quiet-metrics-filament::table';

    protected function getViewData(): array
    {
        $result = $this->stats()->goals($this->period());

        return [
            'status' => $result['status'],
            'heading' => Labels::text('goals.heading'),
            'tabs' => [],
            'active' => null,
            'columns' => [Labels::text('goals.goal'), Labels::text('goals.conversions'), Labels::text('goals.rate'), Labels::text('goals.change')],
            'rows' => array_map(static function (array $goal): array {
                $change = StatsClient::change($goal['value'], $goal['previous']);

                return [
                    'label' => $goal['name'],
                    'value' => $goal['value'],
                    'cells' => [
                        Labels::number($goal['value']),
                        $goal['rate'] === null ? Labels::number(null) : Labels::text('percent', ['value' => Labels::number($goal['rate'], 1)]),
                        $change === null ? Labels::number(null) : Labels::text('percent', ['value' => ($change > 0 ? '+' : '').Labels::number($change)]),
                    ],
                ];
            }, $result['goals'] ?? []),
            'note' => null,
            'empty' => Labels::text('goals.empty'),
        ];
    }
}
