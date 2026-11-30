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

use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Storage\PageStatisticsInterface;
use B13\ViewTracker\Storage\RecordStatisticsInterface;
use B13\ViewTracker\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * This class is basically a shell to call the same methods on the storage.
 * This way other classes don't know and care about the storage type, as it is only directly used here.
 */
class StatisticsService
{
    private const FALLBACK_PAGE_TYPES = 50;

    public function __construct(
        #[Autowire(service: 'b13viewTracker.storage')]
        protected readonly StorageInterface $storage,
    ) {}

    public function addView(TrackingData $trackingData): void
    {
        $this->storage->addView($trackingData);
    }

    public function getMostViewed(int $limit = 10, ?int $pageType = null, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        return $this->storage->getMostViewed($limit, $pageType, $start, $end);
    }

    public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null, ?int $pageType = null): int
    {
        return $this->storage->getViewsForPage($pageId, $start, $end, $pageType);
    }

    /**
     * The records the given pages showed most, empty if the storage cannot tell.
     *
     * @param list<int> $pageIds
     * @return list<array{record_table: string, record_uid: int, hits: int}>
     */
    public function getTopRecords(array $pageIds, int $limit = 10, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        if (!$this->storage instanceof RecordStatisticsInterface) {
            return [];
        }
        return $this->storage->getTopRecords($pageIds, $limit, $start, $end);
    }

    public function getDistinctPageTypes(): array
    {
        return $this->storage->getDistinctPageTypes();
    }

    /**
     * @param list<int> $pageIds
     * @return array<int, int> views per page since tracking began
     */
    public function getTotalViews(array $pageIds): array
    {
        if ($this->canCountPages('getTotalViews')) {
            return $this->storage->getTotalViews($pageIds);
        }
        $views = [];
        foreach ($pageIds as $pageId) {
            $views[$pageId] = $this->storage->getViewsForPage($pageId);
        }
        return $views;
    }

    /**
     * @param list<int> $pageIds
     * @param list<\DateTimeInterface> $boundaries ascending, n + 1 boundaries for n periods
     * @return array<int, list<int>> per page, the views of each period, each from one boundary up to the next
     */
    public function getViewsPerPeriod(array $pageIds, array $boundaries): array
    {
        if ($this->canCountPages('getViewsPerPeriod')) {
            return $this->storage->getViewsPerPeriod($pageIds, $boundaries);
        }
        $boundaries = array_values($boundaries);
        $views = [];
        foreach ($pageIds as $pageId) {
            for ($i = 0; $i < count($boundaries) - 1; $i++) {
                // getViewsForPage() includes its end, the next period starts there.
                $end = \DateTimeImmutable::createFromInterface($boundaries[$i + 1])->modify('-1 second');
                $views[$pageId][$i] = $this->storage->getViewsForPage($pageId, $boundaries[$i], $end);
            }
        }
        return $views;
    }

    /**
     * @param list<int> $pageIds
     * @return array<int, array<int, int>> per page, the views per page type
     */
    public function getViewsPerPageType(array $pageIds): array
    {
        if ($this->canCountPages('getViewsPerPageType')) {
            return $this->storage->getViewsPerPageType($pageIds);
        }
        // StorageInterface knows the page types of all pages only, in
        // ascending order. The first ones are asked for, so that the number
        // of queries stays bounded; a storage that implements
        // PageStatisticsInterface counts the page types of the page itself.
        // Page type 0 is always asked for: a storage whose list knows only
        // recent views would otherwise show nothing for normal pages.
        $pageTypes = array_slice(array_values(array_unique([0, ...array_map('intval', $this->storage->getDistinctPageTypes())])), 0, self::FALLBACK_PAGE_TYPES);
        $views = [];
        foreach ($pageIds as $pageId) {
            foreach ($pageTypes as $pageType) {
                $count = $this->storage->getViewsForPage($pageId, null, null, $pageType);
                if ($count > 0) {
                    $views[$pageId][$pageType] = $count;
                }
            }
        }
        return $views;
    }

    /**
     * Whether the storage counts several pages in one go, from the same
     * data as getViewsForPage(). A storage that extends DatabaseStorage and
     * overrides getViewsForPage() inherits grouped methods that read only
     * the table of raw views; they are used once it overrides them, too.
     */
    private function canCountPages(string $method): bool
    {
        if (!$this->storage instanceof PageStatisticsInterface) {
            return false;
        }
        $counting = (new \ReflectionMethod($this->storage, 'getViewsForPage'))->getDeclaringClass();
        $grouped = (new \ReflectionMethod($this->storage, $method))->getDeclaringClass();
        return $grouped->getName() === $counting->getName() || $grouped->isSubclassOf($counting->getName());
    }
}
