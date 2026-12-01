<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\Storage;

use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DatabaseStorageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    private DatabaseStorage $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new DatabaseStorage($this->getConnectionPool());
    }

    #[Test]
    public function addViewStoresAllFields(): void
    {
        $data = new TrackingData(5, 1);
        $data->language = 'en-gb';
        $data->browser = 'Firefox';
        $data->os = 'Linux';
        $data->deviceType = 'desktop';
        $data->country = 'GB';
        $data->referrer = 'example.org';
        $data->utmSource = 'newsletter';
        $data->utmMedium = 'email';
        $data->utmCampaign = 'spring-sale';

        $this->subject->addView($data);

        $row = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)
            ->select(['*'], DatabaseStorage::TABLE_NAME)->fetchAssociative();
        self::assertSame(5, (int)$row['page']);
        self::assertSame(1, (int)$row['pagetype']);
        self::assertSame('en-gb', $row['language']);
        self::assertSame('Firefox', $row['browser']);
        self::assertSame('Linux', $row['os']);
        self::assertSame('desktop', $row['device_type']);
        self::assertSame('GB', $row['country']);
        self::assertSame('example.org', $row['referrer']);
        self::assertSame('newsletter', $row['utm_source']);
        self::assertSame('email', $row['utm_medium']);
        self::assertSame('spring-sale', $row['utm_campaign']);
    }

    #[Test]
    public function viewsForPageAreFilteredByPeriodAndPageType(): void
    {
        $now = time();
        $this->insertViews(1, 0, $now - 3600, 3);
        $this->insertViews(1, 0, $now - 10 * 86400, 2);
        $this->insertViews(1, 7, $now - 3600, 4);
        $this->insertViews(2, 0, $now - 3600, 5);

        self::assertSame(9, $this->subject->getViewsForPage(1));
        self::assertSame(7, $this->subject->getViewsForPage(1, new \DateTimeImmutable('-1 day')));
        self::assertSame(3, $this->subject->getViewsForPage(1, new \DateTimeImmutable('-1 day'), null, 0));
        self::assertSame(4, $this->subject->getViewsForPage(1, null, null, 7));
        self::assertSame(2, $this->subject->getViewsForPage(1, new \DateTimeImmutable('-11 days'), new \DateTimeImmutable('-9 days')));
        self::assertSame(0, $this->subject->getViewsForPage(3));
    }

    #[Test]
    public function mostViewedPagesAreSortedByViews(): void
    {
        $now = time();
        $this->insertViews(1, 0, $now - 60, 2);
        $this->insertViews(2, 0, $now - 60, 5);
        $this->insertViews(3, 7, $now - 60, 3);
        $this->insertViews(4, 0, $now - 60, 1);

        $result = $this->subject->getMostViewed(2);
        self::assertSame([2, 3], array_map(static fn(array $row): int => (int)$row['page'], $result));
        self::assertSame([5, 3], array_map(static fn(array $row): int => (int)$row['hits'], $result));

        $result = $this->subject->getMostViewed(10, 0);
        self::assertSame([2, 1, 4], array_map(static fn(array $row): int => (int)$row['page'], $result));

        self::assertSame([], $this->subject->getMostViewed(0));
        self::assertSame([], $this->subject->getMostViewed(-1));
    }

    #[Test]
    public function distinctPageTypesAreSorted(): void
    {
        $now = time();
        $this->insertViews(1, 7, $now, 1);
        $this->insertViews(1, 0, $now, 2);
        $this->insertViews(2, 7, $now, 1);

        self::assertSame([0, 7], array_map('intval', $this->subject->getDistinctPageTypes()));
    }

    #[Test]
    public function topRecordsCountTheGivenPagesOnly(): void
    {
        $now = time();
        $this->insertViews(10, 0, $now - 60, 3, 'tx_news_domain_model_news', 1);
        $this->insertViews(11, 0, $now - 60, 2, 'tx_news_domain_model_news', 1);
        $this->insertViews(10, 0, $now - 60, 4, 'tx_news_domain_model_news', 2);
        $this->insertViews(10, 0, $now - 60, 1, 'tx_shop_product', 1);
        $this->insertViews(10, 0, $now - 60, 9);
        $this->insertViews(12, 0, $now - 60, 8, 'tx_news_domain_model_news', 3);
        $this->insertViews(10, 0, $now - 40 * 86400, 6, 'tx_shop_product', 7);

        // The page without a record (9 views) and other pages stay out.
        self::assertSame([
            ['record_table' => 'tx_shop_product', 'record_uid' => 7, 'hits' => 6],
            ['record_table' => 'tx_news_domain_model_news', 'record_uid' => 1, 'hits' => 5],
            ['record_table' => 'tx_news_domain_model_news', 'record_uid' => 2, 'hits' => 4],
            ['record_table' => 'tx_shop_product', 'record_uid' => 1, 'hits' => 1],
        ], $this->subject->getTopRecords([10, 11]));
        self::assertSame(
            [['record_table' => 'tx_news_domain_model_news', 'record_uid' => 2, 'hits' => 4]],
            $this->subject->getTopRecords([10], 1, new \DateTimeImmutable('-30 days'))
        );
        self::assertSame([], $this->subject->getTopRecords([]));
        self::assertSame([], $this->subject->getTopRecords([99]));
    }

    #[Test]
    public function totalViewsAreCountedPerPage(): void
    {
        $this->insertViews(1, 0, 1000, 3);
        $this->insertViews(1, 7, 2000, 2);
        $this->insertViews(2, 0, 1000, 4);
        $this->insertViews(3, 0, 1000, 9);

        self::assertSame([1 => 5, 2 => 4], $this->subject->getTotalViews([1, 2, 0, -1]));
        self::assertSame([], $this->subject->getTotalViews([]));
    }

    #[Test]
    public function viewsPerPeriodEndBeforeTheNextBoundary(): void
    {
        // A view exactly on a boundary belongs to the period that starts there.
        $this->insertViews(1, 0, 999, 1);
        $this->insertViews(1, 0, 1000, 2);
        $this->insertViews(1, 0, 1999, 3);
        $this->insertViews(1, 0, 2000, 4);
        $this->insertViews(1, 0, 2999, 5);
        $this->insertViews(1, 0, 3000, 6);
        $this->insertViews(2, 0, 2500, 7);
        $this->insertViews(3, 0, 2500, 8);
        $boundaries = [new \DateTimeImmutable('@1000'), new \DateTimeImmutable('@2000'), new \DateTimeImmutable('@3000')];

        self::assertSame([1 => [5, 9], 2 => [0, 7]], $this->subject->getViewsPerPeriod([1, 2], $boundaries));
        self::assertSame([1 => [5]], $this->subject->getViewsPerPeriod([1], array_slice($boundaries, 0, 2)));
        self::assertSame([], $this->subject->getViewsPerPeriod([1], [$boundaries[0]]));
    }

    #[Test]
    public function viewsPerPageTypeAreCountedPerPage(): void
    {
        $this->insertViews(1, 0, 1000, 3);
        $this->insertViews(1, 7, 1000, 2);
        $this->insertViews(2, 9, 1000, 4);
        $this->insertViews(3, 5, 1000, 1);

        self::assertSame([1 => [0 => 3, 7 => 2], 2 => [9 => 4]], $this->subject->getViewsPerPageType([1, 2]));
    }

    private function insertViews(int $page, int $pageType, int $timestamp, int $count, string $recordTable = '', int $recordUid = 0): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME);
        for ($i = 0; $i < $count; $i++) {
            $connection->insert(DatabaseStorage::TABLE_NAME, [
                'page' => $page,
                'pagetype' => $pageType,
                'timestamp' => $timestamp,
                'record_table' => $recordTable,
                'record_uid' => $recordUid,
            ]);
        }
    }
}
