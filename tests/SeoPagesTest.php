<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use QuietMetrics\Filament\Pages\Audience;
use QuietMetrics\Filament\Pages\Rankings;
use QuietMetrics\Filament\Pages\SearchPositions;
use QuietMetrics\Filament\Pages\SeoHealth;
use QuietMetrics\Filament\Widgets\DecliningPages;
use QuietMetrics\Filament\Widgets\GoogleMovers;
use QuietMetrics\Filament\Widgets\GoogleOverview;
use QuietMetrics\Filament\Widgets\GoogleRanking;
use QuietMetrics\Filament\Widgets\SeoChanges;
use QuietMetrics\Filament\Widgets\SeoIssues;
use QuietMetrics\Filament\Widgets\SeoOverview;

final class SeoPagesTest extends TestCase
{
    private const WIDGETS = [SeoOverview::class, SeoIssues::class, DecliningPages::class, SeoChanges::class, GoogleOverview::class, GoogleRanking::class, GoogleMovers::class];

    /** @param array<string, mixed> $parameters */
    private function text(string $widget, array $parameters = []): string
    {
        $html = html_entity_decode(Livewire::withoutLazyLoading()->test($widget, $parameters)->html());

        return (string) preg_replace('/\s+/', ' ', strip_tags($html));
    }

    public function test_each_page_opens_and_the_four_are_tabs_of_a_single_menu_entry(): void
    {
        $this->fakeApi();

        $html = (string) $this->get(SeoHealth::getUrl())->assertOk()->assertSee('monsite.fr, analysed on July 15, 2026, 244 pages')->getContent();
        foreach ([Audience::class, Rankings::class, SeoHealth::class, SearchPositions::class] as $page) {
            $this->assertStringContainsString($page::getUrl().'"', $html);
        }
        $this->get(SearchPositions::getUrl())->assertOk()->assertSee('from June 17, 2026 to July 14, 2026. Google publishes');

        $this->assertTrue(Audience::shouldRegisterNavigation());
        $this->assertFalse(Rankings::shouldRegisterNavigation() || SeoHealth::shouldRegisterNavigation() || SearchPositions::shouldRegisterNavigation());
    }

    public function test_seo_has_its_own_rule_on_top_of_the_audience_one(): void
    {
        $this->fakeApi();
        self::$seoAuthorized = false;

        foreach ([SeoHealth::class, SearchPositions::class] as $page) {
            $this->get($page::getUrl())->assertForbidden();
        }
        foreach (self::WIDGETS as $widget) {
            $this->assertFalse($widget::canView());
            Livewire::withoutLazyLoading()->test($widget)->assertForbidden();
        }
        Http::assertNothingSent();

        // Les onglets SEO disparaissent, l'audience reste.
        $this->get(Audience::getUrl())->assertOk()->assertDontSee(SeoHealth::getUrl());

        // Autoriser le SEO n'ouvre rien à qui ne voit pas l'audience.
        [self::$authorized, self::$seoAuthorized] = [false, true];
        $this->assertFalse(SeoHealth::canAccess());
    }

    public function test_access_is_checked_again_on_every_livewire_request(): void
    {
        $this->fakeApi();
        $widget = Livewire::withoutLazyLoading()->test(SeoIssues::class);
        self::$seoAuthorized = false;

        $widget->set('tableSearch', 'x')->assertForbidden();
    }

    public function test_a_change_of_dates_that_cannot_be_read_replaces_the_figures_at_once(): void
    {
        $this->fakeApi();
        $page = Livewire::test(SearchPositions::class)->assertDontSee('No figures to show');
        Http::swap(new Factory);
        $this->fakeApi(['search-console' => []], 422);

        $page->set('filters.period', '12m')->assertSee('No figures to show')->assertDontSeeLivewire(GoogleOverview::class);
    }

    public function test_a_page_already_open_closes_with_the_right_to_see_it(): void
    {
        $this->fakeApi();
        $page = Livewire::test(SearchPositions::class)->assertOk();
        self::$seoAuthorized = false;

        $page->set('filters.period', '7d')->assertForbidden();
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('refusals')]
    public function test_each_refusal_says_what_to_do_and_where(string $page, string $endpoint, int $code, array $body, string $message, ?string $link): void
    {
        $this->fakeApi([$endpoint => $body + ['message' => 'secret detail']], $code);

        $response = Livewire::test($page)->assertSee($message)->assertDontSee('secret detail')->assertDontSeeLivewire(SeoIssues::class);

        $link === null ? $response->assertDontSee('/app/') : $response->assertSee('https://stats.example.test/app'.$link);
    }

