<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Tests;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Pages\Audience;
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AudiencePageTest extends TestCase
{
    public function test_the_page_names_the_site_and_the_dates_actually_served(): void
    {
        $this->fakeApi();

        Livewire::test(Audience::class)
            ->assertOk()
            ->assertSee('monsite.fr, from June 17, 2026 to July 16, 2026')
            ->assertSee('https://stats.example.test/app');
    }

    public function test_a_single_day_is_not_written_as_a_range(): void
    {
        $this->fakeApi(['summary' => self::summary(['period' => ['from' => '2026-07-16']])]);

        Livewire::test(Audience::class)->assertSee('monsite.fr, July 16, 2026');
    }

    public function test_the_page_is_reachable_and_listed_in_the_navigation(): void
    {
        $this->fakeApi();

        $this->get(Audience::getUrl())->assertOk()->assertSee('Audience');
        $this->assertStringEndsWith('/admin/audience', Audience::getUrl());
        $this->assertSame('Site', Audience::getNavigationGroup());
        $this->assertSame(7, Audience::getNavigationSort());
    }

    public function test_the_token_never_reaches_the_browser(): void
    {
        $this->fakeApi();

        $html = (string) $this->get(Audience::getUrl())->getContent();
        foreach ([AudienceOverview::class, AudienceChart::class, Breakdown::class, Goals::class] as $widget) {
            $html .= Livewire::withoutLazyLoading()->test($widget)->html();
        }

        $this->assertStringNotContainsString('readToken', $html);
    }

    public function test_an_unauthorized_user_reaches_neither_the_page_nor_a_widget(): void
    {
        $this->fakeApi();
        self::$authorized = false;

        $this->get(Audience::getUrl())->assertForbidden();
        $this->assertFalse(Audience::canAccess());
        foreach ([AudienceOverview::class, AudienceChart::class, Breakdown::class, Goals::class] as $widget) {
            $this->assertFalse($widget::canView());
        }
        Livewire::withoutLazyLoading()->test(Goals::class)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_access_is_checked_again_on_every_livewire_request(): void
    {
        $this->fakeApi();
        $widget = Livewire::withoutLazyLoading()->test(Breakdown::class, ['group' => 'sources']);
        self::$authorized = false;

        $widget->set('dimension', 'referrer')->assertForbidden();
    }

    /** Sans compter sur Filament, dont les premières versions 4 et 5 ne relisent pas `canView()`. */
    public function test_each_widget_checks_access_by_itself(): void
    {
        self::$authorized = false;

        foreach ([AudienceOverview::class, AudienceChart::class, Breakdown::class, Goals::class] as $widget) {
            try {
                (new $widget)->bootReadsStats();
                $this->fail($widget);
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_the_rule_follows_a_widget_placed_in_another_panel(): void
    {
        Filament::registerPanel(Panel::make()->id('other')->path('other'));
        Filament::setCurrentPanel(Filament::getPanel('other'));

        $this->assertTrue(Goals::canView());
        self::$authorized = false;
        $this->assertFalse(Goals::canView());
    }

    #[DataProvider('failures')]
    public function test_a_failure_shows_one_neutral_message_and_no_widget(int $code, array $body, string $message): void
    {
        $this->fakeApi(['summary' => $body + ['message' => 'secret detail']], $code);

        Livewire::test(Audience::class)
            ->assertSee($message)
            ->assertDontSee('secret detail')
            ->assertDontSeeLivewire(Goals::class);
    }

    public static function failures(): array
    {
        return [
            'invalid token' => [401, [], 'did not accept the read token'],
            'unknown site' => [404, [], 'did not accept the read token'],
            'plan or scope' => [403, [], 'refused access'],
            'terms' => [403, ['reason' => 'terms_acceptance_required'], 'awaits your acceptance'],
            'rate limit' => [429, [], 'unavailable for now'],
            'server error' => [500, [], 'unavailable for now'],
            'malformed 200' => [200, ['kpis' => 'x'], 'unavailable for now'],
            'redirect' => [302, [], 'unavailable for now'],
        ];
    }

    public function test_missing_settings_are_named_and_nothing_is_sent(): void
    {
        config(['quiet-metrics-filament.read_token' => null]);
        Http::fake();

        Livewire::test(Audience::class)->assertSee('QUIET_METRICS_READ_TOKEN');
        Http::assertNothingSent();
    }

    public function test_the_chosen_period_and_comparison_are_sent(): void
    {
        $this->fakeApi();

        Livewire::test(Audience::class)->set('filters.period', '7d')->set('filters.compare', 'year')->assertOk();

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::API.'summary') && $request['period'] === '7d' && $request['compare'] === 'year');
    }

    /** @param array<string, mixed> $filters */
    #[DataProvider('forgedFilters')]
    public function test_forged_filters_never_reach_the_api(array $filters): void
    {
        $this->fakeApi();

        $this->get(Audience::getUrl().'?'.http_build_query(['filters' => $filters]))->assertOk();

        Http::assertSent(fn (Request $request): bool => $request['period'] === '30d' && $request['compare'] === 'previous');
        Http::assertSentCount(1);
    }

    public static function forgedFilters(): array
    {
        return [
            'injection' => [['period' => '7d&dimension=page', 'compare' => '../..']],
            'array' => [['period' => ['x'], 'compare' => ['y']]],
            'text dates' => [['period' => 'custom', 'from' => 'x', 'to' => '..;filters=y']],
            'array dates' => [['period' => 'custom', 'from' => ['x'], 'to' => ['y']]],
            'too long' => [['period' => 'custom', 'from' => '2020-01-01', 'to' => '2026-01-01']],
        ];
    }

    /** Filament relit les filtres de la session à l'ouverture suivante. */
    public function test_a_forged_filter_does_not_stay_in_the_session(): void
    {
        $this->fakeApi();
        Livewire::test(Audience::class)->set('filters.period', 'custom')->set('filters.from', ['x']);

        $this->get(Audience::getUrl())->assertOk();
    }

    public function test_dates_to_come_stop_today_and_other_dates_are_announced(): void
    {
        $this->travelTo('2026-07-16 10:00:00');
        $this->assertSame('custom:2026-07-01..2026-07-16', Period::fromFilters(['period' => 'custom', 'from' => '2026-07-01', 'to' => '2027-01-05'])->value);
        $this->assertSame('30d', Period::fromFilters(['period' => 'custom', 'from' => '2026-08-01', 'to' => '2027-01-05'])->value);

        $this->fakeApi();
        Livewire::withQueryParams(['filters' => ['period' => 'custom', 'from' => '2026-07-01', 'to' => '2026-07-16']])->test(Audience::class)
            ->assertSee('the dates you chose are not available');
    }

    public function test_only_real_dates_make_a_custom_period(): void
    {
        foreach ([['2026-02-31', '2026-03-02'], ['2026-07-01', null], ["2026-07-01\n", '2026-07-02'], ['2026-07-01..2026-07-02', '2026-07-02']] as [$from, $to]) {
            $this->assertSame('30d', Period::fromFilters(['period' => 'custom', 'from' => $from, 'to' => $to])->value);
        }
        $this->assertSame('custom:2026-07-01..2026-07-16', Period::fromFilters(['period' => 'custom', 'from' => '2026-07-16', 'to' => '2026-07-01'])->value);
    }

    public function test_every_message_exists_in_both_languages(): void
    {
        $flatten = static fn (string $locale): array => array_keys(Arr::dot(require __DIR__."/../lang/{$locale}/messages.php"));

        $this->assertSame($flatten('en'), $flatten('fr'));
    }
}
