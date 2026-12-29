<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Tests;

use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Api\StatsClient;
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;

final class WidgetsTest extends TestCase
{
    /** @param array<string, mixed> $parameters */
    private function render(string $widget, array $parameters = []): string
    {
        return html_entity_decode(Livewire::withoutLazyLoading()->test($widget, $parameters)->html());
    }

    public function test_the_overview_compares_every_indicator(): void
    {
        $this->fakeApi();

        $html = $this->render(AudienceOverview::class);

        foreach (['Online now', 'Daily visitors, summed', '4,210', '+9% on the previous period', '9,873', '+8% on the previous period',
            'Unchanged on the previous period', '47.2%', '-1.9 pt on the previous period', '1 min 14 s', '-26% on the previous period'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_a_single_day_shows_real_unique_visitors(): void
    {
        $this->fakeApi(['summary' => self::summary(['period' => ['from' => '2026-07-16', 'to' => '2026-07-16']])]);

        $this->assertStringNotContainsString('summed', $this->render(AudienceOverview::class, ['pageFilters' => ['period' => 'today']]));
    }

    public function test_an_unmeasured_window_is_no_comparison_never_a_drop(): void
    {
        $this->fakeApi(['summary' => self::summary(['comparison' => ['measured' => false], 'previous' => ['visitors' => 0]])]);

        $html = $this->render(AudienceOverview::class);

        $this->assertSame(5, substr_count($html, 'No comparison'));
        $this->assertStringNotContainsString('on the previous period', $html);
    }

    public function test_a_null_figure_is_never_shown_as_zero(): void
    {
        $this->fakeApi(['summary' => self::summary(['kpis' => ['bounce_rate' => null, 'avg_duration' => null]])]);

        $html = $this->render(AudienceOverview::class);

        $this->assertStringNotContainsString('0%', $html);
        $this->assertStringNotContainsString('0 s', $html);
        $this->assertSame(2, preg_match_all('/fi-wi-stats-overview-stat-value[^>]*>\s*–\s*</', $html));
    }

    public function test_the_chart_carries_both_series_and_describes_itself(): void
    {
        $this->fakeApi();

        $html = $this->render(AudienceChart::class);

        $this->assertStringContainsString('Between 131 and 142 visitors per day.', $html);
        $this->assertStringContainsString('131,142', $html);
        $this->assertStringContainsString('298,341', $html);
        $this->assertStringContainsString('Jul 16', $html);
    }

    public function test_hours_to_come_are_not_drawn_as_a_drop(): void
    {
        $this->travelTo('2026-07-16 10:30:00');
        $hours = static fn (string $day): array => array_map(static fn (int $hour): array => ['date' => sprintf('%s %02d:00', $day, $hour), 'visitors' => $hour < 10 ? 10 + $hour : 0, 'pageviews' => $hour < 10 ? 20 : 0, 'sessions' => 0], range(0, 23));

        $this->fakeApi(['timeseries' => ['granularity' => 'hour', 'data' => $hours('2026-07-16')]]);
        $this->assertStringContainsString('Between 10 and 19 visitors per hour.', $this->render(AudienceChart::class, ['pageFilters' => ['period' => 'today']]));
    }

    public function test_empty_hours_of_a_finished_day_stay(): void
    {
        $this->travelTo('2026-07-18 10:30:00');
        $this->fakeApi(['timeseries' => ['granularity' => 'hour', 'data' => [
            ['date' => '2026-07-16 22:00', 'visitors' => 4, 'pageviews' => 5], ['date' => '2026-07-16 23:00', 'visitors' => 0, 'pageviews' => 0],
        ]]]);

        $this->assertStringContainsString('Between 0 and 4 visitors per hour.', $this->render(AudienceChart::class));
    }

    public function test_weeks_cut_by_the_period_are_neither_a_minimum_nor_a_maximum(): void
    {
        $this->fakeApi(['timeseries' => ['granularity' => 'week', 'data' => array_map(
            static fn (int $visitors): array => ['date' => '2026-07-13', 'visitors' => $visitors, 'pageviews' => 1], [2, 40, 60, 1],
        )]]);

        $this->assertStringContainsString('Between 40 and 60 visitors per week', $this->render(AudienceChart::class));
    }

    public function test_the_tooltip_shows_both_series_at_once(): void
    {
        $this->fakeApi();

        $this->assertStringContainsString('"mode":"index"', str_replace(['\\u0022', '\\"'], '"', $this->render(AudienceChart::class)));
    }

    public function test_the_chart_step_follows_the_period(): void
    {
        $this->fakeApi();

        $this->render(AudienceChart::class, ['pageFilters' => ['period' => '12m']]);
        $this->render(AudienceChart::class, ['pageFilters' => ['period' => 'today']]);
        $this->render(AudienceChart::class, ['pageFilters' => ['period' => 'custom', 'from' => '2026-07-16', 'to' => '2025-01-01 00:00:00']]);

        $steps = Http::recorded()->map(fn (array $pair): array => [$pair[0]['period'], $pair[0]['granularity'] ?? null])->all();
        $this->assertSame([['12m', 'week'], ['today', null], ['custom:2025-01-01..2026-07-16', 'month']], $steps);
    }

    public function test_a_breakdown_changes_tab_and_only_to_a_known_dimension(): void
    {
        $this->fakeApi();
        $widget = Livewire::withoutLazyLoading()->test(Breakdown::class, ['group' => 'sources']);

        $widget->set('dimension', 'referrer');
        $widget->set('dimension', 'property&event=x')->assertOk();

        $asked = Http::recorded()->map(fn (array $pair): string => $pair[0]['dimension'])->all();
        $this->assertSame(['channel', 'referrer'], $asked);
    }

    public function test_the_group_cannot_be_changed_from_the_browser(): void
    {
        $this->fakeApi();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::withoutLazyLoading()->test(Breakdown::class)->set('group', 'events');
    }

    public function test_labels_sent_by_visitors_are_escaped(): void
    {
        $this->fakeApi(['breakdown' => ['data' => [['label' => '/<img src=x onerror=alert(1)>', 'value' => 5]], 'capped' => ['any' => false]]]);

        $html = Livewire::withoutLazyLoading()->test(Breakdown::class)->html();

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
    }

    public function test_labels_read_in_the_language_of_the_panel(): void
    {
        app()->setLocale('fr');
        $this->fakeApi(['breakdown' => ['data' => [['label' => 'FR', 'value' => 5], ['label' => null, 'value' => 2], ['label' => '~autres', 'value' => 1]], 'capped' => ['any' => true]]]);

        $html = $this->render(Breakdown::class, ['group' => 'places']);

        foreach (['France', 'Non renseigné', 'Autres valeurs, regroupées', "aucune visite n'est perdue"] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_a_goal_without_a_past_shows_no_change(): void
    {
        $this->fakeApi();

        $html = preg_replace('/\s+/', ' ', strip_tags($this->render(Goals::class)));

        $this->assertStringContainsString('Sign-up 126 3% +21%', $html);
        $this->assertStringContainsString('Pricing page 58 1.4% –', $html);
    }

    public function test_goals_have_no_change_when_the_comparison_window_was_not_measured(): void
    {
        $this->fakeApi(['goals' => ['goals' => [['name' => 'Sign-up', 'conversions' => 5, 'conversion_rate' => 1, 'previous_conversions' => 9]], 'comparison' => ['measured' => false]]]);

        $this->assertStringContainsString('Sign-up 5 1% –', preg_replace('/\s+/', ' ', strip_tags($this->render(Goals::class))));
    }

    public function test_a_site_without_goals_says_so(): void
    {
        $this->fakeApi(['goals' => ['goals' => []]]);

        $this->assertStringContainsString('No goal is defined', $this->render(Goals::class));
    }

    public function test_figures_are_cached_ten_minutes(): void
    {
        $this->fakeApi();
        $this->render(Goals::class);
        $this->render(Goals::class);
        Http::assertSentCount(1);

        $this->travel(9)->minutes();
        $this->render(Goals::class);
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->render(Goals::class);
        Http::assertSentCount(2);
    }

    public function test_visitors_online_are_read_again_every_minute(): void
    {
        $this->fakeApi();
        $this->render(AudienceOverview::class);
        $this->travel(51)->seconds();
        $this->render(AudienceOverview::class);

        $asked = Http::recorded()->map(fn (array $pair): string => basename((string) parse_url($pair[0]->url(), PHP_URL_PATH)))->countBy()->all();
        $this->assertSame(['summary' => 1, 'realtime' => 2, 'timeseries' => 1], $asked);
    }

    public function test_a_failure_is_retried_after_a_minute(): void
    {
        $this->fakeApi([], 500);
        $this->render(Goals::class);
        $this->render(Goals::class);
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->render(Goals::class);
        Http::assertSentCount(2);
    }

    public function test_known_figures_survive_an_outage_for_an_hour_at_most(): void
    {
        $isDown = false;
        Http::fake(function () use (&$isDown) {
            return $isDown ? Http::response([], 429) : Http::response(self::summary());
        });
        $status = fn (): string => $this->app->make(StatsClient::class)->summary(Period::fromFilters([]))['status'];

        $this->assertSame('ok', $status());
        $isDown = true;
        $this->travel(11)->minutes();
        $this->assertSame('ok', $status());
        $this->assertSame('ok', $status());
        Http::assertSentCount(2);

        $this->travel(48)->minutes();
        $this->assertSame('ok', $status());
        $this->travel(2)->minutes();
        $this->assertSame('unavailable', $status());
    }

    public function test_a_revoked_token_hides_the_known_figures(): void
    {
        $code = 200;
        Http::fake(function () use (&$code) {
            return Http::response(self::summary(), $code);
        });
        $status = fn (): string => $this->app->make(StatsClient::class)->summary(Period::fromFilters([]))['status'];

        $status();
        $code = 401;
        $this->travel(11)->minutes();
        $this->assertSame('rejected', $status());
    }

    public function test_visitors_online_are_never_older_than_five_minutes(): void
    {
        $isDown = false;
        Http::fake(function () use (&$isDown) {
            return $isDown ? Http::response([], 500) : Http::response(['visitors' => 3]);
        });
        $status = fn (): string => $this->app->make(StatsClient::class)->realtime()['status'];

        $status();
        $isDown = true;
        $this->travel(4)->minutes();
        $this->assertSame('ok', $status());
        $this->travel(61)->seconds();
        $this->assertSame('unavailable', $status());
    }

    public function test_the_same_figure_is_asked_once_at_a_time(): void
    {
        $read = fn (): string => $this->app->make(StatsClient::class)->summary(Period::fromFilters([]))['status'];
        $calls = 0;
        $seenMeanwhile = null;
        Http::fake(function () use (&$calls, &$seenMeanwhile, $read) {
            // Une autre personne ouvre la page pendant le deuxième appel.
            if (++$calls === 2) {
                $seenMeanwhile = $read();
            }

            return Http::response(self::summary());
        });

        $read();
        $this->travel(11)->minutes();
        $this->assertSame('ok', $read());
        $this->assertSame('ok', $seenMeanwhile);
        $this->assertSame(2, $calls);
    }

    public function test_a_first_figure_is_awaited_then_the_place_is_freed(): void
    {
        $read = fn (): string => $this->app->make(StatsClient::class)->summary(Period::fromFilters([]))['status'];
        $key = null;
        Event::listen(function (CacheMissed $event) use (&$key): void {
            $key ??= $event->key;
        });
        Sleep::fake();
        Sleep::whenFakingSleep(function () use (&$key): void {
            Cache::put($key, ['result' => ['status' => 'ok'], 'until' => now()->getTimestamp() + 60, 'expires' => now()->getTimestamp() + 60], 60);
        });
        $calls = 0;
        $seenMeanwhile = null;
        Http::fake(function () use (&$calls, &$seenMeanwhile, $read) {
            if (++$calls === 1) {
                $seenMeanwhile = $read();
            }

            return Http::response(self::summary());
        });

        $this->assertSame('ok', $read());
        $this->assertSame('ok', $seenMeanwhile);
        $this->assertSame(1, $calls);
        Sleep::assertSleptTimes(1);
        $this->assertTrue(Cache::lock($key.':lock', 1)->get());
    }

    public function test_a_figure_that_just_arrived_is_not_asked_again(): void
    {
        $this->fakeApi();
        $isFirst = true;
        // Un autre finit entre la lecture du cache et la prise du verrou.
        Event::listen(function (CacheMissed $event) use (&$isFirst): void {
            if ($isFirst) {
                $isFirst = false;
                Cache::put($event->key, ['result' => ['status' => 'ok'], 'until' => now()->getTimestamp() + 60, 'expires' => now()->getTimestamp() + 60], 60);
            }
        });

        $this->assertSame('ok', $this->app->make(StatsClient::class)->summary(Period::fromFilters([]))['status']);
        Http::assertNothingSent();
    }

    public function test_a_database_cache_without_its_lock_table_still_works(): void
    {
        config([
            'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.stores.database' => ['driver' => 'database', 'connection' => 'testing', 'table' => 'cache', 'lock_table' => 'cache_locks'],
        ]);
        Schema::connection('testing')->create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        $this->fakeApi();
        $client = new StatsClient($this->app->make('config'), Cache::store('database'), new RateLimiter(Cache::store('database')));

        $this->assertSame('ok', $client->summary(Period::fromFilters([]))['status']);
        $this->assertSame('ok', $client->summary(Period::fromFilters([]))['status']);
        Http::assertSentCount(1);
    }

    /** SQLite refuse l'écriture quand un autre widget écrit : le chiffre s'affiche, il n'est pas gardé. */
    public function test_a_cache_that_refuses_to_answer_does_not_break_the_panel(): void
    {
        config([
            'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.stores.database' => ['driver' => 'database', 'connection' => 'testing', 'table' => 'missing', 'lock_table' => 'missing_locks'],
        ]);
        $this->fakeApi();
        $client = new StatsClient($this->app->make('config'), Cache::store('database'), new RateLimiter(Cache::store('database')));

        $this->assertSame('ok', $client->summary(Period::fromFilters([]))['status']);
    }

    public function test_calls_to_the_api_are_capped_each_minute(): void
    {
        $this->freezeTime();
        $this->fakeApi();
        $read = fn (int $days): string => $this->app->make(StatsClient::class)->summary(Period::fromFilters([
            'period' => 'custom', 'from' => now()->subDays($days)->toDateString(), 'to' => now()->toDateString(),
        ]))['status'];

        for ($days = 1; $days <= StatsClient::CALLS_PER_MINUTE; $days++) {
            $this->assertSame('ok', $read($days));
        }
        $this->assertSame('unavailable', $read(200));
        $this->assertSame('ok', $read(1));
        Http::assertSentCount(StatsClient::CALLS_PER_MINUTE);

        $this->travel(61)->seconds();
        $this->assertSame('ok', $read(200));
    }

    /** @param array<string, mixed> $bodies */
    #[DataProvider('hostileAnswers')]
    public function test_a_hostile_answer_never_breaks_a_widget(string $widget, array $bodies): void
    {
        $this->fakeApi($bodies);

        $this->assertLessThan(40_000, strlen($this->render($widget)));
    }

    public static function hostileAnswers(): array
    {
        $huge = ['visitors' => 1e30, 'pageviews' => PHP_INT_MAX, 'avg_duration' => 1e300, 'bounce_rate' => -5];

        return [
            'numbers out of range' => [AudienceOverview::class, ['summary' => self::summary(['kpis' => $huge, 'previous' => ['visitors' => 1]])]],
            'unreadable dates' => [AudienceChart::class, ['timeseries' => ['data' => [['date' => 'garbage', 'visitors' => 1], ['date' => '2026-07-16 99:99', 'visitors' => 1e30]]]]],
            'too many rows' => [Breakdown::class, ['breakdown' => ['data' => array_fill(0, 5_000, ['label' => str_repeat('x', 5_000), 'value' => 1e30])]]],
            'huge goal' => [Goals::class, ['goals' => ['goals' => [['name' => str_repeat('x', 500_000), 'conversions' => 1e30]]]]],
        ];
    }

    public function test_the_token_stays_out_of_exception_traces(): void
    {
        $token = (new \ReflectionMethod(StatsClient::class, 'fetch'))->getParameters()[1];

        $this->assertSame('token', $token->getName());
        $this->assertCount(1, $token->getAttributes(\SensitiveParameter::class));
    }

    public function test_only_https_or_http_on_this_machine_is_reached(): void
    {
        $this->fakeApi();
        foreach (['ftp://localhost/x', 'http://localhost.evil.test/x', 'http://localhost@evil.test/x'] as $endpoint) {
            config(['quiet-metrics-filament.endpoint' => $endpoint]);
            $this->assertStringContainsString('must use https', $this->render(Goals::class));
            $this->assertNull(app(StatsClient::class)->dashboardUrl());
        }
        Http::assertNothingSent();

        config(['quiet-metrics-filament.endpoint' => 'http://localhost:8000/api/v1/collect']);
        $this->assertSame('http://localhost:8000/app', app(StatsClient::class)->dashboardUrl());
    }

    public function test_the_token_travels_in_the_header_over_https_only(): void
    {
        $this->fakeApi();
        $this->render(Goals::class);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN) && ! str_contains($request->url(), 'readToken'));

        config(['quiet-metrics-filament.endpoint' => 'http://stats.example.test/api/v1/collect']);
        $this->assertStringContainsString('must use https', $this->render(Goals::class));
        Http::assertSentCount(1);
    }
}
