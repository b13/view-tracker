# Privacy

This chapter lists what View Tracker and its add-ons store, what they only
read, and what they do not do. What your privacy policy has to say about it
depends on your site; the suggested wording at the end is a starting point,
not legal advice.

## What Each Package Stores

Each counted view is one row in `tx_view_tracker_count`. Which columns are
filled depends on the installed packages:

| Package | Stored per View | Read From the Request, Then Discarded |
|---|---|---|
| `b13/view-tracker` | page ID, page type, primary browser language (such as `de-de`), timestamp, on detail pages the record shown (table and uid, such as a news article) | `User-Agent` (to skip obvious bots), host name of the referring page and campaign parameters (both ignored without the Pro package) |
| `b13/view-tracker-pro` | browser name, operating system name, device type (no versions), host name of the referring page without `www.` (such as `google.com`), or `(internal)` / `(unknown)`, campaign parameters `utm_source`, `utm_medium`, `utm_campaign` in a normalized form (such as `newsletter`) | `User-Agent` (parsed, then discarded) |
| `b13/view-tracker-geoip` | country code (such as `DE`) | client IP address (looked up in a local database, never stored or sent anywhere) |
| `b13/view-tracker-cdn-country` | country code (such as `DE`) | country header set by the CDN (no IP address involved) |

Without the Pro package and a country package, the columns `browser`, `os`,
`device_type`, `country`, `referrer`, `utm_source`, `utm_medium`, and
`utm_campaign` stay empty.

## What Leaves the Browser

**The record of a detail page.** The pixel names the record the page shows as
table name and uid. It comes from the page's route when the page is rendered,
not from the address in the browser, so the path and slug of the page are not
sent.

**The referring page.** Only the browser knows it. The pixel script reduces it
to the host name before sending it, so the path, query string, and fragment of
the referring URL never reach the server.

**Campaign parameters.** These are the `utm_source`, `utm_medium`, and
`utm_campaign` values in the address of the tracked page, set by whoever wrote
the link, such as a newsletter or an ad. The pixel script passes on only these
three, never the rest of the query string. They describe the link, not the
visitor, as long as links do not carry personal identifiers such as a
recipient ID in `utm_campaign`.

## What View Tracker Does Not Do

- set cookies, or write to local storage or any other storage in the browser
- store IP addresses, the full `User-Agent` string, or the full referrer URL
- write request headers or IP addresses to the TYPO3 log; a counted view
  produces at most a `debug` entry with page ID and page type
- link two page views to each other or to a visitor

To keep editors and preview links out of the numbers, the endpoint checks
whether the request carries a TYPO3 backend session cookie or the workspace
preview cookie. It only checks that such a cookie is present; it does not use
its value. See
[Editors and Workspace Previews](HowItWorks.md#editors-and-workspace-previews).

Your web server and CDN may still write their own access logs with IP
addresses and headers, also for the pixel requests. These are outside the scope
of this extension.

## Deleting Views

View Tracker never deletes rows. To keep views for a limited time only, delete
old rows yourself, for example with a scheduled SQL statement (MySQL or
MariaDB):

```sql
DELETE FROM tx_view_tracker_count WHERE timestamp < UNIX_TIMESTAMP(NOW() - INTERVAL 25 MONTH);
```

Deleted rows are gone from every chart, including the totals. View Tracker Pro
moves older views into totals per hour, day, and month; see its documentation.

## Suggested Wording for a Privacy Policy

Adapt it to the installed packages:

> We count page views on this website with the TYPO3 extension View Tracker.
> For each page view, we store the page, on detail pages the article or item
> shown, the time, the browser language and, where applicable, the browser,
> the operating system, the device type, the country, the domain of the
> website that linked to the page, and the campaign named in the link (for
> example a newsletter). We do not set cookies, do not store IP addresses, and
> cannot link page views to a person or to each other. The data is processed
> on our own server and is not passed on to third parties.
