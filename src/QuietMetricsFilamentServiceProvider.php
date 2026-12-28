<?php

declare(strict_types=1);

namespace QuietMetrics\Filament;

use Illuminate\Support\ServiceProvider;

final class QuietMetricsFilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/quiet-metrics-filament.php', 'quiet-metrics-filament');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'quiet-metrics-filament');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'quiet-metrics-filament');

        $this->publishes([
            __DIR__.'/../config/quiet-metrics-filament.php' => config_path('quiet-metrics-filament.php'),
        ], 'quiet-metrics-filament-config');
    }
}
