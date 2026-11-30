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
 * A storage that can tell which records, such as news articles, detail
 * pages showed most. Kept apart from StorageInterface so that existing
 * storages keep working; without it, the Page module shows no top list.
 */
interface RecordStatisticsInterface
{
    /**
     * @param list<int> $pageIds the detail page in all its languages
     * @return list<array{record_table: string, record_uid: int, hits: int}> most viewed first
     */
    public function getTopRecords(array $pageIds, int $limit = 10, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array;
}
