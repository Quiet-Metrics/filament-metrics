<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\QuietMetricsPlugin;
use UnitEnum;

/**
 * Commun aux pages du plugin : une seule entrée de menu, des onglets, la même
 * période d'un onglet à l'autre, et un seul message quand il n'y a rien à montrer.
 */
abstract class FiguresPage extends Dashboard
{
    use HasFiltersForm {
        updatedFilters as private persistFilters;
    }

    /** Statut => page de l'espace client qui permet d'y remédier. */
    private const REMEDIES = [
        'plan' => '/subscription',
        'scope' => '/api-tokens',
        'seo_denied' => '/api-tokens',
        'rejected' => '/api-tokens',
        'terms' => '/conditions',
        'not_analysed' => '/seo',
        'not_verified' => '/seo',
        'disconnected' => '/seo',
        'broken' => '/seo',
        'no_property' => '/seo',
    ];

    /** Clé des libellés de la page. */
    protected const NAME = '';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** @return list<class-string<self>> */
    final public static function tabs(): array
    {
        return [Audience::class, Rankings::class, SeoHealth::class, SearchPositions::class];
    }

    /** `ok`, ou la clé du message qui remplace les chiffres. */
    abstract protected function status(): string;

    /** À chaque requête Livewire, comme les widgets : les premières versions de Filament 4 et 5 ne relisent pas `canAccess()`. */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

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

    protected function keepTextFilters(): void
    {
        $this->filters = array_filter($this->filters ?? [], is_string(...)) ?: null;
    }

    public function removeFilter(mixed $dimension): void
    {
        if (is_string($dimension)) {
            unset($this->filters[Period::FILTER_PREFIX.$dimension]);
            $this->updatedFilters();
        }
    }

    /** La même session pour tous les onglets : la période choisie suit le lecteur. */
    public function getFiltersSessionKey(): string
    {
        return 'quiet-metrics-filament.filters';
    }

    public static function canAccess(): bool
    {
        return QuietMetricsPlugin::isAuthorized();
    }

    /** Seule la page Audience est au menu ; les autres sont ses onglets. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return Labels::text('pages.'.static::NAME);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return QuietMetricsPlugin::current()?->getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return QuietMetricsPlugin::current()?->getNavigationSort();
    }

    public function getSubNavigation(): array
    {
        return array_map(
            static fn (string $page): NavigationItem => NavigationItem::make($page::getNavigationLabel())
                ->icon($page::getNavigationIcon())
                ->url($page::getUrl())
                ->isActiveWhen(static fn (): bool => $page === static::class),
            array_values(array_filter(self::tabs(), static fn (string $page): bool => $page::canAccess())),
        );
    }

    public function getTitle(): string
    {
        return Labels::text('pages.'.static::NAME);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components($this->periodFields());
    }

    /** @return list<Select|DatePicker> */
    protected function periodFields(): array
    {
        $isCustom = static fn (Get $get): bool => $get('period') === 'custom';

        return [
            Select::make('period')
                ->label(Labels::text('period'))
                ->options(fn (): array => array_combine(
                    $periods = [...Period::PRESETS, 'custom'],
                    array_map(static fn (string $period): string => Labels::text('periods.'.$period), $periods),
                ))
                ->default(Period::DEFAULT)
                ->selectablePlaceholder(false),
            DatePicker::make('from')->label(Labels::text('from'))->maxDate(now())->visible($isCustom),
            DatePicker::make('to')->label(Labels::text('to'))->maxDate(now())->visible($isCustom),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            ...$this->controls(),
            // Un seul message pour toute la page, plutôt qu'un par widget. Lu à
            // l'affichage : certaines versions de Filament bâtissent la page
            // avant de traiter le clic qui change la demande.
            Group::make(fn (): array => [
                ($status = $this->status()) === 'ok' ? $this->getWidgetsContentComponent() : $this->message($status),
            ]),
        ]);
    }

    /** Ce qui reste affiché même sans chiffres : de quoi changer la demande. */
    protected function controls(): array
    {
        return [$this->getFiltersFormContentComponent()];
    }

    /** Les filtres posés au clic, chacun avec de quoi l'enlever. */
    protected function appliedFilters(): View
    {
        return View::make('quiet-metrics-filament::filters')
            ->viewData(fn (): array => ['filters' => $this->period()->where])
            ->visible(fn (): bool => $this->period()->where !== []);
    }

    private function message(string $status): Section
    {
        $url = isset(self::REMEDIES[$status]) ? app(StatsClient::class)->dashboardUrl(self::REMEDIES[$status]) : null;

        return Section::make(Labels::text('no_figures'))
            ->description(Labels::text('status.'.$status))
            ->icon(Heroicon::OutlinedInformationCircle)
            ->headerActions($url === null ? [] : [
                Action::make('remedy')->label(Labels::text('remedies.'.self::REMEDIES[$status]))->url($url, shouldOpenInNewTab: true),
            ]);
    }

    protected function getHeaderActions(): array
    {
        $url = app(StatsClient::class)->dashboardUrl();

        return $url === null ? [] : [
            Action::make('open')->label(Labels::text('open'))->url($url, shouldOpenInNewTab: true)->color('gray')->icon(Heroicon::OutlinedArrowTopRightOnSquare),
        ];
    }

    /** Le domaine et les dates RÉELLEMENT servis par l'API, pas ceux demandés. */
    protected function served(string $site, string $from, string $to): string
    {
        $text = match (true) {
            ! $this->period()->isServedBy($from, $to) => 'served_other',
            $from === $to => 'served_day',
            default => 'served',
        };

        return Labels::text($text, ['site' => $site, 'from' => Labels::date($from), 'to' => Labels::date($to)]);
    }

    protected function period(): Period
    {
        return Period::fromFilters($this->filters);
    }
}
