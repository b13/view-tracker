# Changelog

All notable changes to `b13/view-tracker` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.5.2] — 2026-12-10

### Changed

- **Package listings link the documentation.** `composer.json` names the
  documentation on b13.com as `support.docs`, so Packagist and the TYPO3
  Extension Repository link the manual instead of the README.

## [1.5.1] — 2026-12-10

### Added

- **Documentation folder.** `Documentation/` describes installation, how
  counting works, the Page module statistics, what the numbers mean, all
  site settings, records on detail pages, privacy, countries, and
  troubleshooting, in one chapter each, with screenshots of the backend
  in `Documentation/Images/`.

### Changed

- **Site settings in a category of their own.** The site settings editor
  lists the settings under **View Tracker** instead of **Other**, each with
  a short label and a description, in English and German.
- **Shorter README.** The README covers installation and a quick start and
  links to the chapters in `Documentation/`.
- **Links to b13.com follow one scheme.** The README and the package
  links point to the View Tracker page and to View Tracker Pro on b13.com,
  and `composer.json` suggests View Tracker Pro and the two country
  extensions.

### Fixed

- **The total line of the charts is translated.** Its legend entry follows
  the language of the backend user, like the rest of the statistics.

## [1.5.0] — 2026-12-02

### Added

- **Grouped counts for the Page module.** The new optional
  `PageStatisticsInterface` counts the views of several pages in one query
  each for the totals, the bars of a period, and the page types. The charts
  of the Page module use it instead of one query per page and bar. Without
  it, the page type chart asks for the first 50 page types of the
  installation only.
  `DatabaseStorage` implements it. `StatisticsService::getMostViewed()`
  passes a period on to the storage. A storage that extends `DatabaseStorage`
  and overrides `getViewsForPage()` keeps the previous way until it
  implements the new methods, too.

### Changed

- **Page type only with signature.** The pixel signs a page type other than
  0, like the record of a detail page. A request with an unsigned page type
  counts as page type 0, so nobody can fill the statistics with invented
  page types. Pages cached before the update count as page type 0 until the
  cache is renewed.
- **Page types per page.** The page type chart shows the page types the page
  itself was viewed with, at most the 20 most viewed, instead of every page
  type of the installation.
- **Columns `page`, `pagetype`, and `timestamp` are `NOT NULL`.** The index
  on `page` alone is no longer defined, as the other indexes start with the
  page. Requires a database schema update: `extension:setup` changes the
  columns, and Analyze Database Structure offers to drop the index `page`
  under "Remove". Keeping it does no harm.
- **Endpoint setting checked.** `view_tracker.endpoint` is HTML-escaped in
  the markup and takes the characters that browsers and TYPO3 both leave
  unencoded in a path, or percent-encoded ones; leading and trailing
  whitespace is ignored. A value with other characters, such as a space
  inside, a quote, `(`, or an umlaut, or with a `.` or `..` segment, never
  matched a request and now falls back to `/_b13vt`.
- **Page module with disabled languages.** The charts include languages that
  are disabled in the site configuration, so their views stay visible.

### Fixed

- **Workspace previews.** A page rendered in a workspace, such as from a
  preview link, renders no pixel, and the endpoint does not count requests
  with the preview cookie of EXT:workspaces. Drafts no longer add views to
  the live page or show up with views once published. The top records of
  the Page module name an unpublished workspace version by table and uid
  instead of its title.
- **Invalid pixel requests.** A page ID that does not fit the column, or
  parameters sent as arrays, no longer cause a server error; such a request
  gets the pixel and is not counted. A failing storage logs a warning and
  still answers with the pixel.
- **Sites with a path in the base.** On a site such as
  `https://example.com/blog/`, the pixel is requested below that path, so
  views are counted. A setting that already names the base path
  (`/blog/_b13vt`) keeps working. A language on a host or port of its own
  with a path, such as `https://example.de/de/`, is counted below that path,
  too. The endpoint
  also answers with a trailing slash, the setting may be given without
  leading slash, and an empty `view_tracker.endpoint` falls back to
  `/_b13vt`.
