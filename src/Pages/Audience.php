<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;

/** Les statistiques du site configuré, sur une page du panel. */
final class Audience extends FiguresPage
{
    protected const NAME = 'audience';

    protected static string $routePath = '/audience';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    /** L'entrée de menu reste active sur les autres onglets. */
    public static function getNavigationItemActiveRoutePattern(): string
    {
        return self::getRouteName().'*';
    }

    public function getSubheading(): ?string
    {
        $summary = $this->summary();

        return $summary['status'] === 'ok' ? $this->served($summary['site'], $summary['from'], $summary['to']) : null;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            ...$this->periodFields(),
            Select::make('compare')
                ->label(Labels::text('compare'))
                ->options(fn (): array => ['previous' => Labels::text('compares.previous'), 'year' => Labels::text('compares.year')])
                ->default('previous')
                ->selectablePlaceholder(false),
        ]);
    }

    /** Un clic sur une ligne d'un classement. La valeur vient du navigateur, donc relue. */
    #[On('quiet-metrics-filter')]
    public function addFilter(mixed $dimension, mixed $value): void
    {
        if (is_string($dimension) && Period::canFilter($dimension, $value)) {
            $this->filters = [...$this->filters ?? [], Period::FILTER_PREFIX.$dimension => $value];
            $this->updatedFilters();
        }
    }

    protected function controls(): array
    {
        return [...parent::controls(), $this->appliedFilters()];
    }

    public function getWidgets(): array
    {
        return [
            AudienceOverview::class,
            AudienceChart::class,
            Breakdown::make(['group' => 'pages', 'isFilterable' => true]),
            Breakdown::make(['group' => 'sources', 'isFilterable' => true]),
            Breakdown::make(['group' => 'places', 'isFilterable' => true]),
            Breakdown::make(['group' => 'devices', 'isFilterable' => true]),
            Goals::class,
            Breakdown::make(['group' => 'events']),
        ];
    }

    protected function status(): string
    {
        return $this->summary()['status'];
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        return app(StatsClient::class)->summary($this->period());
    }
}
