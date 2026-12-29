<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use QuietMetrics\Filament\Labels;

/** Un classement en entier, choisi par le filtre `ranking` de la page. */
class RankingTable extends TableWidget
{
    use ListsFigures;
    use ReadsStats;

    /** Le plus que le client garde d'une réponse. */
    private const LIMIT = 500;

    protected int|string|array $columnSpan = 'full';

    /** @return array<string, array<string, string>> groupe => dimension => libellé */
    public static function options(): array
    {
        $options = [];
        foreach (self::groups() as $group => $dimensions) {
            foreach (array_keys($dimensions) as $dimension) {
                $options[Labels::text('groups.'.$group)][$dimension] = Labels::text('dimensions.'.$dimension);
            }
        }

        return $options;
    }

    public function table(Table $table): Table
    {
        $dimensions = array_merge(...array_values(self::groups()));
        $asked = $this->pageFilters['ranking'] ?? null;
        $dimension = is_string($asked) && isset($dimensions[$asked]) ? $asked : 'page';
        $read = fn (): array => $this->stats()->breakdown($this->period(), $dimension, self::LIMIT);

        $rows = static function (array $result) use ($dimension): array {
            $total = array_sum(array_column($result['rows'] ?? [], 'value'));

            return array_map(static fn (array $row): array => [
                'label' => Labels::dimension($dimension, $row['label']),
                'value' => $row['value'],
                'share' => $total > 0 ? $row['value'] / $total * 100 : null,
            ], $result['rows'] ?? []);
        };

        return $this->figuresTable($table, Labels::text('dimensions.'.$dimension), $read, $rows)
            ->description(static function () use ($read): ?string {
                $result = $read();

                return match (true) {
                    count($result['rows'] ?? []) >= self::LIMIT => Labels::text('ranking.partial', ['limit' => self::LIMIT]),
                    $result['capped'] ?? false => Labels::text('capped'),
                    default => null,
                };
            })
            ->columns([
                TextColumn::make('label')->label(Labels::text('dimensions.'.$dimension))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 12rem']),
                TextColumn::make('value')->label(Labels::text('counts.'.$dimensions[$dimension]))->formatStateUsing(static fn (int $state): string => Labels::number($state))->alignEnd()->sortable(),
                TextColumn::make('share')->label(Labels::text('ranking.share'))->formatStateUsing(static fn (float|int $state): string => Labels::text('percent', ['value' => Labels::number($state, 1)]))->alignEnd(),
            ]);
    }

    /** Les classements de la page Audience, et les deux autres balises de campagne. */
    private static function groups(): array
    {
        $groups = Breakdown::GROUPS;
        $groups['sources'] += ['source' => 'sessions', 'medium' => 'sessions'];

        return $groups;
    }
}
