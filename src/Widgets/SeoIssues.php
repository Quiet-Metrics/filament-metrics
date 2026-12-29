<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Labels;

/** Les problèmes SEO ouverts, du plus urgent au moins urgent, avec quoi faire. */
class SeoIssues extends TableWidget
{
    use ListsFigures;
    use ReadsSeo;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $read = fn (): array => $this->onlyIfAnalysed($this->stats()->seoIssues());

        return $this->figuresTable($table, Labels::text('seo.issues'), $read, empty: 'seo.issues_none')
            ->description(static function () use ($read): ?string {
                $total = $read()['total'] ?? 0;

                return $total > StatsClient::SEO_ROWS ? Labels::text('seo.issues_partial', ['shown' => StatsClient::SEO_ROWS, 'total' => Labels::number($total)]) : null;
            })
            ->columns([
                TextColumn::make('severity')
                    ->label(Labels::text('seo.severity'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => Labels::text('seo.severity_names.'.$state))
                    ->color(static fn (string $state): string => match ($state) {
                        'critical' => 'danger',
                        'warning' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('label')->label(Labels::text('seo.issue'))->description(static fn (array $record): string => $record['advice'])->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('path')->label(Labels::text('dimensions.page'))->placeholder(Labels::text('seo.whole_site'))->wrap(),
                TextColumn::make('views')->label(Labels::text('seo.views'))->formatStateUsing(static fn (int $state): string => Labels::number($state))->alignEnd()->sortable(),
            ])
            ->filters([
                SelectFilter::make('severity')->label(Labels::text('seo.severity'))->options(static fn (): array => array_combine(
                    StatsClient::SEVERITIES,
                    array_map(static fn (string $severity): string => Labels::text('seo.severities.'.$severity), StatsClient::SEVERITIES),
                )),
            ])
            ->defaultPaginationPageOption(10);
    }
}
