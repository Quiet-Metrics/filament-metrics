<?php

declare(strict_types=1);

namespace QuietMetrics\Filament\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use QuietMetrics\Filament\Api\Period;
use QuietMetrics\Filament\Pages\Audience;
use QuietMetrics\Filament\Pages\Rankings;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;
use QuietMetrics\Filament\Widgets\RankingTable;

final class FiltersAndRankingsTest extends TestCase
{
    public function test_a_click_filters_every_compatible_figure_and_the_filter_can_be_removed(): void
    {
        $this->fakeApi();
        $page = Livewire::test(Audience::class)->dispatch('quiet-metrics-filter', dimension: 'page', value: '/pricing');

        $page->assertSet('filters.qm_page', '/pricing')->assertSee('Page: /pricing')->assertSee('Remove this filter');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/summary') && ($request['filters'] ?? null) === 'page:/pricing');

        $page->call('removeFilter', 'page')->assertDontSee('Page: /pricing');
        $this->assertArrayNotHasKey('qm_page', $page->get('filters') ?? []);
    }

    public function test_two_filters_are_sent_together_to_every_widget(): void
    {
        $this->fakeApi();
        $filters = ['period' => '7d', 'qm_page' => '/pricing', 'qm_country' => 'FR'];

        foreach ([AudienceOverview::class, Breakdown::class] as $widget) {
            Livewire::withoutLazyLoading()->test($widget, ['pageFilters' => $filters])->assertOk();
        }

        $sent = Http::recorded()->map(fn (array $pair): string => basename((string) parse_url($pair[0]->url(), PHP_URL_PATH)).' '.($pair[0]['filters'] ?? '-'))->unique()->sort()->values()->all();
        $this->assertSame(['breakdown page:/pricing;country:FR', 'realtime -', 'summary page:/pricing;country:FR', 'timeseries page:/pricing;country:FR'], $sent);
    }

    public function test_the_filters_of_a_host_dashboard_are_not_ours(): void
    {
        $this->fakeApi();
        $filters = ['period' => '7d', 'source' => 'shop', 'country' => 'FR', 'page' => '/x'];

        foreach ([AudienceOverview::class, Breakdown::class, Goals::class] as $widget) {
            Livewire::withoutLazyLoading()->test($widget, ['pageFilters' => $filters])->assertOk()->assertDontSee('remove the filter');
        }

        Http::assertSent(fn (Request $request): bool => ($request['period'] ?? null) === '7d');
        Http::assertNotSent(fn (Request $request): bool => isset($request['filters']));
    }

    /** L'état vient du navigateur : une liste à la place d'un texte se refuse, sans erreur 500. */
    public function test_a_list_in_place_of_a_text_is_ignored(): void
    {
        $this->fakeApi();

        Livewire::test(Audience::class)
            ->dispatch('quiet-metrics-filter', dimension: ['page'], value: ['/x'])
            ->call('removeFilter', ['page'])
            ->assertOk();
        Http::assertNotSent(fn (Request $request): bool => isset($request['filters']));
    }

    /** L'API refuse un filtre sur les objectifs : aucun appel, et une phrase au lieu d'une panne. */
    public function test_goals_say_they_are_counted_for_the_whole_site(): void
    {
        Http::fake();

        Livewire::withoutLazyLoading()->test(Goals::class, ['pageFilters' => ['qm_page' => '/pricing']])->assertSee('remove the filter to see these figures');
        Http::assertNothingSent();
    }

    #[DataProvider('refusedFilters')]
    public function test_a_forged_filter_never_reaches_the_api(string $dimension, string $value): void
    {
        $this->fakeApi();

        Livewire::test(Audience::class)->dispatch('quiet-metrics-filter', dimension: $dimension, value: $value)->assertOk();
        $this->get(Audience::getUrl().'?'.http_build_query(['filters' => ['qm_'.$dimension => $value]]))->assertOk();

        Http::assertNotSent(fn (Request $request): bool => isset($request['filters']));
    }

