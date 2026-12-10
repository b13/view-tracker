# View Tracker for TYPO3

View Tracker counts page views in TYPO3 with a 1x1 pixel. The pixel is
requested by the browser that shows the page, so pages served from the
TYPO3 page cache are counted too.
Each view is one row in your own database.

Editors see the numbers in the Page module: total views per language, the
last 7 and 30 days, the last 12 months, and views by page type. On detail
pages, such as a news detail page, a table lists the records the page showed
most.

![The View Statistics in the Page module of the page "Blog": buttons for Total, Last 7 days, Last 30 days, Last 12 months, and By Page Type above a bar chart of the views per day of the last 30 days, stacked by language, with a line for the total.](Images/page-module-statistics.png)

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2 or newer.

Release notes live in the [changelog](../CHANGELOG.md).

## Contents

| Chapter | What It Covers |
|---|---|
| [Installation](Installation.md) | Composer, site set, the three ways to include the pixel, smoke test, upgrading from 1.0 |
| [How It Works](HowItWorks.md) | Pixel and middleware, cached pages, bot filter, editors and workspace previews, what is stored |
| [Page Module Statistics](PageModuleStatistics.md) | The charts, the top records on detail pages, who sees them |
| [What the Numbers Mean](WhatTheNumbersMean.md) | What a view is, what is not counted, languages, days and time zone, comparing with other tools |
| [Configuration](Configuration.md) | All site settings, excluded doktypes, endpoint, storage, Content Security Policy |
| [Records on Detail Pages](RecordsOnDetailPages.md) | Which record a detail page counts, EXT:news, route enhancers, PSR-14 events |
| [Privacy](Privacy.md) | What each package stores and what it only reads, wording for a privacy policy |
| [Countries](Countries.md) | Country per view with View Tracker CDN Country or View Tracker GeoIP |
| [Troubleshooting](Troubleshooting.md) | Nothing gets counted, statistics do not show |

## Where to Start

**Setting it up for the first time?** Read [Installation](Installation.md) and
pick one of the three ways to include the pixel. The site setting needs no
template change.

**Nothing gets counted?** Read [Troubleshooting](Troubleshooting.md). The most
common reason is testing in a browser that is logged in to the TYPO3 backend:
those views are not counted on purpose.

**Numbers lower or higher than expected?** Read
[What the Numbers Mean](WhatTheNumbersMean.md). It explains what counts as a
view and how View Tracker differs from server logs and analytics tools.

**Writing the privacy policy?** Read [Privacy](Privacy.md). It lists every
column per package and suggests wording.
