<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\Service;

use B13\ViewTracker\Service\TopRecordsProvider;
use B13\ViewTracker\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TopRecordsProviderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        // The pages table stands in for a record table such as news.
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 20, 'pid' => 0, 'title' => 'Spring sale']);
        $connection->insert('pages', ['uid' => 21, 'pid' => 0, 'title' => 'Hidden article', 'hidden' => 1]);
        $connection->insert('pages', ['uid' => 22, 'pid' => 0, 'title' => 'Removed article', 'deleted' => 1]);
    }

    #[Test]
    public function recordsHaveTitlesAndGoneRecordsAreMarked(): void
    {
        $this->insertViews(5, 'pages', 20, 4);
        $this->insertViews(5, 'pages', 21, 3);
        $this->insertViews(6, 'pages', 22, 2);
        $this->insertViews(5, 'pages', 99, 2);
        $this->insertViews(5, 'tx_unknown_record', 7, 1);
        $this->insertViews(5, '', 0, 10);

        $records = $this->get(TopRecordsProvider::class)->getTopRecords([5, 6]);

        self::assertSame(
            [['pages', 20, 4, 'Spring sale', false], ['pages', 21, 3, 'Hidden article', false], ['pages', 22, 2, 'pages:22', true], ['pages', 99, 2, 'pages:99', true], ['tx_unknown_record', 7, 1, 'tx_unknown_record:7', false]],
            array_map(static fn(array $record): array => [$record['table'], $record['uid'], $record['hits'], $record['title'], $record['deleted']], $records)
        );
        self::assertSame('Page', $records[0]['tableLabel']);
        self::assertSame('tx_unknown_record', $records[4]['tableLabel']);
    }

    #[Test]
    public function pageWithoutRecordsHasNoTopList(): void
    {
        $this->insertViews(5, '', 0, 3);
        self::assertSame([], $this->get(TopRecordsProvider::class)->getTopRecords([5]));
    }

    #[Test]
    public function topListIsLimited(): void
    {
        for ($uid = 100; $uid < 115; $uid++) {
            $this->insertViews(5, 'tx_unknown_record', $uid, 1);
        }
        self::assertCount(10, $this->get(TopRecordsProvider::class)->getTopRecords([5]));
    }

    private function insertViews(int $page, string $table, int $uid, int $count): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME);
        for ($i = 0; $i < $count; $i++) {
            $connection->insert(DatabaseStorage::TABLE_NAME, [
                'page' => $page,
                'timestamp' => time() - 60,
                'record_table' => $table,
                'record_uid' => $uid,
            ]);
        }
    }
}
