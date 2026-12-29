<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\QuietMetricsPlugin;
use QuietMetrics\Filament\Widgets\DecliningPages;
use QuietMetrics\Filament\Widgets\SeoChanges;
use QuietMetrics\Filament\Widgets\SeoIssues;
use QuietMetrics\Filament\Widgets\SeoOverview;

/** L'état technique du site d'après sa dernière analyse par Quiet Metrics. */
final class SeoHealth extends FiguresPage
{
    protected const NAME = 'seo';

    protected static string $routePath = '/audience/seo';

    protected static ?string $slug = 'audience/seo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function canAccess(): bool
    {
        return QuietMetricsPlugin::isSeoAuthorized();
    }

    public function getSubheading(): ?string
    {
        $seo = app(StatsClient::class)->seo();

        return $this->status() === 'ok' && $seo['finished_at'] !== null
            ? trans_choice('quiet-metrics-filament::messages.analysed', (int) $seo['pages'], ['site' => $seo['site'], 'date' => Labels::date($seo['finished_at']), 'pages' => Labels::number($seo['pages'])])
            : null;
    }

    /** Une analyse n'a pas de période : c'est l'état du site à sa date. */
    protected function controls(): array
    {
        return [];
    }

    public function getWidgets(): array
    {
        return [SeoOverview::class, SeoIssues::class, DecliningPages::class, SeoChanges::class];
    }

    protected function status(): string
    {
        $seo = app(StatsClient::class)->seo();

        return match (true) {
            $seo['status'] !== 'ok' || $seo['analysed'] => $seo['status'],
            $seo['verified'] => 'not_analysed',
            default => 'not_verified',
        };
    }
}
