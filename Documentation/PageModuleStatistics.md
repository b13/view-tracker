# Page Module Statistics

## The Charts

Open a page in the Page module, and the header shows **View Statistics**. The
buttons above the chart switch between five views:

| Button | Chart |
|---|---|
| **Total** | views since tracking began, as one bar split into the share of each language |
| **Last 7 days** | views per day, stacked per language, with a line for the total |
| **Last 30 days** | views per day, stacked per language, with a line for the total |
| **Last 12 months** | views per month, stacked per language, with a line for the total |
| **By Page Type** | views per page type since tracking began, stacked per language, at most the 20 most viewed page types of the page |

The legend names each language with its sum for the period. The chart you
picked last is opened again on the next page.

![The View Statistics in the Page module of the page "Blog": buttons for Total, Last 7 days, Last 30 days, Last 12 months, and By Page Type above a bar chart of the views per day of the last 30 days, stacked by language, with a line for the total.](Images/page-module-statistics.png)

![The chart "Last 7 days" for the page "Blog": one bar per day from Wednesday to today, Tuesday, stacked by language, with a line for the total.](Images/page-module-statistics-last-7-days.png)

![The chart "Last 12 months" for the page "Home": one bar per month, stacked by language, with a line for the total.](Images/page-module-statistics-last-12-months.png)

![The chart "Total" for the page "Home": one bar split into the shares of the English and the German page, with the views of each language in the legend.](Images/page-module-statistics-total.png)

![The chart "By Page Type" for the page "Home": the views since tracking began for page type 0 and page type 1, stacked by language.](Images/page-module-statistics-by-page-type.png)

## Which Views a Page Shows

The statistics always cover the page in all languages of the site, whichever
language is selected in the Page module:

- **Translations** are counted on their own page ID and shown as their own
  language. Hidden and scheduled translations and languages that are disabled
  in the site configuration keep their statistics.
- **Languages the editor has no access to** in the backend user or group
  settings are left out.
- **Workspace versions** have no views of their own. The statistics show the
  live page; a page that exists only in a workspace shows none.
- **Page types other than content pages** show no statistics: by default
  external links, shortcuts, backend user sections, mount points, menu
  separators, and folders. See
  [Excluded Page Doktypes](Configuration.md#excluded-page-doktypes).

## Top Records on Detail Pages

On a detail page, a table below the chart lists the ten records the page
showed most since tracking began, such as news articles, with their title,
type, and views across all languages of the page. Which record a view belongs
to is described in [Records on Detail Pages](RecordsOnDetailPages.md).

![The View Statistics of a news detail page: the chart of the last 30 days, and below it the table "Top records on this page, all time" with ten news articles, their type "News", and their views; one entry is marked as deleted and named by table and uid.](Images/page-module-top-records.png)

- A record deleted since then keeps its views and is shown as
  `[deleted] table:uid`.
- A record the editor may not see, because the table is not allowed for
  listing or the page it is stored on is not accessible, shows as table and
  uid only. So does an unpublished workspace version.
- Pages without records show no table.

## Who Sees the Statistics

By default, every backend user who can open the Page module sees the
statistics. Two site settings narrow that audience. Admins always see them.

```yaml
# config/sites/<id>/settings.yaml
view_tracker:
  pageModuleStatistics:
    # Only admins see the statistics
    visibleForAdminsOnly: true
    # Or keep visibleForAdminsOnly: false and allow these backend user groups.
    # Empty (default): no group restriction.
    visibleForGroups: '12,17'
```

| `visibleForAdminsOnly` | `visibleForGroups` | Does a Non-Admin See the Statistics? |
|---|---|---|
| `false` (default) | empty (default) | yes |
| `false` | `'12,17'` | only as a member of group 12 or 17 |
| `true` | ignored | never |

When the Page module cannot tell which site a page belongs to, the statistics
are hidden for non-admins.

The settings change what the Page module shows, not what is counted.

## Labels

The labels follow the language of the backend user. View Tracker ships English
and German labels.
