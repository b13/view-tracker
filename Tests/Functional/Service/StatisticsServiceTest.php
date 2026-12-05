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

use B13\ViewTracker\Service\StatisticsService;
use B13\ViewTracker\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StatisticsServiceTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME);
        foreach ([[1, 0, 1000], [1, 0, 1500], [1, 7, 2000], [2, 0, 2500]] as [$page, $pageType, $timestamp]) {
            $connection->insert(DatabaseStorage::TABLE_NAME, ['page' => $page, 'pagetype' => $pageType, 'timestamp' => $timestamp]);
        }
    }

    #[Test]
    public function databaseStorageCountsAllPagesInOneGo(): void
    {
        $this->assertCounts(new StatisticsService(new DatabaseStorage($this->get(ConnectionPool::class))));
    }

    #[Test]
    public function storageThatCountsInItsOwnWayIsAskedPerPage(): void
    {
        // Like a storage that adds aggregated tables: the grouped queries it
        // inherits would only see the raw views, so they must not be used.
        $storage = new class ($this->get(ConnectionPool::class)) extends DatabaseStorage {
            public int $calls = 0;

            public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null, ?int $pageType = null): int
            {
                $this->calls++;
                return parent::getViewsForPage($pageId, $start, $end, $pageType);
            }
        };

        $this->assertCounts(new StatisticsService($storage));
        self::assertGreaterThan(0, $storage->calls);
    }

    #[Test]
    public function pageType0CountsEvenIfTheStorageListsNoPageTypes(): void
    {
        // Like a storage whose list of page types reads only raw views, after
        // all of them were aggregated into tables it counts as well.
        $storage = new class ($this->get(ConnectionPool::class)) extends DatabaseStorage {
            public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null, ?int $pageType = null): int
            {
                return $pageType === 0 ? 42 : 0;
            }

            public function getDistinctPageTypes(): array
            {
                return [];
            }
        };

        self::assertSame([5 => [0 => 42]], (new StatisticsService($storage))->getViewsPerPageType([5]));
    }

    private function assertCounts(StatisticsService $subject): void
    {
        self::assertSame([1 => 3, 2 => 1], $subject->getTotalViews([1, 2]));
        $boundaries = [new \DateTimeImmutable('@1000'), new \DateTimeImmutable('@2000'), new \DateTimeImmutable('@3000')];
        $perPeriod = $subject->getViewsPerPeriod([1, 2], $boundaries);
        self::assertSame([2, 1], $perPeriod[1]);
        self::assertSame([0, 1], $perPeriod[2]);
        self::assertSame([0 => 2, 7 => 1], $subject->getViewsPerPageType([1])[1]);
    }
}
