<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\QuietMetricsPlugin;
use QuietMetrics\Filament\Widgets\GoogleMovers;
use QuietMetrics\Filament\Widgets\GoogleOverview;
use QuietMetrics\Filament\Widgets\GoogleRanking;

/** Requêtes et pages vues dans Google, d'après la Search Console du site. */
final class SearchPositions extends FiguresPage
{
    protected const NAME = 'google';

    protected static string $routePath = '/audience/google';

    protected static ?string $slug = 'audience/google';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    public static function canAccess(): bool
    {
        return QuietMetricsPlugin::isSeoAuthorized();
    }

    public function getSubheading(): ?string
    {
        $google = app(StatsClient::class)->searchConsole($this->filters);

        return $google['status'] === 'ok' ? Labels::text('google.served', [
            'site' => $google['site'],
            'from' => Labels::date($google['from']),
            'to' => Labels::date($google['to']),
        ]) : null;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('google')
                ->label(Labels::text('google.choose'))
                ->options(fn (): array => ['query' => Labels::text('google.queries'), 'page' => Labels::text('google.pages')])
                ->default('query')
                ->selectablePlaceholder(false),
            ...$this->periodFields(),
        ]);
    }

    public function getWidgets(): array
    {
        return [GoogleOverview::class, GoogleRanking::class, GoogleMovers::make(['way' => 'up']), GoogleMovers::make(['way' => 'down'])];
    }

    protected function status(): string
    {
        return app(StatsClient::class)->searchConsole($this->filters)['status'];
    }
}
