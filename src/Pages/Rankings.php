<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;
use QuietMetrics\Filament\Widgets\RankingTable;

/** Un classement en entier : recherche, tri et part de chaque valeur. */
final class Rankings extends FiguresPage
{
    protected const NAME = 'rankings';

    protected static string $routePath = '/audience/rankings';

    protected static ?string $slug = 'audience/rankings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    public function getSubheading(): ?string
    {
        $summary = $this->summary();

        return $summary['status'] === 'ok' ? $this->served($summary['site'], $summary['from'], $summary['to']) : null;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('ranking')
                ->label(Labels::text('ranking.choose'))
                ->options(fn (): array => RankingTable::options())
                ->default('page')
                ->selectablePlaceholder(false),
            ...$this->periodFields(),
        ]);
    }

    protected function controls(): array
    {
        return [...parent::controls(), $this->appliedFilters()];
    }

    public function getWidgets(): array
    {
        return [RankingTable::class];
    }

    protected function status(): string
    {
        return $this->summary()['status'];
    }

    /**
     * La même lecture que la page Audience, déjà en cache : le site, les
     * dates servies et le refus éventuel.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        return app(StatsClient::class)->summary($this->period());
    }
}