    /** @return array<string, array{class-string, string, int, array<string, mixed>, string, ?string}> */
    public static function refusals(): array
    {
        return [
            'plan, audience' => [Audience::class, 'summary', 403, ['reason' => 'plan_required'], 'Your Quiet Metrics plan does not include these figures', '/subscription'],
            'plan, rankings' => [Rankings::class, 'summary', 403, ['reason' => 'plan_required'], 'Your Quiet Metrics plan does not include these figures', '/subscription'],
            'plan, seo' => [SeoHealth::class, 'seo', 403, ['reason' => 'plan_required'], 'Your Quiet Metrics plan does not include these figures', '/subscription'],
            'site' => [Audience::class, 'summary', 403, ['reason' => 'site_not_covered'], 'does not cover this site', '/api-tokens'],
            'token without seo' => [SeoHealth::class, 'seo', 403, ['reason' => 'seo_not_allowed'], 'does not allow SEO reading', '/api-tokens'],
            'token without seo, google' => [SearchPositions::class, 'search-console', 403, ['reason' => 'seo_not_allowed'], 'does not allow SEO reading', '/api-tokens'],
            'account' => [SeoHealth::class, 'seo', 403, ['reason' => 'account_closed'], 'is closed for now', null],
            'terms' => [SeoHealth::class, 'seo', 403, ['reason' => 'terms_acceptance_required'], 'awaits your acceptance', '/conditions'],
            'seo switched off' => [SeoHealth::class, 'seo', 404, ['reason' => 'seo_unavailable'], 'does not offer these figures', null],
            'unknown reason' => [SeoHealth::class, 'seo', 403, ['reason' => ['x']], 'refused access', null],
            'never analysed' => [SeoHealth::class, 'seo', 200, self::seo(['analysed' => false, 'last_crawl' => null, 'score' => null, 'declining' => null]), 'has not been analysed yet', '/seo'],
            'not verified' => [SeoHealth::class, 'seo', 200, self::seo(['analysed' => false, 'verification' => 'missing', 'last_crawl' => null]), 'could not check that this site is yours', '/seo'],
            'google disconnected' => [SearchPositions::class, 'search-console', 200, self::google(['state' => 'disconnected']), 'is not connected for this site', '/seo'],
            'google broken' => [SearchPositions::class, 'search-console', 200, self::google(['state' => 'broken']), 'no longer works', '/seo'],
            'google without property' => [SearchPositions::class, 'search-console', 200, self::google(['state' => 'no_property']), 'no property is chosen', '/seo'],
            'google importing' => [SearchPositions::class, 'search-console', 200, self::google(['state' => 'importing']), 'are being imported', null],
            'google not published yet' => [SearchPositions::class, 'search-console', 200, self::google(['period' => null]), 'two to three days late', null],
            'google unknown state' => [SearchPositions::class, 'search-console', 200, self::google(['state' => 'status.x']), 'unavailable for now', null],
        ];
    }

    public function test_the_seo_widgets_show_the_score_the_issues_and_what_to_do(): void
    {
        $this->fakeApi();

        $overview = $this->text(SeoOverview::class);
        foreach (['81 / 100', 'Critical', 'Pages in error', '1,932'] as $expected) {
            $this->assertStringContainsString($expected, $overview);
        }

        $issues = $this->text(SeoIssues::class);
        foreach (['Title missing', 'Give this page a title.', '/pricing', '1,284', 'The whole site'] as $expected) {
            $this->assertStringContainsString($expected, $issues);
        }

        $this->assertStringContainsString('/blog/old-guide 400 300 200 -50%', $this->text(DecliningPages::class));
        $this->assertStringContainsString('Prices and plans', $this->text(SeoChanges::class));
    }

    public function test_the_issues_are_filtered_by_severity_without_another_call(): void
    {
        $this->fakeApi();

        Livewire::withoutLazyLoading()->test(SeoIssues::class)->filterTable('severity', 'critical')->assertSee('Site blocked')->assertDontSee('Title missing');
        Http::assertSentCount(1);
    }

    /** Un historique trop court ne dit pas « aucune page ne recule ». */
    public function test_an_empty_list_says_whether_the_site_was_analysed(): void
    {
        $empty = ['seo/issues' => ['total' => 0, 'data' => []], 'seo/changes' => ['days' => 30, 'data' => []]];

        $this->fakeApi($empty);
        $this->assertStringContainsString('No open issue in the latest analysis.', $this->text(SeoIssues::class));
        $this->assertStringContainsString('No change found over 30 days.', $this->text(SeoChanges::class));
    }

    public function test_a_search_without_result_is_not_good_news_either(): void
    {
        $this->fakeApi();

        Livewire::withoutLazyLoading()->test(SeoIssues::class)->set('tableSearch', 'zzz')
            ->assertSee('Nothing matches this search.')->assertDontSee('No open issue');
    }

