# Changelog

All notable changes to `quiet-metrics/filament-metrics` are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versioning: [SemVer](https://semver.org).

## [0.2.0] - 2026-12-30

### Added
- **Rankings page**: one full table (500 rows at most) with search, sorting and share of the total, for pages, sources, campaigns, places, devices and events.
- **SEO health page**: score and its history, open issues with advice, declining pages, changes of the last 30 days.
- **Google positions page**: queries and pages with clicks, impressions, click-through rate and average position, biggest gains and losses, from Search Console.
- **Filter by click** on the Audience page: a page, a source, a country, a device… filters every compatible figure. Filters add up.
- `authorizeSeo()` decides who sees the SEO and Google pages, on top of `authorize()`.
- **One message for each case**, with the link to the remedy: plan without API access, token that does not cover the site or lacks SEO reading, account closed, terms to accept, site never analysed, Search Console not connected.
- Seven more widgets usable on their own: `SeoOverview`, `SeoIssues`, `DecliningPages`, `SeoChanges`, `GoogleOverview`, `GoogleRanking` and `GoogleMovers`.

The SEO and Google pages need a token created with the **Allow SEO reading** box: an existing token does not have it.

### Changed
- The cap on API calls goes from 60 to 90 per minute, and the page says when it is reached.

### Fixed
- A cache busy for an instant (SQLite with several widgets loading together) no longer breaks the panel.

## [0.1.1] - 2026-12-28

### Added
- **A cap on API calls**: 60 per minute at most for each application, so that changing dates endlessly cannot use up the token's allowance.
- **Last known figures kept during an outage**, one hour at most, five minutes for the visitors online. A refused token still hides each figure the next time it is read.
- **A security policy** ([SECURITY.md](SECURITY.md)): how to report a flaw privately. From this version on, published releases are locked and their tag cannot be moved.

### Fixed
- Several people opening the page at the same moment no longer send the same calls twice, and a rate-limited or failed call no longer replaces figures just received.

## [0.1.0] - 2026-12-28

First public release, for Filament 4 and 5, Laravel 12 and 13 (PHP 8.3 minimum).

### Added
- **Audience page** for a Filament panel, added by `QuietMetricsPlugin::make()`: visitors online now, daily visitors (summed), page views, sessions, bounce rate and average duration, with their change on the previous period or on the same dates one year earlier.
- **Period and comparison** chosen on the page: today, yesterday, last 7 or 30 days, this month, last month, last 12 months, or two dates.
- **Chart and rankings**: visitors and page views over time; pages (viewed, entry, exit), sources (channel, referring site, campaign), countries, regions and languages, devices, browsers and systems, goals with their conversion rate, and custom events.
- **Widgets usable on their own** in any dashboard: `AudienceOverview`, `AudienceChart`, `Breakdown` and `Goals`.
- `authorize()` decides who sees the figures: one rule for the page and the widgets, checked again on every request.
- One site per application, the one of `QUIET_METRICS_PUBLIC_KEY`: the same variable as the measurement SDK.
- The read token stays on the server: sent over https only (localhost excepted), never through a redirect, never written in a page nor in a cache key. Answers are cached ten minutes, failures one minute.
- English and French translations.
