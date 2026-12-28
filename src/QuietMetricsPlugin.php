<?php

declare(strict_types=1);

namespace QuietMetrics\Filament;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use QuietMetrics\Filament\Pages\Audience;
use UnitEnum;

/**
 * Ajoute la page Audience au panel :
 *
 *     ->plugin(QuietMetricsPlugin::make()->authorize(fn () => auth()->user()->isAdmin()))
 */
final class QuietMetricsPlugin implements Plugin
{
    use EvaluatesClosures;

    private const ID = 'quiet-metrics';

    private bool|Closure $isAuthorized = true;

    private string|UnitEnum|Closure|null $navigationGroup = null;

    private ?int $navigationSort = null;

    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->pages([Audience::class]);
    }

    public function boot(Panel $panel): void {}

    /** Qui voit la page et les widgets. Par défaut : tout utilisateur du panel. */
    public function authorize(bool|Closure $condition): self
    {
        $this->isAuthorized = $condition;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|Closure|null $group): self
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationSort(?int $sort): self
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->evaluate($this->navigationGroup);
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    /** Le plugin du panel courant, ou null quand un widget est posé sans lui. */
    public static function current(): ?self
    {
        return self::of(Filament::getCurrentPanel());
    }

    private static function of(?Panel $panel): ?self
    {
        $plugin = $panel?->hasPlugin(self::ID) ? $panel->getPlugin(self::ID) : null;

        return $plugin instanceof self ? $plugin : null;
    }

    /**
     * Une seule règle pour la page et les widgets, relue à chaque requête
     * Livewire : masquer l'entrée de menu ne suffirait pas. Un widget posé
     * ailleurs, dans un autre panel ou une vue Blade, suit la règle du panel
     * qui porte le plugin.
     */
    public static function isAuthorized(): bool
    {
        $plugin = self::current() ?? collect(Filament::getPanels())->map(self::of(...))->filter()->first();

        return $plugin === null || (bool) $plugin->evaluate($plugin->isAuthorized);
    }
}
