<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use QuietMetrics\Filament\Labels;

/** Ce que les analyses ont vu changer sur le site en trente jours. */
class SeoChanges extends TableWidget
{
    use ListsFigures;
    use ReadsSeo;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $this->figuresTable($table, Labels::text('seo.changes'), fn (): array => $this->onlyIfAnalysed($this->stats()->seoChanges()), empty: 'seo.changes_none')
            ->columns([
                TextColumn::make('date')->label(Labels::text('seo.date'))->formatStateUsing(static fn (string $state): string => Labels::date($state)),
                TextColumn::make('label')->label(Labels::text('seo.change'))->searchable()->wrap(),
                TextColumn::make('path')->label(Labels::text('dimensions.page'))->placeholder(Labels::text('seo.whole_site'))->wrap(),
                TextColumn::make('before')->label(Labels::text('seo.before'))->placeholder(Labels::number(null))->wrap(),
                TextColumn::make('after')->label(Labels::text('seo.after'))->placeholder(Labels::number(null))->wrap(),
            ])
            ->defaultPaginationPageOption(10);
    }
}
