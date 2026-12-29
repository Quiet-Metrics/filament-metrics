<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Le score SEO, les problèmes ouverts et les visites venues des moteurs. */
class SeoOverview extends StatsOverviewWidget
{
    use ReadsSeo;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $seo = $this->stats()->seo();
        if ($seo['status'] !== 'ok' || ! $seo['analysed']) {
            return [];
        }

        $score = Stat::make(Labels::text('seo.score'), Labels::text('seo.score_value', ['score' => Labels::number($seo['score'])]))
            ->description(Labels::text('seo.score_help'));
        if (count($seo['history']) > 1) {
            $score->chart($seo['history']);
        }

        return [
            $score,
            ...array_map(static fn (string $severity): Stat => Stat::make(Labels::text('seo.severities.'.$severity), Labels::number($seo['issues'][$severity]))
                ->description(Labels::text('seo.severity_help.'.$severity)), StatsClient::SEVERITIES),
            Stat::make(Labels::text('seo.errors'), Labels::number($seo['errors']))->description(Labels::text('seo.errors_help')),
            Stat::make(Labels::text('seo.landings'), Labels::number($seo['landings']))->description(Labels::text('seo.landings_help')),
        ];
    }

    public function getDescription(): ?string
    {
        // Pour le widget posé seul : sur la page, un échec remplace les widgets.
        $seo = $this->stats()->seo();

        return match (true) {
            $seo['status'] !== 'ok' => Labels::text('status.'.$seo['status']),
            ! $seo['analysed'] => Labels::text('status.not_analysed'),
            default => null,
        };
    }
}
