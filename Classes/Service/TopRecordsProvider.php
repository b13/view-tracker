<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The records a detail page showed most, with their titles, for the Page
 * module. A record that is gone keeps its views and shows as deleted.
 */
final class TopRecordsProvider
{
    public const LIMIT = 10;

    public function __construct(
        private readonly StatisticsService $statisticsService,
    ) {}

    /**
     * @param list<int> $pageIds the detail page in all its languages
     * @return list<array{table: string, uid: int, hits: int, title: string, tableLabel: string, deleted: bool}>
     */
    public function getTopRecords(array $pageIds, int $limit = self::LIMIT): array
    {
        $records = [];
        foreach ($this->statisticsService->getTopRecords($pageIds, $limit) as $row) {
            $records[] = ['table' => $row['record_table'], 'uid' => $row['record_uid'], 'hits' => $row['hits']]
                + $this->describe($row['record_table'], $row['record_uid']);
        }
        return $records;
    }

    /**
     * Title and type of a record as editors know them. A record that is gone
     * is marked as deleted and named by table and uid, and so is a record
     * the editor may not see: the table is not allowed for listing, the
     * page it is stored on is not accessible, or it is a workspace version
     * that is not published.
     *
     * @return array{title: string, tableLabel: string, deleted: bool}
     */
    public function describe(string $table, int $uid): array
    {
        $hasTca = is_array($GLOBALS['TCA'][$table]['ctrl'] ?? null);
        $record = $hasTca ? BackendUtility::getRecord($table, $uid) : null;
        $title = is_array($record) && $this->isLive($table, $record) && $this->mayRead($table, $record) ? trim(BackendUtility::getRecordTitle($table, $record)) : '';
        return [
            'title' => $title !== '' ? $title : $table . ':' . $uid,
            'tableLabel' => ($hasTca ? $this->translate((string)($GLOBALS['TCA'][$table]['ctrl']['title'] ?? '')) : '') ?: $table,
            // Without TCA, nobody can tell whether the record still exists.
            'deleted' => $hasTca && !is_array($record),
        ];
    }

    private function isLive(string $table, array $record): bool
    {
        return empty($GLOBALS['TCA'][$table]['ctrl']['versioningWS']) || (int)($record['t3ver_wsid'] ?? 0) === 0;
    }

    private function mayRead(string $table, array $record): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication || $backendUser->isAdmin()) {
            return true;
        }
        if (!$backendUser->check('tables_select', $table)) {
            return false;
        }
        $pageId = $table === 'pages' ? (int)($record['uid'] ?? 0) : (int)($record['pid'] ?? 0);
        return BackendUtility::readPageAccess($pageId, $backendUser->getPagePermsClause(Permission::PAGE_SHOW)) !== false;
    }

    private function translate(string $label): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        return $languageService instanceof LanguageService ? $languageService->sL($label) : $label;
    }
}
