<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\QuietMetricsPlugin;
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;
use UnitEnum;

/** Les statistiques du site configuré, sur une page du panel. */
final class Audience extends Dashboard
{
    use HasFiltersForm {
        updatedFilters as private persistFilters;
    }

    protected static string $routePath = '/audience';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    /**
     * L'adresse de la page porte les filtres : une valeur qui n'est pas du
     * texte ferait échouer le sélecteur de dates de Filament.
     */
    public function mount(): void
    {
        $this->keepTextFilters();
    }

    /** Même tri avant la mise en session, d'où Filament les relit à l'ouverture. */
    public function updatedFilters(): void
    {
        $this->keepTextFilters();
        $this->persistFilters();
    }

    private function keepTextFilters(): void
    {
        $this->filters = array_filter($this->filters ?? [], is_string(...)) ?: null;
    }

    public static function canAccess(): bool
    {
        return QuietMetricsPlugin::isAuthorized();
    }

    public static function getNavigationLabel(): string
    {
        return Labels::text('title');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return QuietMetricsPlugin::current()?->getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return QuietMetricsPlugin::current()?->getNavigationSort();
    }

    public function getTitle(): string
    {
        return Labels::text('title');
    }

    /** Le domaine et les dates RÉELLEMENT servis par l'API, pas ceux demandés. */
    public function getSubheading(): ?string
    {
        $summary = $this->summary();

        if ($summary['status'] !== 'ok') {
            return null;
        }

        $text = match (true) {
            ! Period::fromFilters($this->filters)->isServedBy($summary['from'], $summary['to']) => 'served_other',
            $summary['from'] === $summary['to'] => 'served_day',
            default => 'served',
        };

        return Labels::text($text, ['site' => $summary['site'], 'from' => Labels::date($summary['from']), 'to' => Labels::date($summary['to'])]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $isCustom = static fn (Get $get): bool => $get('period') === 'custom';

        return $schema->components([
            Select::make('period')
                ->label(Labels::text('period'))
                ->options(fn (): array => array_combine(
                    $periods = [...Period::PRESETS, 'custom'],
                    array_map(static fn (string $period): string => Labels::text('periods.'.$period), $periods),
                ))
                ->default(Period::DEFAULT)
                ->selectablePlaceholder(false),
            Select::make('compare')
                ->label(Labels::text('compare'))
                ->options(fn (): array => ['previous' => Labels::text('compares.previous'), 'year' => Labels::text('compares.year')])
                ->default('previous')
                ->selectablePlaceholder(false),
            DatePicker::make('from')->label(Labels::text('from'))->maxDate(now())->visible($isCustom),
            DatePicker::make('to')->label(Labels::text('to'))->maxDate(now())->visible($isCustom),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        $status = $this->summary()['status'];

        // Un seul message pour toute la page, plutôt qu'un par widget.
        return $schema->components([
            $this->getFiltersFormContentComponent(),
            $status === 'ok'
                ? $this->getWidgetsContentComponent()
                : Section::make(Labels::text('no_figures'))
                    ->description(Labels::text('status.'.$status))
                    ->icon(Heroicon::OutlinedInformationCircle),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            AudienceOverview::class,
            AudienceChart::class,
            Breakdown::make(['group' => 'pages']),
            Breakdown::make(['group' => 'sources']),
            Breakdown::make(['group' => 'places']),
            Breakdown::make(['group' => 'devices']),
            Goals::class,
            Breakdown::make(['group' => 'events']),
        ];
    }

    protected function getHeaderActions(): array
    {
        $url = app(StatsClient::class)->dashboardUrl();

        return $url === null ? [] : [
            Action::make('open')->label(Labels::text('open'))->url($url, shouldOpenInNewTab: true)->color('gray')->icon(Heroicon::OutlinedArrowTopRightOnSquare),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        return app(StatsClient::class)->summary(Period::fromFilters($this->filters));
    }
}
