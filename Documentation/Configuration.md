# Configuration

## Site Settings

All settings of View Tracker are site settings. Set them in the site settings
editor of the backend (the settings button of the site in the Sites module) or
in `config/sites/<id>/settings.yaml`. The editor shows them only if the site
imports the site set `b13/view-tracker`; see
[Installation](Installation.md#add-the-site-set). Without the site set, the
defaults apply. The editor lists them in the category **View Tracker**, with
a short label and a description each, in English or German depending on the
language of the backend user.

![The site settings editor with the category "View Tracker": tracking endpoint, the page types that get the pixel, record detection, the record arguments with the EXT:news default, and the two settings for who sees the statistics in the Page module, each with a short description.](Images/site-settings.png)

| Setting | Type | Default | Purpose |
|---|---|---|---|
| `view_tracker.endpoint` | string | `'/_b13vt'` | URL path of the tracking pixel; see [Tracking Endpoint](#tracking-endpoint) |
| `view_tracker.pageTypes` | string | `''` | Comma-separated page types that get the pixel without template change, such as `'0'` or `'0,7'`, or `'*'` for every HTML page. Empty: off. See [Installation](Installation.md#option-1-site-setting-no-template-change) |
| `view_tracker.recordDetection` | bool | `true` | Count the record a detail page shows for every route argument mapped by a `PersistedAliasMapper` with a `tableName`; see [Records on Detail Pages](RecordsOnDetailPages.md) |
| `view_tracker.records` | stringlist | `['tx_news_domain_model_news:tx_news_pi1/news']` | Further arguments that name a record, as `table:argument/path`. They win over the automatic detection |
| `view_tracker.pageModuleStatistics.visibleForAdminsOnly` | bool | `false` | Only admins see the statistics in the Page module |
| `view_tracker.pageModuleStatistics.visibleForGroups` | string | `''` | Comma-separated backend user group IDs allowed to see the statistics. Empty: no restriction. Ignored when `visibleForAdminsOnly` is `true` |

All settings together, with their defaults:

```yaml
# config/sites/<id>/settings.yaml
view_tracker:
  endpoint: '/_b13vt'
  pageTypes: ''
  recordDetection: true
  records:
    - 'tx_news_domain_model_news:tx_news_pi1/news'
  pageModuleStatistics:
    visibleForAdminsOnly: false
    visibleForGroups: ''
```

Flush the TYPO3 caches after changing `endpoint`, `pageTypes`,
`recordDetection`, or `records`: the pixel is part of the cached page.

## Excluded Page Doktypes

The Page module shows no statistics for page types without content of their
own. This is a global setting, not a site setting. The default list:

| Doktype | Page Type |
|---|---|
| 3 | External URL |
| 4 | Shortcut |
| 6 | Backend User Section |
| 7 | Mount Point |
| 199 | Menu Separator |
| 254 | Folder |

A configured list replaces the defaults, so repeat them if you only want to add
a doktype:

```php
// ext_localconf.php of your site package
use TYPO3\CMS\Core\Domain\Repository\PageRepository;

$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['view_tracker']['excludedDoktypes'] = [
    PageRepository::DOKTYPE_LINK,
    PageRepository::DOKTYPE_SHORTCUT,
    PageRepository::DOKTYPE_BE_USER_SECTION,
    PageRepository::DOKTYPE_MOUNTPOINT,
    PageRepository::DOKTYPE_SPACER,
    PageRepository::DOKTYPE_SYSFOLDER,
    116,
];
```

The list only hides the statistics. Views of such pages are still counted if a
pixel requests them.

## Tracking Endpoint

The middleware answers on `/_b13vt` by default. If a content blocker starts to
block that path, choose another one per site. Middleware, ViewHelper, and the
site setting `pageTypes` read the same value:

```yaml
# config/sites/<id>/settings.yaml
view_tracker:
  endpoint: '/_yourpath'
```

**Sites with a path.** On a site whose base has a path, such as
`https://example.com/blog/`, the endpoint lives below that path
(`/blog/_b13vt`), so the request reaches the right site. A language on a host
or port of its own with a path, such as `https://example.de/de/`, uses that
path (`/de/_b13vt`). A setting that already starts with the base path is used
as it is. The endpoint also answers with a trailing slash.

**Allowed characters.** The path takes letters, digits, `-`, `_`, `.`, `~`,
`$`, `&`, `+`, `,`, `;`, `=`, `:`, `@`, and percent-encoded characters. Leading
and trailing whitespace and slashes are ignored. An empty value, a value with a
space inside, a quote, `(`, `)`, `!`, `*`, an umlaut, or a `.` or `..` segment
falls back to `/_b13vt`.

**Not the start page.** The endpoint must not be the start page of the site or
of a language, such as `/de` on a site with a German language at `/de/`. Such a
request goes to the page, and nothing is counted.

Flush the TYPO3 caches after changing the value, so cached pages request the
new path.

## Content Security Policy

The pixel is a small script from `EXT:view_tracker/Resources/Public/`, loaded
without a nonce because it is part of the cached page. A policy that allows
scripts from the own origin (`script-src 'self'`), as the default frontend
policy of TYPO3 does, lets it run. A policy that allows only scripts with a
nonce or hash blocks it, and no view is counted; allow `'self'` for scripts in
that case. The `<noscript>` image is used only when JavaScript is off, not when
a policy blocks the script.

The pixel itself is an image request to the own origin, from the script and
from the `<noscript>` tag alike, so `img-src 'self'` covers it.

## Storage

Views are written to the table `tx_view_tracker_count` through the service
`b13viewTracker.storage`, by default `B13\ViewTracker\Storage\DatabaseStorage`.
To store them elsewhere, implement `B13\ViewTracker\Storage\StorageInterface`
and point the service to your class in your own `Services.yaml`:

```yaml
# Configuration/Services.yaml of your extension
services:
  b13viewTracker.storage:
    class: Vendor\Site\Storage\MyStorage
```

Two optional interfaces feed the Page module:

| Interface | Without It |
|---|---|
| `B13\ViewTracker\Storage\RecordStatisticsInterface` | the table of top records on detail pages does not show |
| `B13\ViewTracker\Storage\PageStatisticsInterface` | the charts are built from `getViewsForPage()`, one query per page and bar, and the page type chart only covers the first 50 page types of the installation |

`DatabaseStorage` implements both. A storage that extends `DatabaseStorage` and
overrides `getViewsForPage()` has to override the methods of
`PageStatisticsInterface` too; otherwise the charts fall back to
`getViewsForPage()`.
