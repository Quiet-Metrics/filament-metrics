<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use QuietMetrics\Filament\QuietMetricsPlugin;

/** Comme `ReadsStats`, avec la règle `authorizeSeo()` en plus. */
trait ReadsSeo
{
    use ReadsStats;

    public static function canView(): bool
    {
        return QuietMetricsPlugin::isSeoAuthorized();
    }
}
