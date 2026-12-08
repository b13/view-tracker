# Installation

## Requirements

- PHP 8.2+
- TYPO3 v13.4 or v14

Optional:

| Package | What It Adds |
|---|---|
| `b13/view-tracker-cdn-country` | Country per view from CDN headers (Cloudflare, Fastly, CloudFront); see [Countries](Countries.md) |
| `b13/view-tracker-geoip` | Country per view from a local MaxMind GeoIP database; see [Countries](Countries.md) |
| `b13/view-tracker-pro` | Dashboard widgets and further analysis of the counted views, see [b13.com](https://b13.com/products/view-tracker-pro-for-typo3) |

## Install the Extension

```bash
composer require b13/view-tracker
vendor/bin/typo3 extension:setup
```

`extension:setup` creates the table `tx_view_tracker_count`. Nothing is counted
yet: the pages need the pixel first.

## Add the Site Set

The site settings of View Tracker belong to the site set `b13/view-tracker`.
Add it to the site configuration to change them in the backend or in
`settings.yaml`:

```yaml
# config/sites/<id>/config.yaml
dependencies:
  - b13/view-tracker
```

Without the site set, the middleware and the ViewHelper use the defaults
described in [Configuration](Configuration.md#site-settings).

## Include the Pixel

There are three ways. Use one of them per page, not several.

| Way | Template Change | Language Versions | Origin and Campaign | Records on Detail Pages |
|---|---|---|---|---|
| Site setting `view_tracker.pageTypes` | none | own page ID | yes | yes |
| `<vt:pixel />` ViewHelper | one line | own page ID | yes | yes |
| Plain `<img>` tag | one line | as you pass it | no | no |

"Origin and campaign" means the host name of the referring page and the
campaign parameters, which only a script in the browser can read. View Tracker
stores them only with View Tracker Pro installed; see [Privacy](Privacy.md).

### Option 1: Site Setting, No Template Change

The site setting `view_tracker.pageTypes` adds the pixel before the closing
`</body>` tag of every page of the listed page types:

```yaml
# config/sites/<id>/settings.yaml
view_tracker:
  pageTypes: '0'
```

| Value | Pages That Get the Pixel |
|---|---|
| `''` (default) | none, the setting is off |
| `'0'` or `'0,7'` | pages of these page types (`type` parameter, 0 for normal pages) |
| `'*'` | every HTML page |

The pixel becomes part of the cached page, so pages stay cacheable and a page
served from the cache is counted too. Translated pages are counted with their
own page ID. Responses without a closing `</body>` tag, such as JSON, XML, or
fragments for AJAX requests, are left alone, and so are page types that set a
content type other than HTML in `config.additionalHeaders`.

A page whose template already renders `<vt:pixel />` keeps that pixel and is
not counted twice, unless the ViewHelper sits in an uncached part of the page
(`USER_INT`, `COA_INT`). In that case use either the ViewHelper or the
setting, not both.

Flush the TYPO3 caches after changing the value. Pages that are already cached
get the pixel only when they are rendered again.

### Option 2: ViewHelper

Add the ViewHelper to your page template, for example right before the closing
`</body>` tag:

```html
<html xmlns:vt="http://typo3.org/ns/B13/ViewTracker/ViewHelpers"
      data-namespace-typo3-fluid="true">

<vt:pixel />
</html>
```

It renders a small script that requests the pixel and adds the host name of
the referring page and the campaign parameters of the current page, with the
plain pixel in a `<noscript>` fallback. The pixel URL carries the ID of the
page in the current language, the page type if it is not 0, and, on a detail
page, the record the page shows. See [How It Works](HowItWorks.md#the-pixel).

Outside a frontend request, such as in a template rendered for a mail, the
ViewHelper renders nothing.

### Option 3: Plain `<img>` Tag

```html
<img src="/_b13vt?page={data.uid}" style="position: fixed; z-index: -1000;" loading="eager" alt="" role="presentation" />
```

`{data.uid}` is the page ID of the default language, so every language counts
on that page. To count a translation on its own page ID, pass the localized ID
(`_LOCALIZED_UID` of the page record) or use the ViewHelper.

The plain tag cannot know the referring page or the campaign, so View Tracker
Pro counts all its views as "unknown origin" and without campaign. It also
carries no page type and no record: every view counts as page type 0 and
without record, as both need a signature only the ViewHelper and the site
setting add.

On a site whose base has a path, such as `https://example.com/blog/`, put the
path in front: `/blog/_b13vt`. The same goes for a language on a host of its
own with a path, such as `https://example.de/de/`: `/de/_b13vt`. The ViewHelper
and the site setting do that by themselves.

## Smoke Test

Open a page of the site in a private browser window, or in a browser that is
not logged in to the TYPO3 backend. Views of logged-in editors are not counted.
Then look at the newest rows:

```sql
SELECT page, pagetype, language, record_table, record_uid, FROM_UNIXTIME(timestamp)
FROM tx_view_tracker_count ORDER BY timestamp DESC LIMIT 10;
```

To test without a browser, request the endpoint with a browser `User-Agent`.
`curl` with its own `User-Agent` is filtered as a bot:

```bash
curl -A "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36" "https://example.com/_b13vt?page=1"
```

If no row shows up, see [Troubleshooting](Troubleshooting.md).

## Updating

Run `vendor/bin/typo3 extension:setup` or "Analyze Database Structure" in the
Install Tool after each update. Several releases added or changed columns; the
[changelog](../CHANGELOG.md) names them.

## Upgrading From 1.0

The tracking endpoint moved from `/_pixel` to `/_b13vt`, and requests to
`/_pixel` are no longer counted. If your templates use `<vt:pixel />`, flush the
TYPO3 caches and the new URL is rendered. If you copied the raw
`<img src="/_pixel?…">` snippet into a template, change the path to `/_b13vt`,
or switch to the ViewHelper.