    public function test_an_empty_list_of_a_site_never_analysed_is_not_good_news(): void
    {
        $this->fakeApi(['seo/issues' => ['total' => 0, 'data' => []], 'seo/changes' => ['days' => 30, 'data' => []], 'seo' => self::seo(['analysed' => false])]);

        foreach ([SeoIssues::class, SeoChanges::class] as $widget) {
            $text = $this->text($widget);
            $this->assertStringContainsString('has not been analysed yet', $text);
            $this->assertStringNotContainsString('No open issue', $text);
        }
    }

    public function test_an_unknown_decline_is_not_called_none(): void
    {
        $this->fakeApi(['seo' => self::seo(['declining' => null])]);
        $this->assertStringContainsString('not enough history', $this->text(DecliningPages::class));
    }

    public function test_a_page_nobody_loses_says_so(): void
    {
        $this->fakeApi(['seo' => self::seo(['declining' => []])]);
        $this->assertStringContainsString('No page is losing', $this->text(DecliningPages::class));
    }

    public function test_the_language_of_the_panel_is_asked_and_kept_apart_in_the_cache(): void
    {
        $this->fakeApi();
        $this->text(SeoIssues::class);
        app()->setLocale('fr');
        $this->text(SeoIssues::class);

        $this->assertSame([['en'], ['fr']], Http::recorded()->map(fn (array $pair): array => $pair[0]->header('Accept-Language'))->all());
    }

    public function test_a_lower_position_is_a_gain(): void
    {
        $this->fakeApi();

        $overview = $this->text(GoogleOverview::class);
        foreach (['420', '+5% on the previous period', '+0.2 pt on the previous period', 'Places gained: +1.2 on the previous period', 'Unchanged on the previous period'] as $expected) {
            $this->assertStringContainsString($expected, $overview);
        }

        $ranking = $this->text(GoogleRanking::class);
        $this->assertStringContainsString('+1.9', $ranking);
        $this->assertStringContainsString('bakery near me', $ranking);
        $this->assertStringContainsString('sourdough bread 5.1 3.2 +1.9', $this->text(GoogleMovers::class));
        $this->assertStringContainsString('croissant recipe 11.5 18 -6.5', $this->text(GoogleMovers::class, ['way' => 'down']));
    }

    public function test_without_a_previous_period_google_shows_no_change_at_all(): void
    {
        $this->fakeApi(['search-console' => self::google(['previous' => null, 'previous_totals' => null, 'movers' => null])]);

        $this->assertSame(4, substr_count($this->text(GoogleOverview::class), 'No comparison'));
        $this->assertStringContainsString('No clear change', $this->text(GoogleMovers::class));
    }

    public function test_only_the_two_lists_google_gives_are_asked(): void
    {
        $this->fakeApi();
        $this->text(GoogleRanking::class, ['pageFilters' => ['google' => 'page']]);
        $this->text(GoogleRanking::class, ['pageFilters' => ['google' => 'country', 'page' => '/pricing']]);

        $this->assertSame(['page', 'query'], Http::recorded()->map(fn (array $pair): string => $pair[0]['dimension'])->all());
        Http::assertNotSent(fn (Request $request): bool => isset($request['filters']));
    }

    public function test_the_token_never_reaches_the_browser(): void
    {
        $this->fakeApi();

        $html = (string) $this->get(SeoHealth::getUrl())->getContent().$this->get(SearchPositions::getUrl())->getContent().$this->get(Rankings::getUrl())->getContent();
        foreach (self::WIDGETS as $widget) {
            $html .= Livewire::withoutLazyLoading()->test($widget)->html();
        }

        $this->assertStringNotContainsString('readToken', $html);
    }

    /** Ces textes viennent de Google et du site analysé : jamais du code. */
    public function test_labels_from_google_and_from_the_site_are_escaped(): void
    {
        $hostile = '<img src=x onerror=alert(1)>';
        $this->fakeApi([
            'search-console' => self::google(['data' => [['value' => $hostile, 'clicks' => 1, 'impressions' => 1, 'ctr' => 1, 'position' => 1]], 'movers' => ['up' => [['label' => $hostile, 'position' => 1, 'previous_position' => 9]]]]),
            'seo/issues' => ['total' => 1, 'data' => [['severity' => 'critical', 'label' => $hostile, 'advice' => $hostile, 'path' => $hostile, 'views_30d' => 1]]],
            'seo/changes' => ['data' => [['detected_at' => '2026-07-14', 'label' => $hostile, 'path' => $hostile, 'before' => $hostile, 'after' => $hostile]]],
            'seo' => self::seo(['declining' => [['path' => $hostile, 'windows' => [3, 2, 1]]]]),
        ]);

        foreach (self::WIDGETS as $widget) {
            $this->assertStringNotContainsString('<img src=x', Livewire::withoutLazyLoading()->test($widget)->html(), $widget);
        }
    }
}
