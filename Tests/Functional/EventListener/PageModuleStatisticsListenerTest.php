<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\EventListener;

use B13\ViewTracker\DTO\LastSevenDaysPeriod;
use B13\ViewTracker\EventListener\PageModuleStatisticsListener;
use B13\ViewTracker\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The chart data of the Page module, built from the storage in a few
 * grouped queries.
 */
final class PageModuleStatisticsListenerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    private const LANGUAGES = [
        0 => ['title' => 'English', 'pageId' => 1],
        1 => ['title' => 'Deutsch', 'pageId' => 2],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $backendUser = new BackendUserAuthentication();
        $backendUser->user = ['uid' => 1, 'admin' => 1, 'lang' => ''];
        $GLOBALS['BE_USER'] = $backendUser;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    #[Test]
    public function totalViewsAreCountedPerLanguage(): void
    {
        $this->insertViews(1, 0, time() - 100, 3);
        $this->insertViews(2, 0, time() - 100, 2);

        $data = $this->call('getTotalViews', self::LANGUAGES);

        self::assertSame(['English (3)', 'Deutsch (2)'], $data['labels']);
        self::assertSame([3, 2], $data['datasets'][0]['values']);
    }

    #[Test]
    public function viewsAtMidnightCountForOneDayOnly(): void
    {
        $today = (new \DateTimeImmutable('today 00:00'))->getTimestamp();
        $this->insertViews(1, 0, $today, 2);
        $this->insertViews(1, 0, $today - 1, 1);
        $this->insertViews(2, 0, $today + 60, 4);

        $data = $this->call('getViewsForPeriod', self::LANGUAGES, new LastSevenDaysPeriod(new Locale()));

        [$english, $german, $total] = $data['datasets'];
        self::assertCount(7, $english['values']);
        self::assertSame([0, 0, 0, 0, 0, 1, 2], $english['values']);
        self::assertSame([0, 0, 0, 0, 0, 0, 4], $german['values']);
        self::assertSame([0, 0, 0, 0, 0, 1, 6], $total['values']);
        self::assertSame('Total (7)', $total['name']);
    }

    #[Test]
    public function pageTypesComeFromThisPageOnly(): void
    {
        $this->insertViews(1, 0, 1000, 3);
        $this->insertViews(2, 7, 1000, 2);
        // Another page with many page types does not widen this chart.
        for ($type = 100; $type < 140; $type++) {
            $this->insertViews(5, $type, 1000, 1);
        }

        $data = $this->call('getViewsByPageType', self::LANGUAGES);

        self::assertSame(['Type 0', 'Type 7'], $data['labels']);
        self::assertSame([3, 0], $data['datasets'][0]['values']);
        self::assertSame([0, 2], $data['datasets'][1]['values']);
    }

    #[Test]
    public function pageTypeChartIsCappedToTheMostViewedTypes(): void
    {
        for ($type = 1; $type <= 25; $type++) {
            $this->insertViews(1, $type, 1000, $type);
        }

        $data = $this->call('getViewsByPageType', [0 => self::LANGUAGES[0]]);

        self::assertCount(20, $data['labels']);
        self::assertSame('Type 6', $data['labels'][0]);
    }

    private function call(string $method, mixed ...$arguments): array
    {
        $subject = $this->get(PageModuleStatisticsListener::class);
        return (new \ReflectionMethod($subject, $method))->invoke($subject, ...$arguments);
    }

    private function insertViews(int $page, int $pageType, int $timestamp, int $count): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME);
        for ($i = 0; $i < $count; $i++) {
            $connection->insert(DatabaseStorage::TABLE_NAME, ['page' => $page, 'pagetype' => $pageType, 'timestamp' => $timestamp]);
        }
    }
}
