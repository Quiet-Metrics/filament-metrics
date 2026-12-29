<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use QuietMetrics\Filament\Labels;

/** Les requêtes ou les pages vues dans Google, selon le filtre `google` de la page. */
class GoogleRanking extends TableWidget
{
    use ListsFigures;
    use ReadsSeo;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $isPage = ($this->pageFilters['google'] ?? null) === 'page';
        $number = static fn (int|float $state): string => Labels::number($state, 1);

        // Gagner des places, c'est descendre vers 1 : le gain s'écrit en positif.
        $rows = static fn (array $result): array => array_map(static fn (array $row): array => $row + [
            'gain' => $row['previous'] === null || $row['position'] === null ? null : round($row['previous'] - $row['position'], 1),
        ], $result['rows'] ?? []);

        return $this->figuresTable($table, Labels::text($isPage ? 'google.pages' : 'google.queries'), fn (): array => $this->stats()->searchConsole($this->pageFilters), $rows)
            ->description(Labels::text($isPage ? 'google.pages_help' : 'google.queries_help'))
            ->columns([
                TextColumn::make('label')->label(Labels::text($isPage ? 'dimensions.page' : 'google.query'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 12rem']),
                TextColumn::make('clicks')->label(Labels::text('google.metrics.clicks'))->formatStateUsing($number)->alignEnd()->sortable(),
                TextColumn::make('impressions')->label(Labels::text('google.metrics.impressions'))->formatStateUsing($number)->alignEnd()->sortable(),
                TextColumn::make('ctr')->label(Labels::text('google.metrics.ctr'))->formatStateUsing(static fn (int|float $state): string => Labels::text('percent', ['value' => Labels::number($state, 1)]))->alignEnd()->sortable(),
                TextColumn::make('position')->label(Labels::text('google.metrics.position'))->formatStateUsing($number)->alignEnd()->sortable(),
                TextColumn::make('gain')->label(Labels::text('google.gain'))->formatStateUsing(static fn (int|float $state): string => Labels::signed($state, 1))->placeholder(Labels::number(null))->alignEnd()->sortable(),
            ]);
    }
}