- **Failing listeners.** An exception in a listener of
  `EnrichTrackingDataEvent` is logged and the pixel is returned, as for a
  failing storage.
- **Hidden translations and workspaces in the Page module.** Hidden and
  scheduled translations keep their statistics, and a workspace version no
  longer takes the place of the live page. Only languages the editor may see
  are shown.
- **Views at midnight.** A view at the start of a day counted for that day
  and the day before.
- **Top records and access rights.** A record from a table or page the
  editor has no access to shows as table and uid instead of its title.
- **Record from a route argument without mapper.** Such an argument now needs
  a valid `cHash`, like a query argument; only arguments resolved by a
  mapper, or declared static in the route enhancer, count without one.
- **EXT:news without the site set.** The default for `view_tracker.records`
  applies on sites that do not import the site set, too, so such a site now
  counts news articles on detail pages. Set `view_tracker.records: []` to
  switch it off.
- **Backend cookie name.** Editors are not counted with a custom
  `$GLOBALS['TYPO3_CONF_VARS']['BE']['cookieName']` either.
- **More bots.** Headless browsers, `curl`, `wget`, common HTTP libraries
  such as `okhttp`, and link previews (any User-Agent with `preview`) are
  not counted.
- **German labels.** The page type chart of the Page module is translated.
- **ViewHelper without request.** `<vt:pixel />` renders nothing instead of
  failing in a template rendered without request, such as a mail.

### Documentation

- **Content Security Policy.** The README says which policy lets the pixel
  script run.
- **Custom storages.** The return values of `StorageInterface` are
  documented.

## [1.4.1] — 2026-11-30

### Fixed

- **Version number.** `composer.json` and `ext_emconf.php` name the
  version of the release again; in 1.4.0 they still said 1.3.2.

## [1.4.0] — 2026-11-30

### Added

- **Views per record on detail pages.** On a detail page, the pixel also
  names the record the page shows, such as a news article, and the new
  columns `record_table` and `record_uid` store it. The record comes from
  the route of the page when it is rendered: automatically for every
  route enhancer argument mapped by a `PersistedAliasMapper`, and through
  the new site setting `view_tracker.records`, preset for EXT:news. Without
  route enhancer, the record counts only if a valid `cHash` covers it. The
  pixel carries the record with a signature and never the path of the
  page. `ResolveTrackedRecordEvent` sets the record for other detail views.
  Requires a database schema update.
- **Most viewed records in the Page module.** On a detail page, a table
  below the charts lists the ten records the page showed most, with title,
  type, and views across all languages of the page. Deleted records keep
  their views and are marked. A custom storage provides the list through the
  new `RecordStatisticsInterface`; `StorageInterface` is unchanged.
- **Pixel without template change.** The site setting `view_tracker.pageTypes`
  adds the pixel to every page of the listed page types, or with `*` to every
  HTML page, so no template needs `<vt:pixel />`. Pages stay cacheable,
  translated pages count with their own ID, and a page that already renders
  the ViewHelper is not counted twice. Off by default.

## [1.3.2] — 2026-11-27

### Fixed

- **Links in the README.**

## [1.3.1] — 2026-11-27

Same code as 1.3.0.

## [1.3.0] — 2026-11-27

### Added

- **Campaign parameters of a visit.** The pixel script now passes along
  `utm_source`, `utm_medium`, and `utm_campaign` from the address of the
  tracked page, and nothing else of its query string. The new columns
  `utm_source`, `utm_medium`, and `utm_campaign` store them when View Tracker
  Pro is installed; without it they stay empty. Requires a database schema
  update.

## [1.2.0] — 2026-11-25

### Added

- **Origin of a visit.** The `<vt:pixel />` ViewHelper now renders a small
  script that requests the pixel and passes along the host name of the
  referring page, which only the browser knows. Path, query string, and
  fragment of the referring URL never leave the browser. The new column
  `referrer` stores the value when View Tracker Pro is installed. Without
  JavaScript, a `<noscript>` pixel counts the view as before. Requires a
  database schema update.
