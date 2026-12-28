<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Panel;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;
use QuietMetrics\Filament\QuietMetricsFilamentServiceProvider;
use QuietMetrics\Filament\QuietMetricsPlugin;

/** Un panel réel avec le plugin, face à une API de lecture simulée. */
abstract class TestCase extends Testbench
{
    protected const TOKEN = '42|readTokenThatMustNeverReachTheBrowser';

    protected const API = 'https://stats.example.test/api/v1/stats/qm_pub_site/';

    public static bool $authorized = true;

    protected function getPackageProviders($app): array
    {
        return array_values(array_filter([
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            // Après Filament, comme la découverte automatique d'une application.
            LivewireServiceProvider::class,
            QuietMetricsFilamentServiceProvider::class,
        ], class_exists(...)));
    }

    protected function defineEnvironment($app): void
    {
        self::$authorized = true;

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('qm', 16)));
        $app['config']->set('app.locale', 'en');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('quiet-metrics-filament.public_key', 'qm_pub_site');
        $app['config']->set('quiet-metrics-filament.read_token', self::TOKEN);
        $app['config']->set('quiet-metrics-filament.endpoint', 'https://stats.example.test/api/v1/collect');

        Filament::registerPanel(fn (): Panel => Panel::make()
            ->default()
            ->id('admin')
            ->path('admin')
            ->authGuard('web')
            ->middleware(['web'])
            ->plugin(QuietMetricsPlugin::make()->authorize(fn (): bool => self::$authorized)->navigationGroup('Site')->navigationSort(7)));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->share('errors', new ViewErrorBag);
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = new class extends User
        {
            protected $guarded = [];
        };
        $this->actingAs($user->forceFill(['id' => 1, 'name' => 'Ada']));
    }

    /**
     * Les corps de docs/api, réduits. Une clé remplace la réponse entière.
     *
     * @param  array<string, mixed>  $bodies
     */
    protected function fakeApi(array $bodies = [], int $status = 200): void
    {
        $bodies += [
            'summary' => self::summary(),
            'timeseries' => ['period' => ['from' => '2026-06-17', 'to' => '2026-07-16'], 'granularity' => 'day', 'data' => [
                ['date' => '2026-07-15', 'pageviews' => 298, 'visitors' => 131, 'sessions' => 144, 'events' => 12],
                ['date' => '2026-07-16', 'pageviews' => 341, 'visitors' => 142, 'sessions' => 158, 'events' => 9],
            ]],
            'breakdown' => ['dimension' => 'page', 'data' => [['label' => '/pricing', 'value' => 1284], ['label' => '~autres', 'value' => 77]], 'capped' => ['any' => true, 'dimensions' => []]],
            'realtime' => ['visitors' => 3],
            'goals' => ['goals' => [
                ['name' => 'Sign-up', 'kind' => 'event', 'pattern' => 'signup', 'conversions' => 126, 'conversion_rate' => 3.0, 'previous_conversions' => 104],
                ['name' => 'Pricing page', 'kind' => 'path', 'pattern' => '/pricing*', 'conversions' => 58, 'conversion_rate' => 1.4, 'previous_conversions' => null],
            ], 'comparison' => ['measured' => true]],
        ];

        Http::fake(array_combine(
            array_map(static fn (string $endpoint): string => self::API.$endpoint.'*', array_keys($bodies)),
            array_map(static fn (mixed $body) => Http::response($body, $status), $bodies),
        ));
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    protected static function summary(array $replace = []): array
    {
        return array_replace_recursive([
            'site' => 'monsite.fr',
            'period' => ['preset' => '30d', 'from' => '2026-06-17', 'to' => '2026-07-16'],
            'filters' => [],
            'kpis' => ['pageviews' => 9873, 'visitors' => 4210, 'sessions' => 4630, 'events' => 312, 'bounce_rate' => 47.2, 'avg_duration' => 74],
            'previous' => ['pageviews' => 9145, 'visitors' => 3877, 'sessions' => 4630, 'events' => 290, 'bounce_rate' => 49.1, 'avg_duration' => 100],
            'comparison' => ['mode' => 'previous', 'from' => '2026-05-18', 'to' => '2026-06-16', 'measured' => true],
            'proof' => null,
        ], $replace);
    }
}
