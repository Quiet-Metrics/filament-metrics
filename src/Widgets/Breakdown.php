<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Labels;

/**
 * Un classement à onglets : `Breakdown::make(['group' => 'sources'])`.
 */
class Breakdown extends Widget
{
    use ReadsStats;

    private const LIMIT = 10;

    /** Groupe => dimensions de l'API, chacune avec ce qu'elle compte. */
    public const GROUPS = [
        'pages' => ['page' => 'views', 'entry' => 'entries', 'exit' => 'exits'],
        'sources' => ['channel' => 'sessions', 'referrer' => 'sessions', 'campaign' => 'sessions'],
        'places' => ['country' => 'pageviews', 'region' => 'pageviews', 'lang' => 'pageviews'],
        'devices' => ['device' => 'pageviews', 'browser' => 'pageviews', 'os' => 'pageviews'],
        'events' => ['event' => 'triggers'],
    ];

    protected string $view = 'quiet-metrics-filament::table';

    #[Locked]
    public string $group = 'pages';

    /** L'onglet choisi : écrit par le navigateur, donc relu dans GROUPS. */
    public ?string $dimension = null;

    /** Seule la page Audience écoute un clic sur une ligne : ailleurs, il ne ferait rien. */
    #[Locked]
    public bool $isFilterable = false;

    protected function getViewData(): array
    {
        $dimensions = self::GROUPS[$this->group] ?? self::GROUPS['pages'];
        $dimension = isset($dimensions[$this->dimension ?? '']) ? $this->dimension : array_key_first($dimensions);
        $result = $this->stats()->breakdown($this->period(), $dimension, self::LIMIT);

        return [
            'status' => $result['status'],
            'heading' => Labels::text('groups.'.$this->group),
            'tabs' => count($dimensions) > 1 ? array_map(static fn (string $key): string => Labels::text('dimensions.'.$key), array_combine(array_keys($dimensions), array_keys($dimensions))) : [],
            'active' => $dimension,
            'columns' => [Labels::text('dimensions.'.$dimension), Labels::text('counts.'.$dimensions[$dimension])],
            'rows' => array_map(fn (array $row): array => [
                'label' => Labels::dimension($dimension, $row['label']),
                'value' => $row['value'],
                'cells' => [Labels::number($row['value'])],
                'filter' => $this->isFilterable && Period::canFilter($dimension, $row['label']) ? ['dimension' => $dimension, 'value' => $row['label']] : null,
            ], $result['rows'] ?? []),
            'note' => ($result['capped'] ?? false) ? Labels::text('capped') : null,
        ];
    }
}