- **Composer metadata for TYPO3 v14.** `composer.json` now carries the
  extension version and package information that TYPO3 v14.2+ reads instead
  of `ext_emconf.php`.

### Changed

- **Page-module statistics visibility has its own class.** The check moved
  from the event listener into `PageModuleStatisticsVisibility`; behavior is
  unchanged. The listener identifier is now
  `b13-view-tracker/page-module-statistics`.
- **Declared dependencies match the code.** `composer.json` now requires
  `typo3/cms-backend`, `typo3/cms-extbase`, `typo3/cms-fluid`, and
  `typo3/cms-frontend` in addition to `typo3/cms-core`, and TYPO3 v13.4 as
  the lowest version, matching `ext_emconf.php`.

### Removed

- **`RedisStorage`.** The class was an unfinished example: it could not be
  configured and returned fixed numbers. To store views elsewhere, implement
  `StorageInterface` as described in the README.

### Fixed

- **Pixel requests that never reached the counting.** The tracking
  middleware was only ordered before the eID handler, so depending on the
  other installed middlewares it could run before the site resolver. Then
  the pixel answered with a 404 and no view was counted, most visibly on
  sites where every language has a path prefix (for example `/de/` and
  `/en/`). The middleware now runs after the site resolver.
- **Overlong `Accept-Language` headers.** Only well-formed language tags that
  fit the column are stored. A longer value made the insert fail on MySQL,
  MariaDB, and PostgreSQL in strict mode, so the view was lost.
- **Views from devices with long type names.** The `device_type` column
  holds 30 characters instead of 20. Device types like "portable media
  player" (for example an iPod touch) made the insert fail on strict
  databases. Requires a database schema update.
- **No deprecation notice on TYPO3 v14.** The ViewHelper uses the system
  resource API for the script URL where it is available.

### Security

- **No request headers in the log.** A counted view no longer writes the
  `Referer` and `User-Agent` headers to the TYPO3 log. It produces at most a
  `debug` entry with page ID and page type.

### Documentation

- **Privacy section** lists what each package stores, what it only reads, and
  suggests wording for a privacy policy.
- **Excluded doktypes** are documented correctly: a configured list replaces
  the defaults instead of extending them.

### Tests

- Unit and functional tests for counting, bot filtering, editor exclusion,
  language parsing, storage queries, the ViewHelper, and the visibility
  settings.

## [1.1.1] — 2026-07-09

### Added

- **Configurable endpoint.** The site setting `view_tracker.endpoint` in the
  `b13/view-tracker` site set overrides the path per site. Middleware and
  ViewHelper read the same value.

### Changed

- **Tracking endpoint renamed from `/_pixel` to `/_b13vt`.** The previous name
  was caught by EasyPrivacy and similar tracker blocklists, which silently
  dropped part of the view counts. If you use the `<vt:pixel />` ViewHelper,
  flush the TYPO3 caches and the new URL is emitted automatically. If a
  template hand-codes `<img src="/_pixel?…">`, update the path to `/_b13vt`
  or switch to the ViewHelper.

## [1.1.0] — 2026-05-26

### Added

- **Restrict the Page-module statistics.** The site settings
  `view_tracker.pageModuleStatistics.visibleForAdminsOnly` and
  `view_tracker.pageModuleStatistics.visibleForGroups` limit which backend
  users see the statistics. Admins always see them.

## [1.0.3] — 2026-05-07

### Fixed

- **Tracking pixel is hidden from assistive technology** with
  `role="presentation"`.

## [1.0.2] — 2026-04-14

### Changed

- New extension icon.

## [1.0.1] — 2026-02-26

### Added

- **`data-extension` attribute** on the statistics in the Page module, so
  that tab extensions can detect them.

## [1.0.0] — 2026-02-24

- Initial release.
