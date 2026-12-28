# quiet-metrics/filament-metrics

![Quiet Metrics: Filament plugin](art/banner.png)

> 🇫🇷 [Version française](README.fr.md)

[Quiet Metrics](https://quietmetrics.dev) (QuietSystems) inside [Filament](https://filamentphp.com): an **Audience** page and widgets that show the figures of your site in your own admin. The plugin only reads statistics, server side, through the [read API](https://quietmetrics.dev/docs/api). It measures nothing by itself: for that, use the [script or the Laravel bridge](https://quietmetrics.dev/docs/laravel).

Compatible with Filament 4 and 5, Laravel 12 and 13, PHP >= 8.3.

![The Audience page in a Filament panel](art/audience-light.png)

<details>
<summary>Dark mode</summary>

![The Audience page in dark mode](art/audience-dark.png)

</details>

The page follows your panel: its colors, its light or dark mode, its language (English and French). There is no stylesheet to publish and no theme to compile.

## Requirements

The read API is reserved for the Pro and Agency plans and ongoing trials. On another plan, the page says that access was refused.

## Installation

```bash
composer require quiet-metrics/filament-metrics
```

1. In Quiet Metrics, **Dashboard → API tokens**, create a token **restricted to this site**. It only reads statistics and is separate from the collection keys: revoking it never stops measurement.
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

The page is at `/audience` in your panel. After a change to `.env` with a cached configuration, run `php artisan config:cache` again.

## One site, yours

The plugin shows **one site per application**: the one whose public key is in `QUIET_METRICS_PUBLIC_KEY`. It is the variable the Laravel bridge already uses, so by default you see the domain this application measures. The page always names the site that answered and the dates it covers. No visitor of your admin can choose another site, and a token restricted to this site could not read another one anyway.

## Who sees the figures

By default, every user who can open the panel. To restrict it:

```php
$panel->plugin(
    QuietMetricsPlugin::make()
        ->authorize(fn (): bool => auth()->user()->isAdmin())
        ->navigationGroup('Site')
        ->navigationSort(10),
);
```

The rule covers the page and the widgets, and is checked again on every request. A widget placed elsewhere, in another panel or a Blade view, follows it too. If no panel registers the plugin, a widget is visible to anyone who opens the page that holds it.

## The Audience page

- **Figures**: visitors online now, then daily visitors (summed), page views, sessions, bounce rate and average duration with their change.
- **Period**: today, yesterday, last 7 or 30 days, this month, last month, last 12 months, or two dates. Compared with the previous period or with the same dates one year earlier.
- **Chart** of visitors and page views, per hour, day, week or month depending on the period.
- **Rankings**, ten lines each: pages (viewed, entry, exit), sources (channel, referring site, campaign), countries, regions and languages, devices, browsers and systems, custom events.
- **Goals**, all of them, with their conversion rate.

A visitor who comes on two days counts twice in "daily visitors, summed": Quiet Metrics does not recognize a person from one day to the next. A comparison window that was not measured reads "No comparison", never a drop.

## Widgets on your own dashboard

Every block of the page is a widget. Outside the Audience page, they read the last 30 days, or the `period` filter of your dashboard if it has one:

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

`group` is one of `pages`, `sources`, `places`, `devices`, `events`.

## Configuration

Environment variables are enough. To change where the values come from:

```bash
php artisan vendor:publish --tag=quiet-metrics-filament-config
```

`QUIET_METRICS_ENDPOINT` (default `https://quietmetrics.dev/api/v1/collect`) is the collection address shared with the measurement SDK; the read API is on the same host.

## Security

- The read token stays on the server. It is never written in a page, in the state the browser holds, nor in a cache key.
- It is only sent over https (localhost excepted) and never follows a redirect.
- Filters come from the browser: only known periods, dates and dimensions reach the API.
- Paths, referrers and event names come from the browsers of your visitors: they are always shown as text, never as HTML nor as a link.
- An error shows a neutral message, never the answer of the server.
- Found a flaw? Report it privately: see [SECURITY.md](SECURITY.md).

## Cache

Answers are kept ten minutes in the application cache, the "online now" figure fifty seconds, a failure one minute: a service that does not answer does not slow down every page load.

- The same figure is asked once at a time, even when several people open the page together.
- Each application sends no more than 60 calls per minute, half of what the API grants a token.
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
