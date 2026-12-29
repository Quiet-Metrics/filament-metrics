<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\Widget;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Les pages dont l'audience baisse sur trois fenêtres de trente jours d'affilée. */
class DecliningPages extends Widget
{
    use ReadsSeo;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'quiet-metrics-filament::table';

    protected function getViewData(): array
    {
        $seo = $this->stats()->seo();

        return [
            'status' => $seo['status'],
            'heading' => Labels::text('seo.declining'),
            'tabs' => [],
            'active' => null,
            'columns' => [Labels::text('dimensions.page'), Labels::text('seo.windows.oldest'), Labels::text('seo.windows.middle'), Labels::text('seo.windows.latest'), Labels::text('goals.change')],
            'rows' => array_map(static fn (array $page): array => [
                'label' => Labels::dimension('page', $page['label']),
                'value' => $page['windows'][0],
                'cells' => [
                    ...array_map(static fn (int|float $views): string => Labels::number($views), $page['windows']),
                    Labels::change(StatsClient::change($page['windows'][2], $page['windows'][0])),
                ],
            ], $seo['declining'] ?? []),
            'note' => Labels::text('seo.declining_help'),
            // Null : l'historique ne suffit pas pour le dire.
            'empty' => Labels::text(($seo['declining'] ?? null) === null ? 'seo.declining_unknown' : 'seo.declining_none'),
        ];
    }
}
