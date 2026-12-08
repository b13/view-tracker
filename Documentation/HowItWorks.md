# How It Works

## The Pixel

Every page that should be counted contains a pixel: a small script plus a
`<noscript>` image, rendered by the `<vt:pixel />` ViewHelper or added by the
site setting `view_tracker.pageTypes`. The script requests a 1x1 PNG from the
tracking endpoint, `/_b13vt` by default:

```text
/_b13vt?page=42&type=1&ts=…&rt=tx_news_domain_model_news&ru=7&rs=…&ref=www.example.org&utm_source=newsletter
```

| Parameter | Content |
|---|---|
| `page` | ID of the page in the language shown, the ID of the translated page for a translation |
| `type`, `ts` | page type, only if it is not 0, and its signature |
| `rt`, `ru`, `rs` | on a detail page: table and uid of the record shown, and their signature; see [Records on Detail Pages](RecordsOnDetailPages.md) |
| `ref` | host name of the referring page, added by the script |
| `utm_source`, `utm_medium`, `utm_campaign` | campaign parameters from the address of the page, added by the script, each cut to 100 characters |

Without JavaScript, the browser loads the `<noscript>` image instead, which
carries everything but `ref` and the campaign parameters.

## Counting Cached Pages

The pixel URL is part of the page markup, so it is stored in the TYPO3 page
cache like the rest of the page. A page that TYPO3 delivers from the cache, or
that a proxy delivers from its own cache, still makes the browser request the
pixel. The pixel request itself is never cached: the response carries
`Cache-Control: no-cache, no-store, must-revalidate`.

A view is counted when a browser requests the pixel, not when TYPO3 renders
the page. A visitor whose browser blocks the request, for example with a
content blocker, is not counted.

## The Middleware

The frontend middleware `b13/view-tracker` runs after TYPO3 has resolved the
site and before the base redirect resolver. It handles a request only if the
path is the endpoint of that site or one of its languages and the request has
a `page` parameter. Every other request passes through.

For a pixel request, the middleware:

1. returns the pixel without counting if the request carries the cookie of a
   TYPO3 backend session or the workspace preview cookie;
2. checks the parameters: the page ID must be a positive integer that fits the
   database column, a page type or record counts only with a valid signature;
3. reads the primary language of the `Accept-Language` header, such as
   `de-de`;
4. returns the pixel without counting if the `User-Agent` looks like a bot;
5. dispatches `EnrichTrackingDataEvent`, which add-ons such as the country
   extensions listen to;
6. writes one row to `tx_view_tracker_count`.

The answer is always the same 1x1 PNG, also when the view is not counted or
the database write fails.

## Bot Filter

A request is not counted if the `User-Agent` header is empty or contains one of
these strings, case-insensitively:

```text
bot  crawl  spider  slurp  mediapartners  fetcher  lighthouse  headless
curl/  wget/  python-requests  go-http-client  okhttp  preview
```

Many crawlers do not run JavaScript or load images, so they never
request the pixel. The filter catches those that do, and direct requests to
the endpoint by scripts and tools. View Tracker Pro parses the `User-Agent`
further.

## Editors and Workspace Previews

**Backend users.** A pixel request that carries the TYPO3 backend session
cookie is not counted, so editors checking their own pages do not inflate the
numbers. The cookie name follows `$GLOBALS['TYPO3_CONF_VARS']['BE']['cookieName']`.
This also means: if you test in a browser that is logged in to the backend,
you see no views. Use a private window.

**Workspace previews.** A page rendered in a workspace, for example through a
preview link, contains no pixel. On top of that, the endpoint does not count
requests that carry the preview cookie of EXT:workspaces. That cookie stays
until the browser is closed, even after the preview link has expired, so a
browser that opened a preview link is not counted for the rest of that
session. Drafts never add views to the live page.

## What Is Stored

One row per counted view in `tx_view_tracker_count`:

| Column | Filled By | Content |
|---|---|---|
| `page` | View Tracker | page ID, the ID of the translated page for a translation |
| `pagetype` | View Tracker | page type, 0 for normal pages |
| `timestamp` | View Tracker | time of the view, Unix timestamp |
| `language` | View Tracker | primary browser language, such as `de-de`, empty if the header is missing or malformed |
| `record_table`, `record_uid` | View Tracker | on detail pages: the record shown, such as a news article, uid in the default language |
| `browser`, `os`, `device_type` | View Tracker Pro | browser name, operating system name, device type, without versions |
| `referrer` | View Tracker Pro | host name of the referring page without `www.`, or `(internal)` / `(unknown)` |
| `utm_source`, `utm_medium`, `utm_campaign` | View Tracker Pro | campaign parameters, normalized |
| `country` | [View Tracker CDN Country or View Tracker GeoIP](Countries.md) | country code, such as `DE` |

Without the add-ons, the columns they fill stay empty. Views are kept until you
delete them; View Tracker itself never removes rows. What is not stored is
listed in [Privacy](Privacy.md).

## Logging

A counted view writes at most a `debug` entry with page ID and page type to the
TYPO3 log. If the database write or an event listener fails, the endpoint logs
a warning with the class and code of the error, never its message, which could
quote what the visitor sent. Request headers and IP addresses are never logged.
