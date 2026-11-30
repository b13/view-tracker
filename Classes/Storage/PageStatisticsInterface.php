<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Storage;

/**
 * A storage that counts the views of several pages in one go, for the
 * charts of the Page module. Kept apart from StorageInterface so that
 * existing storages keep working; without it, the charts are built from
 * getViewsForPage(), one query per page and bar.
 *
 * A storage that extends DatabaseStorage and counts views in its own way
 * must implement these methods too: the inherited ones only read the
 * table of raw views, so they are not used while getViewsForPage() is
 * overridden and they are not.
 */
interface PageStatisticsInterface
{
    /**
     * @param list<int> $pageIds
     * @return array<int, int> views per page since tracking began, pages without views may be missing
     */
    public function getTotalViews(array $pageIds): array;

    /**
     * @param list<int> $pageIds
     * @param list<\DateTimeInterface> $boundaries ascending; n + 1 boundaries make n periods, each from one boundary up to, not including, the next
     * @return array<int, list<int>> per page, the views of each period; pages without views may be missing
     */
    public function getViewsPerPeriod(array $pageIds, array $boundaries): array;

    /**
     * @param list<int> $pageIds
     * @return array<int, array<int, int>> per page, the views per page type since tracking began
     */
    public function getViewsPerPageType(array $pageIds): array;
}
