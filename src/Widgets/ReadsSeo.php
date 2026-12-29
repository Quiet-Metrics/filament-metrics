<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Widgets;

use QuietMetrics\Filament\QuietMetricsPlugin;

/** Comme `ReadsStats`, avec la règle `authorizeSeo()` en plus. */
trait ReadsSeo
{
    use ReadsStats;

    public static function canView(): bool
    {
        return QuietMetricsPlugin::isSeoAuthorized();
    }

    /**
     * Une liste vide ne veut dire « rien à signaler » que si le site a été
     * analysé : sinon, le statut le dit.
     *
     * @param  array<string, mixed>  $list
     * @return array<string, mixed>
     */
    private function onlyIfAnalysed(array $list): array
    {
        if ($list['status'] !== 'ok' || $list['rows'] !== []) {
            return $list;
        }

        $status = $this->stats()->seoStatus();

        return in_array($status, ['not_analysed', 'not_verified'], true) ? ['status' => $status] : $list;
    }
}
