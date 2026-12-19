# View Tracker for TYPO3

> **Full documentation with screenshots and changelog:**
> [b13.com/typo3-extensions/view-tracker/documentation](https://b13.com/typo3-extensions/view-tracker/documentation?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)

View Tracker counts page views in TYPO3 with a 1x1 pixel. The pixel is
requested by the browser that shows the page, so pages served from the TYPO3
page cache are counted too. Each view is one row in your own database: page,
page type, time, browser language, and on detail pages the record shown, such
as a news article. No cookies are set, and no IP addresses are stored.

Editors see the numbers in the Page module: total views per language, the last
7 and 30 days, the last 12 months, views by page type, and on detail pages the
most viewed records.

![The View Statistics in the Page module of the page "Blog": buttons for Total, Last 7 days, Last 30 days, Last 12 months, and By Page Type above a bar chart of the views per day of the last 30 days, stacked by language, with a line for the total.](Documentation/Images/page-module-statistics.png)

For dashboard widgets, analysis, and reports on the counted views, see
[View Tracker Pro](https://b13.com/products/view-tracker-pro-for-typo3?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker).

## Compatibility

TYPO3 v13.4 and v14, PHP 8.2 or newer.

Release notes live in [CHANGELOG.md](CHANGELOG.md).

## Installation

```bash
composer require b13/view-tracker
vendor/bin/typo3 extension:setup
```

## Quick Start

Add the site set to the site configuration:

```yaml
# config/sites/<id>/config.yaml
dependencies:
  - b13/view-tracker
```

Then let View Tracker add the pixel to every normal page, without a template
change:

```yaml
# config/sites/<id>/settings.yaml
view_tracker:
  pageTypes: '0'
```

Flush the TYPO3 caches, open a page in a browser that is not logged in to the
TYPO3 backend, and look for a new row in `tx_view_tracker_count`. Views of
logged-in editors are not counted.

Instead of the site setting, you can render `<vt:pixel />` in your page
template. Both ways are described in
[Installation](Documentation/Installation.md#include-the-pixel).

## Documentation

Read it [on b13.com](https://b13.com/typo3-extensions/view-tracker/documentation?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker) with screenshots and changelog,
or start at [Documentation/Index.md](Documentation/Index.md) in this repository.

| Chapter | What It Covers |
|---|---|
| [Installation](Documentation/Installation.md) | Composer, site set, the three ways to include the pixel, smoke test, upgrading from 1.0 |
| [How It Works](Documentation/HowItWorks.md) | Pixel and middleware, cached pages, bot filter, editors and workspace previews, what is stored |
| [Page Module Statistics](Documentation/PageModuleStatistics.md) | The charts, the top records on detail pages, who sees them |
| [Configuration](Documentation/Configuration.md) | All site settings, excluded doktypes, endpoint, storage, Content Security Policy |
| [Records on Detail Pages](Documentation/RecordsOnDetailPages.md) | Which record a detail page counts, EXT:news, route enhancers, PSR-14 events |
| [Privacy](Documentation/Privacy.md) | What each package stores and what it only reads, wording for a privacy policy |
| [Countries](Documentation/Countries.md) | Country per view with View Tracker CDN Country or View Tracker GeoIP |
| [Troubleshooting](Documentation/Troubleshooting.md) | Nothing gets counted, statistics do not show |

## Running the Tests

```bash
composer install
composer test:unit
composer test:functional
```

The functional tests use SQLite by default and need no database server.

## License

GPL-2.0-or-later—see the [LICENSE](LICENSE) file for details.

## Related Extensions

- **[View Tracker Pro](https://b13.com/products/view-tracker-pro-for-typo3?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)**—dashboard widgets, data aggregation, and server-side analytics (browser, operating system, device type, and origin of the visit)
- **[View Tracker CDN Country](https://github.com/b13/view-tracker-cdn-country)**—country detection via CDN headers (Cloudflare, Fastly, CloudFront)
- **[View Tracker GeoIP](https://github.com/b13/view-tracker-geoip)**—country detection via a local MaxMind GeoIP database
- **[Redirect Tracker](https://b13.com/typo3-extensions/redirect-tracker?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)**—counts hits on redirects and QR codes, enriched like page views
- **[AI Bot Tracker](https://b13.com/typo3-extensions/ai-bot-tracker?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)**—counts the visits of AI crawlers and assistants, which View Tracker filters out as bots
- **[Lost & Found](https://b13.com/typo3-extensions/lost-found?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)**—records the requests that end in a 404

## Credits

View Tracker was created by Johannes Schlier and David Steeb and is maintained
by [b13 GmbH](https://b13.com/?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker), Stuttgart, Germany.

[Read the View Tracker documentation on b13.com](https://b13.com/typo3-extensions/view-tracker/documentation?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker) or
[find more TYPO3 extensions we have developed](https://b13.com/typo3-extensions?utm_source=readme&utm_medium=referral&utm_campaign=view-tracker)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
