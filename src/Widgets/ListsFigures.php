<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use QuietMetrics\Filament\Labels;

/**
 * Une table du panel sur des lignes déjà reçues de l'API : recherche, tri et
 * pages se font ici, sans nouvel appel.
 */
trait ListsFigures
{
    /**
     * @param  callable(): array<string, mixed>  $read
     * @param  callable(array<string, mixed>): list<array<string, mixed>>|null  $rows
     * @param  string  $empty  ce que dit la table quand la lecture a réussi sans rien rendre
     */
    private function figuresTable(Table $table, string $heading, callable $read, ?callable $rows = null, string $empty = 'empty'): Table
    {
        return $table
            ->heading($heading)
            ->records(function (?string $search, ?string $sortColumn, ?string $sortDirection, ?array $filters, int|string $page, int|string $recordsPerPage) use ($read, $rows): LengthAwarePaginator {
                $result = $read();
                $found = collect($rows === null ? $result['rows'] ?? [] : $rows($result))
                    ->when(filled($search), static fn ($all) => $all->filter(static fn (array $row): bool => mb_stripos($row['label'].' '.($row['path'] ?? ''), (string) $search) !== false))
                    ->when($filters['severity']['value'] ?? null, static fn ($all, string $severity) => $all->where('severity', $severity))
                    ->when($sortColumn, static fn ($all) => $all->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc'))
                    ->values();

                $perPage = max(1, (int) $recordsPerPage);
                // Un filtre peut laisser moins de pages que celle où l'on était.
                $page = min(max(1, (int) $page), max(1, (int) ceil($found->count() / $perPage)));

                return new LengthAwarePaginator($found->forPage($page, $perPage), $found->count(), $perPage, $page);
            })
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(static function () use ($read, $empty): string {
                $result = $read();

                return Labels::text(match (true) {
                    $result['status'] !== 'ok' => 'no_figures',
                    // Des lignes existent : c'est la recherche qui n'en garde aucune.
                    ($result['rows'] ?? []) !== [] => 'no_match',
                    default => $empty,
                });
            })
            ->emptyStateDescription(static function () use ($read): ?string {
                $status = $read()['status'];

                return $status === 'ok' ? null : Labels::text('status.'.$status);
            });
    }
}
