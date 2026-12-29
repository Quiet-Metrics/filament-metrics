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

    public static bool $seoAuthorized = true;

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
        self::$authorized = self::$seoAuthorized = true;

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
            ->plugin(QuietMetricsPlugin::make()->authorize(fn (): bool => self::$authorized)->authorizeSeo(fn (): bool => self::$seoAuthorized)->navigationGroup('Site')->navigationSort(7)));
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
            // Avant `seo` : le premier motif qui convient répond.
            'seo/issues' => ['total' => 2, 'data' => [
                ['type' => 'title_missing', 'severity' => 'warning', 'label' => 'Title missing', 'advice' => 'Give this page a title.', 'path' => '/pricing', 'views_30d' => 1284, 'first_detected_at' => '2026-07-01T04:00:00+00:00'],
                ['type' => 'robots_blocking', 'severity' => 'critical', 'label' => 'Site blocked', 'advice' => 'Open robots.txt.', 'path' => null, 'views_30d' => 0, 'first_detected_at' => '2026-07-01T04:00:00+00:00'],
            ]],
            'seo/changes' => ['days' => 30, 'data' => [
                ['detected_at' => '2026-07-14T04:00:00+00:00', 'type' => 'title_changed', 'label' => 'Title changed', 'path' => '/pricing', 'before' => 'raw before', 'after' => 'raw after', 'before_text' => 'Prices and plans', 'after_text' => 'Prices'],
            ]],
            'seo' => self::seo(),
            'search-console' => self::google(),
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

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    protected static function seo(array $replace = []): array
    {
        return array_replace([
            'site' => 'monsite.fr',
            'analysed' => true,
            'verification' => null,
            'last_crawl' => ['finished_at' => '2026-07-15T04:12:00+00:00', 'pages_crawled' => 244, 'truncated' => false],
            'score' => 81,
            'score_history' => [['date' => '2026-07-08T04:00:00+00:00', 'score' => 74], ['date' => '2026-07-15T04:12:00+00:00', 'score' => 81]],
            'open_issues' => ['critical' => 1, 'warning' => 6, 'opportunity' => 2],
            'pages' => ['success' => 240, 'redirect' => 2, 'error' => 2, 'blocked' => 0, 'excluded' => 0],
            'search_landings_30d' => 1932,
            'declining' => [['path' => '/blog/old-guide', 'windows' => [400, 300, 200], 'change' => -0.5]],
        ], $replace);
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    protected static function google(array $replace = []): array
    {
        return array_replace([
            'site' => 'monsite.fr',
            'state' => 'ready',
            'data_through' => '2026-07-14',
            'dimension' => 'query',
            'period' => ['from' => '2026-06-17', 'to' => '2026-07-14'],
            'previous' => ['from' => '2026-05-20', 'to' => '2026-06-16'],
            'previous_unavailable_before' => null,
            'totals' => ['clicks' => 420, 'impressions' => 9100, 'ctr' => 4.6, 'position' => 11.2],
            'previous_totals' => ['clicks' => 400, 'impressions' => 9100, 'ctr' => 4.4, 'position' => 12.4],
            'data' => [
                ['value' => 'sourdough bread', 'clicks' => 90, 'impressions' => 1000, 'ctr' => 9.0, 'position' => 3.2, 'previous_clicks' => 80, 'previous_position' => 5.1],
                ['value' => 'bakery near me', 'clicks' => 30, 'impressions' => 2000, 'ctr' => 1.5, 'position' => 12.0, 'previous_clicks' => null, 'previous_position' => null],
            ],
            'undisclosed' => ['clicks' => 12, 'impressions' => 800],
            'distribution' => [],
            'movers' => [
                'up' => [['label' => 'sourdough bread', 'position' => 3.2, 'previous_position' => 5.1, 'delta' => 1.9, 'clicks' => 90, 'impressions' => 1000]],
                'down' => [['label' => 'croissant recipe', 'position' => 18.0, 'previous_position' => 11.5, 'delta' => -6.5, 'clicks' => 2, 'impressions' => 140]],
            ],
        ], $replace);
    }
}
