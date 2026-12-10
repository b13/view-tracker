# What the Numbers Mean

A number in the View Statistics counts pixel requests: each time a browser
displayed the page and loaded the pixel, one view was stored. This chapter
explains what that includes, what it leaves out, and why the numbers differ
from those of other tools.

## A View Is a Page Display

View Tracker counts views, not visitors. It sets no cookie and stores nothing
that identifies a browser, so it cannot tell whether two views came from the
same person.

- **Every display counts.** A reload, a second visit on the same day, and a
  page opened in two tabs are two or three views.
- **There are no sessions.** View Tracker does not know how long someone stayed
  or which page they opened next.
- **Detail pages name the record.** A view of a news detail page counts for
  the page and also names the article it showed. The chart of the page shows
  all its views; the table of top records splits them by article. See
  [Records on Detail Pages](RecordsOnDetailPages.md).

## What Is Not Counted

Some displays never reach the database. The numbers are therefore a lower
bound of how often a page was seen.

| Not Counted | Why |
|---|---|
| Editors logged in to the backend | the pixel request carries the backend session cookie |
| Workspace previews | the preview contains no pixel, and the preview cookie stops counting until the browser is closed |
| Bots that identify themselves | the `User-Agent` matches the bot filter; see [Bot Filter](HowItWorks.md#bot-filter) |
| Browsers with a content blocker that catches the endpoint | the pixel request never leaves the browser |
| Pages whose Content Security Policy blocks the pixel script | the script does not run, and the `<noscript>` image is not used either |

The first two are on purpose, so editors do not inflate their own numbers. The
others are described in [Troubleshooting](Troubleshooting.md).

## Languages in the Charts

The charts stack the views by **page language**: the language of the site in
which the page was shown, such as the English page and its German translation.
The names in the legend are the titles of the site languages.

This is not the language of the browser. View Tracker stores the primary
browser language of each view as well (column `language`), but the Page module
does not show it. A visitor with an English browser who reads the German page
counts for German.

## Days, Months, and Time Zone

**Last 7 days** and **Last 30 days** end with today; **Last 12 months** ends
with the current month. The last bar is therefore still growing and is usually
lower than the others. It is not a drop.

Days and months start at midnight in the time zone of the TYPO3 installation
(`$GLOBALS['TYPO3_CONF_VARS']['SYS']['phpTimeZone']`, or the PHP default). A
view at 00:30 Berlin time on an installation that runs in UTC belongs to the
previous day.

**Total** covers every view since tracking began. View Tracker never deletes
rows on its own, so the total grows until you remove old views from
`tx_view_tracker_count` yourself.

## Page Types

**By Page Type** splits the views by the page type (`type` parameter) the page
was rendered with. Normal pages have type 0. Other types appear only if a
template renders `<vt:pixel />` for them, or if the site setting
`view_tracker.pageTypes` lists them, for example a print view with its own
type. The chart shows at most the 20 most viewed types of the page.

## Comparing with Other Tools

**Server logs** list every request that reached the web server, including
bots, assets, and pages that never finished loading. They usually show more
page requests than View Tracker. A page answered by a CDN or proxy cache never
reaches the server log, but still counts in View Tracker, because the browser
requests the pixel.

**Analytics tools behind a consent banner** count only visitors who agreed.
View Tracker sets no cookie and stores no IP address (see [Privacy](Privacy.md)),
so it is usually not tied to that banner, and its numbers are then higher than
those of such a tool.

**Analytics tools without consent** that also count page displays come closest.
The remaining difference is mostly in bot filtering and in what each tool
treats as one view.
