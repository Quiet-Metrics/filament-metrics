<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\Concerns\InteractsWithPageFilters;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\QuietMetricsPlugin;

/**
 * Commun aux widgets : l'autorisation du plugin, et la période de la page
 * Audience. Posé sur un autre tableau de bord, un widget lit 30
 * jours, ou le filtre `period` de ce tableau s'il en a un.
 */
trait ReadsStats
{
    use InteractsWithPageFilters;

    public static function canView(): bool
    {
        return QuietMetricsPlugin::isAuthorized();
    }

    /** À chaque requête Livewire : les premières versions de Filament 4 et 5 ne relisent pas `canView()`. */
    public function bootReadsStats(): void
    {
        abort_unless(static::canView(), 403);
    }

    protected function period(): Period
    {
        return Period::fromFilters($this->pageFilters);
    }

    protected function stats(): StatsClient
    {
        return app(StatsClient::class);
    }
}
