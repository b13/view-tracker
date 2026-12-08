# Troubleshooting

## Nothing Gets Counted

Work through these in order. Each one stops a view from being counted, and the
visitor still gets the pixel, so the page itself looks fine.

### You Are Logged In to the Backend

A pixel request with the TYPO3 backend session cookie is not counted, so
editors do not count their own views. If you test in the browser you use for
the backend, you see no views. Test in a private window or another browser.

### You Opened a Workspace Preview

Pages rendered in a workspace contain no pixel, and the endpoint does not count
requests with the preview cookie of EXT:workspaces. That cookie stays until the
browser is closed, even after the preview link has expired. Close the browser,
or test in a private window.

### The Page Has No Pixel

Look at the page source for `_b13vt`, or your own endpoint path.

- **Site setting:** `view_tracker.pageTypes` is empty by default. Set it, then
  flush the TYPO3 caches. Pages cached before the change get the pixel only
  when they are rendered again.
- **ViewHelper:** check that the template with `<vt:pixel />` is the one the
  page uses, and that the namespace is declared.
- **Responses that are not HTML pages** never get the pixel from the site
  setting: no closing `</body>` tag, or a content type other than HTML in
  `config.additionalHeaders`.

### The Caches Were Not Flushed

The pixel is part of the cached page. After installing View Tracker, changing
`view_tracker.endpoint` or `view_tracker.pageTypes`, or upgrading from 1.0
(`/_pixel` to `/_b13vt`), cached pages still carry the old markup. Flush the
TYPO3 caches, and the caches of a proxy or CDN that stores whole pages.

### A Content Security Policy Blocks the Script

The pixel script is loaded from `EXT:view_tracker/Resources/Public/` without a
nonce. A policy that allows only scripts with a nonce or hash blocks it, and
because JavaScript itself is on, the `<noscript>` image is not used either. The
browser console shows the blocked script. Allow `'self'` for scripts; see
[Content Security Policy](Configuration.md#content-security-policy).

### A Content Blocker Blocks the Request

Browser extensions and DNS filters that block trackers can block the pixel
request too. The browser's network panel then shows the request as blocked or
failed. The default path `/_b13vt` is meant not to match common blocklists; if
a blocklist starts to catch it, choose another path with
`view_tracker.endpoint`. Views of visitors with such a blocker are not counted
either way.

### The Endpoint Points at a Start Page

An endpoint that equals the start page of the site or of a language, such as
`/de` on a site with a German language at `/de/`, is never treated as the
endpoint: the request goes to the page. Choose a path of its own. An endpoint
with characters outside the allowed set falls back to `/_b13vt`; see
[Tracking Endpoint](Configuration.md#tracking-endpoint).

### The Path Misses the Site Base

The plain `<img>` tag needs the base path of the site, such as `/blog/_b13vt`
on `https://example.com/blog/`. Without it, the request does not reach the
site, and nothing is counted. The ViewHelper and the site setting add the path
themselves.

### The Database Schema Is Not Up to Date

After an update, new columns may be missing. The insert then fails, the
endpoint still answers with the pixel, and the TYPO3 log gets a warning with
the class and code of the error, for example for a missing column:

```text
Page view could not be stored: Doctrine\DBAL\Exception\InvalidFieldNameException (1054)
```

The code depends on the database.

Run the schema update:

```bash
vendor/bin/typo3 extension:setup
```

### The Request Looks Like a Bot

A request without `User-Agent`, or with one that contains `bot`, `curl/`,
`headless`, `lighthouse`, `preview`, or one of the other strings listed in
[Bot Filter](HowItWorks.md#bot-filter), is not counted. This affects tests
with `curl`, headless browsers, and monitoring tools. Send a browser
`User-Agent` to test; see [Smoke Test](Installation.md#smoke-test).

### The Request Is Malformed

Only a positive integer that fits the database column counts as page ID. A
request with another `page` value, or with parameters sent as arrays, gets the
pixel and is not counted. The pixel rendered by View Tracker never sends such
values; this concerns hand-written tags and scripts.

## Views Are Counted With the Wrong Page Type or Without Record

The page type and the record need a signature based on the TYPO3
`encryptionKey`. Pages cached before the key changed count as page type 0 and
without record until they are rendered again. The plain `<img>` tag never
carries either. See [The Signature](RecordsOnDetailPages.md#the-signature).

## The Page Module Shows No Statistics

- **The page type is excluded.** Folders, shortcuts, external links, mount
  points, menu separators, and backend user sections show no statistics; see
  [Excluded Page Doktypes](Configuration.md#excluded-page-doktypes).
- **The visibility settings hide them.** `visibleForAdminsOnly` or
  `visibleForGroups` may exclude your backend user. Admins always see them; see
  [Who Sees the Statistics](PageModuleStatistics.md#who-sees-the-statistics).
- **The page belongs to no site.** Non-admins then see no statistics.
- **The editor has no access to any language of the page**, or the page exists
  only in a workspace.

A page without views still shows the charts, with zeros. The table of top
records shows only on pages that counted at least one record, and only if the
storage implements `RecordStatisticsInterface`.
