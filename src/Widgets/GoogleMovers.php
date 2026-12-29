<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use QuietMetrics\Filament\Labels;

/** Les plus forts gains ou reculs de position : `GoogleMovers::make(['way' => 'down'])`. */
class GoogleMovers extends Widget
{
    use ReadsSeo;

    protected string $view = 'quiet-metrics-filament::table';

    #[Locked]
    public string $way = 'up';

    protected function getViewData(): array
    {
        $way = $this->way === 'down' ? 'down' : 'up';
        $google = $this->stats()->searchConsole($this->pageFilters);

        return [
            'status' => $google['status'],
            'heading' => Labels::text('google.'.$way),
            'tabs' => [],
            'active' => null,
            'columns' => [Labels::text(($this->pageFilters['google'] ?? null) === 'page' ? 'dimensions.page' : 'google.query'), Labels::text('google.before'), Labels::text('google.now'), Labels::text('google.gain')],
            'rows' => array_map(static fn (array $row): array => [
                'label' => $row['label'],
                'value' => abs($row['previous'] - $row['position']),
                'cells' => [Labels::number($row['previous'], 1), Labels::number($row['position'], 1), Labels::signed($row['previous'] - $row['position'], 1)],
            ], array_values(array_filter($google[$way] ?? [], static fn (array $row): bool => $row['previous'] !== null && $row['position'] !== null))),
            'note' => null,
            'empty' => Labels::text('google.movers_empty'),
        ];
    }
}
