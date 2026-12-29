# quiet-metrics/filament-metrics

![Quiet Metrics: Filament plugin](art/banner.png)

> 🇫🇷 [Version française](README.fr.md)

[Quiet Metrics](https://quietmetrics.dev) (QuietSystems) inside [Filament](https://filamentphp.com): **audience, rankings, SEO health and Google positions** in your own admin, as pages and as widgets. The plugin only reads statistics, server side, through the [read API](https://quietmetrics.dev/docs/api). It measures nothing by itself: for that, use the [script or the Laravel bridge](https://quietmetrics.dev/docs/laravel).

Compatible with Filament 4 and 5, Laravel 12 and 13, PHP >= 8.3.

![The Audience page in a Filament panel](art/audience-light.png)

<details>
<summary>Dark mode</summary>

![The Audience page in dark mode](art/audience-dark.png)

</details>

| Rankings | SEO health | Google positions |
|---|---|---|
| ![Rankings](art/rankings.png) | ![SEO health](art/seo.png) | ![Google positions](art/google.png) |

The pages follow your panel: its colors, its light or dark mode, its language (English and French). There is no stylesheet to publish and no theme to compile.

## Requirements

The read API is reserved for the Pro and Agency plans and ongoing trials. On another plan, the page says so and links to the plans.

## Installation

```bash
composer require quiet-metrics/filament-metrics
```

1. In Quiet Metrics, **Dashboard → API tokens**, create a token **restricted to this site**. Tick **Allow SEO reading** if you want the SEO health and Google positions pages: the box is unticked by default, and an existing token does not get it. The token only reads and is separate from the collection keys: revoking it never stops measurement.
2. Add it to `.env`, next to the public key of the site:

   ```dotenv
   # The site to show. Already set if this application is measured by the Laravel bridge.
   QUIET_METRICS_PUBLIC_KEY=qm_pub_xxxx
   QUIET_METRICS_READ_TOKEN=12|xxxxxxxxxxxxxxxx
   ```

3. Register the plugin in your panel provider:

   ```php
   use QuietMetrics\Filament\QuietMetricsPlugin;

   $panel->plugin(QuietMetricsPlugin::make());
   ```

An **Audience** entry appears in the menu, at `/audience`; the other pages are its tabs. After a change to `.env` with a cached configuration, run `php artisan config:cache` again.

## One site, yours

The plugin shows **one site per application**: the one whose public key is in `QUIET_METRICS_PUBLIC_KEY`. It is the variable the Laravel bridge already uses, so by default you see the domain this application measures. The page always names the site that answered and the dates it covers. No visitor of your admin can choose another site, and a token restricted to this site could not read another one anyway.

## Who sees the figures

By default, every user who can open the panel. To restrict it:

```php
$panel->plugin(
    QuietMetricsPlugin::make()
        ->authorize(fn (): bool => auth()->user()->isAdmin())
        ->authorizeSeo(fn (): bool => auth()->user()->isSeoManager())
        ->navigationGroup('Site')
        ->navigationSort(10),
);
```

`authorize()` covers every page and widget. `authorizeSeo()` adds a condition for the SEO and Google pages: someone who cannot see the audience never sees them. Both are checked again on every request. A widget placed elsewhere, in another panel or a Blade view, follows it too. If no panel registers the plugin, a widget is visible to anyone who opens the page that holds it.

## Audience

- **Figures**: visitors online now, then daily visitors (summed), page views, sessions, bounce rate and average duration with their change.
- **Period**: today, yesterday, last 7 or 30 days, this month, last month, last 12 months, or two dates. Compared with the previous period or with the same dates one year earlier.
- **Chart** of visitors and page views, per hour, day, week or month depending on the period.
- **Rankings**, ten lines each: pages (viewed, entry, exit), sources (channel, referring site, campaign), countries, regions and languages, devices, browsers and systems, custom events.
- **Goals**, all of them, with their conversion rate.
- **Filter by click**: click a page, a source, a country or a device, and the figures, the chart and the other tables count only that one. Filters add up. Goals, bounce rate and duration are only counted for the whole site, and the page says so.

A visitor who comes on two days counts twice in "daily visitors, summed": Quiet Metrics does not recognize a person from one day to the next. A comparison window that was not measured reads "No comparison", never a drop.

## Rankings, SEO and Google

- **Rankings**: one full table, 500 rows at most, with search, sorting and share of the total: pages, entry and exit pages, channels, referring sites, campaigns, countries, regions, languages, devices, browsers, systems and events.
- **SEO health**: score and its history, open issues with advice, pages losing their audience, changes of the last 30 days. The plugin reads the latest analysis and never starts one.
- **Google positions**: queries and pages with clicks, impressions, click-through rate and average position, biggest gains and losses. Requires Search Console to be connected in Quiet Metrics. Google publishes two to three days late: the page gives the dates actually read.

When something is missing, the page says what and links to the remedy: plan without API access, token that does not cover the site or lacks SEO reading, site never analysed, Search Console not connected.

## Widgets on your own dashboard

Every block is a widget. Outside the pages of the plugin, they read the last 30 days, or the `period` filter of your dashboard if it has one:

```php
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;

$panel->widgets([
    AudienceOverview::class,
    AudienceChart::class,
    Breakdown::make(['group' => 'sources']),
    Goals::class,
]);
```

`group` is one of `pages`, `sources`, `places`, `devices`, `events`. For SEO and Google: `SeoOverview`, `SeoIssues`, `DecliningPages`, `SeoChanges`, `GoogleOverview`, `GoogleRanking` and `GoogleMovers`.

## Configuration

Environment variables are enough. To change where the values come from:

```bash
php artisan vendor:publish --tag=quiet-metrics-filament-config
```

`QUIET_METRICS_ENDPOINT` (default `https://quietmetrics.dev/api/v1/collect`) is the collection address shared with the measurement SDK; the read API is on the same host.

## Security

- The read token stays on the server. It is never written in a page, in the state the browser holds, nor in a cache key.
- It is only sent over https (localhost excepted) and never follows a redirect.
- Filters come from the browser: only known periods, dates and dimensions reach the API, and a filter value cannot carry a second filter.
- Paths, referrers and event names come from the browsers of your visitors, queries from Google, titles from your pages: they are always shown as text, never as HTML nor as a link.
- An error shows a neutral message, never the answer of the server.
- Found a flaw? Report it privately: see [SECURITY.md](SECURITY.md).

## Cache

Answers are kept ten minutes in the application cache, the "online now" figure fifty seconds, a failure one minute: a service that does not answer does not slow down every page load.

- The same figure is asked once at a time, even when several people open the page together.
- Each application sends no more than 90 calls per minute, three quarters of what the API grants a token. Beyond that, the page says so and the figures come back within a minute.
- If the service does not answer, the last known figures stay on screen for one hour at most (five minutes for "online now"). A refused token hides each figure the next time it is read, within ten minutes.

These rules need a cache shared between requests (`redis`, `file`, or `database` with its `cache_locks` table), not `array`.

## Coming from the widget of the Laravel bridge

`quiet-metrics/laravel-metrics` ships a small dashboard widget since 0.7.0. It keeps working and reads the same variables; this plugin does not depend on it. If you install both, remove `QuietMetricsWidget` from your panel: `AudienceOverview` replaces it.

## Tests

```bash
composer update && composer test
```

## License

MIT. A [QuietSystems](https://quietsystems.dev) product for [Quiet Metrics](https://quietmetrics.dev).