    /** @return array<string, array{string, string}> */
    public static function refusedFilters(): array
    {
        return [
            'second filter in the value' => ['page', '/a;country:FR'],
            'unknown dimension' => ['property', 'x'],
            'operator in the dimension' => ['page!', '/a'],
            'control character' => ['page', "/a\nb"],
            'empty' => ['page', ''],
            'cut label' => ['page', '/'.str_repeat('a', 299)],
            'grouped values' => ['page', '~autres'],
        ];
    }

    public function test_a_value_that_is_not_one_line_of_utf8_is_refused(): void
    {
        $this->assertFalse(Period::canFilter('page', "/\xff") || Period::canFilter('page', "/a\n"));
        $this->assertTrue(Period::canFilter('page', '/été?a=b:c'));
    }

    /** Ailleurs que sur la page Audience, personne n'écoute le clic. */
    public function test_rows_are_clickable_on_the_audience_page_only(): void
    {
        $this->fakeApi();

        $this->assertStringNotContainsString('quiet-metrics-filter', Livewire::withoutLazyLoading()->test(Breakdown::class)->html());

        $html = Livewire::withoutLazyLoading()->test(Breakdown::class, ['isFilterable' => true])->html();
        // Une ligne sur deux : « autres valeurs, regroupées » ne désigne aucune page.
        $this->assertSame(1, substr_count($html, "'quiet-metrics-filter'"));
    }

    public function test_a_hostile_label_stays_inside_its_attribute(): void
    {
        $this->fakeApi(['breakdown' => ['data' => [['label' => '/"\'><img src=x onerror=alert(1)>', 'value' => 5]], 'capped' => ['any' => false]]]);

        $html = Livewire::withoutLazyLoading()->test(Breakdown::class, ['isFilterable' => true])->html();

        $this->assertStringNotContainsString('<img', $html);
        $this->assertSame(1, preg_match('/wire:click="(\$dispatch\(\'quiet-metrics-filter\'[^"]*)"/', $html));
    }

    public function test_the_period_follows_from_one_tab_to_the_next(): void
    {
        $this->fakeApi();

        Livewire::test(Audience::class)->set('filters.period', '7d');

        Livewire::test(Rankings::class)->assertSet('filters.period', '7d');
    }

    public function test_dates_too_old_for_a_filter_are_not_called_an_outage(): void
    {
        $this->fakeApi(['summary' => ['message' => 'secret detail']], 422);

        Livewire::test(Audience::class)->assertSee('These dates cannot be read as requested')->assertDontSee('secret detail');
    }

    public function test_the_rankings_page_lists_searches_and_gives_a_share(): void
    {
        $this->fakeApi(['breakdown' => ['data' => [['label' => 'FR', 'value' => 75], ['label' => 'DE', 'value' => 25]], 'capped' => ['any' => false]]]);

        $this->get(Rankings::getUrl())->assertOk();
        $table = Livewire::withoutLazyLoading()->test(RankingTable::class, ['pageFilters' => ['ranking' => 'country']]);

        $table->assertSee(['France', 'Germany', '75%', '25%']);
        $table->searchTable('germ')->assertSee('Germany')->assertDontSee('France');
        // Tout vient du même appel : ni la recherche ni les pages n'en font un autre.
        Http::assertSentCount(1 + 1);
        Http::assertSent(fn (Request $request): bool => ($request['dimension'] ?? null) === 'country' && $request['limit'] === 500);
    }

    public function test_an_unknown_ranking_falls_back_to_the_pages(): void
    {
        $this->fakeApi();

        Livewire::withoutLazyLoading()->test(RankingTable::class, ['pageFilters' => ['ranking' => 'property&event=x']])->assertOk();

        Http::assertSent(fn (Request $request): bool => ($request['dimension'] ?? null) === 'page');
    }

    public function test_a_search_never_leaves_the_reader_on_an_empty_page(): void
    {
        $this->fakeApi(['breakdown' => ['data' => array_map(static fn (int $i): array => ['label' => '/page-'.$i, 'value' => 1000 - $i], range(1, 60)), 'capped' => ['any' => false]]]);

        Livewire::withoutLazyLoading()->test(RankingTable::class)
            ->call('gotoPage', 3)->assertSee('/page-60')
            ->set('tableSearch', '/page-7')->assertSee('/page-7');
    }
}
