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

use B13\ViewTracker\DTO\TrackingData;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

class DatabaseStorage implements StorageInterface, RecordStatisticsInterface, PageStatisticsInterface
{
    public const TABLE_NAME = 'tx_view_tracker_count';

    public function __construct(
        protected readonly ConnectionPool $connectionPool
    ) {}

    public function addView(TrackingData $trackingData): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(
            self::TABLE_NAME,
            [
                'page' => $trackingData->pageId,
                'pagetype' => $trackingData->pageType,
                'timestamp' => time(),
                'language' => $trackingData->language,
                'browser' => $trackingData->browser,
                'os' => $trackingData->os,
                'device_type' => $trackingData->deviceType,
                'country' => $trackingData->country,
                'referrer' => $trackingData->referrer,
                'utm_source' => $trackingData->utmSource,
                'utm_medium' => $trackingData->utmMedium,
                'utm_campaign' => $trackingData->utmCampaign,
                'record_table' => $trackingData->recordTable,
                'record_uid' => $trackingData->recordUid,
            ],
            [
                'page' => ParameterType::INTEGER,
                'pagetype' => ParameterType::INTEGER,
                'timestamp' => ParameterType::INTEGER,
                'language' => ParameterType::STRING,
                'browser' => ParameterType::STRING,
                'os' => ParameterType::STRING,
                'device_type' => ParameterType::STRING,
                'country' => ParameterType::STRING,
                'referrer' => ParameterType::STRING,
                'utm_source' => ParameterType::STRING,
                'utm_medium' => ParameterType::STRING,
                'utm_campaign' => ParameterType::STRING,
                'record_table' => ParameterType::STRING,
                'record_uid' => ParameterType::INTEGER,
            ]
        );
    }

    public function getMostViewed(int $limit = 10, ?int $pageType = null, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        if ($limit < 1) {
            return [];
        }
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder->select('page')
            ->addSelectLiteral($queryBuilder->expr()->count('*', 'hits'))
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->gte('timestamp', $queryBuilder->createNamedParameter($start?->getTimestamp() ?? 0, ParameterType::INTEGER)),
                $queryBuilder->expr()->lte('timestamp', $queryBuilder->createNamedParameter($end?->getTimestamp() ?? time(), ParameterType::INTEGER)),
            )
            ->groupBy('page')
            ->orderBy('hits', 'DESC')
            ->setMaxResults($limit);
        if ($pageType !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('pagetype', $queryBuilder->createNamedParameter($pageType, ParameterType::INTEGER)));
        }
        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null, ?int $pageType = null): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $startTs = $start?->getTimestamp() ?? 0;
        $endTs = $end?->getTimestamp() ?? time();

        $sql = 'SELECT COUNT(*) FROM ' . self::TABLE_NAME . ' WHERE page = ?';
        $params = [$pageId];
        // Without a period the index on page and time answers the query by its prefix.
        if ($start !== null || $end !== null) {
            $sql .= ' AND timestamp >= ? AND timestamp <= ?';
            $params[] = $startTs;
            $params[] = $endTs;
        }

        if ($pageType !== null) {
            $sql .= ' AND pagetype = ?';
            $params[] = $pageType;
        }

        return (int)$connection->executeQuery($sql, $params)->fetchOne();
    }

    public function getTopRecords(array $pageIds, int $limit = 10, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        $pageIds = array_values(array_filter(array_map('intval', $pageIds), static fn(int $id): bool => $id > 0));
        if ($pageIds === [] || $limit <= 0) {
            return [];
        }
        $queryBuilder = $this->getQueryBuilder();
        $rows = $queryBuilder
            ->select('record_table', 'record_uid')
            ->addSelectLiteral('COUNT(*) AS hits')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER)),
                $queryBuilder->expr()->neq('record_table', $queryBuilder->createNamedParameter('')),
                $queryBuilder->expr()->gt('record_uid', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->gte('timestamp', $queryBuilder->createNamedParameter($start?->getTimestamp() ?? 0, ParameterType::INTEGER)),
                $queryBuilder->expr()->lte('timestamp', $queryBuilder->createNamedParameter($end?->getTimestamp() ?? time(), ParameterType::INTEGER)),
            )
            ->groupBy('record_table', 'record_uid')
            ->orderBy('hits', 'DESC')
            ->addOrderBy('record_table', 'ASC')
            ->addOrderBy('record_uid', 'ASC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(static fn(array $row): array => [
            'record_table' => (string)$row['record_table'],
            'record_uid' => (int)$row['record_uid'],
            'hits' => (int)$row['hits'],
        ], $rows);
    }

    public function getTotalViews(array $pageIds): array
    {
        $pageIds = $this->sanitizePageIds($pageIds);
        if ($pageIds === []) {
            return [];
        }
        $queryBuilder = $this->getQueryBuilder();
        $rows = $queryBuilder
            ->select('page')
            ->addSelectLiteral('COUNT(*) AS hits')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER)))
            ->groupBy('page')
            ->executeQuery()
            ->fetchAllAssociative();
        $views = [];
        foreach ($rows as $row) {
            $views[(int)$row['page']] = (int)$row['hits'];
        }
        return $views;
    }

    public function getViewsPerPeriod(array $pageIds, array $boundaries): array
    {
        $pageIds = $this->sanitizePageIds($pageIds);
        $boundaries = array_values(array_map(static fn(\DateTimeInterface $date): int => $date->getTimestamp(), $boundaries));
        $periods = count($boundaries) - 1;
        if ($pageIds === [] || $periods < 1) {
            return [];
        }
        // One query for all periods: the period of a view is the number of
        // boundaries after the first that lie at or before its timestamp.
        $queryBuilder = $this->getQueryBuilder();
        $period = '0';
        if ($periods > 1) {
            $period = 'CASE';
            for ($i = 1; $i < $periods; $i++) {
                $period .= ' WHEN ' . $queryBuilder->quoteIdentifier('timestamp') . ' < ' . $queryBuilder->createNamedParameter($boundaries[$i], ParameterType::INTEGER) . ' THEN ' . ($i - 1);
            }
            $period .= ' ELSE ' . ($periods - 1) . ' END';
        }
        $rows = $queryBuilder
            ->select('page')
            ->addSelectLiteral($period . ' AS bucket', 'COUNT(*) AS hits')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER)),
                $queryBuilder->expr()->gte('timestamp', $queryBuilder->createNamedParameter($boundaries[0], ParameterType::INTEGER)),
                $queryBuilder->expr()->lt('timestamp', $queryBuilder->createNamedParameter($boundaries[$periods], ParameterType::INTEGER)),
            )
            ->groupBy('page', 'bucket')
            ->executeQuery()
            ->fetchAllAssociative();
        $views = [];
        foreach ($rows as $row) {
            $page = (int)$row['page'];
            $views[$page] ??= array_fill(0, $periods, 0);
            $views[$page][(int)$row['bucket']] += (int)$row['hits'];
        }
        return $views;
    }

    public function getViewsPerPageType(array $pageIds): array
    {
        $pageIds = $this->sanitizePageIds($pageIds);
        if ($pageIds === []) {
            return [];
        }
        $queryBuilder = $this->getQueryBuilder();
        $rows = $queryBuilder
            ->select('page', 'pagetype')
            ->addSelectLiteral('COUNT(*) AS hits')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER)))
            ->groupBy('page', 'pagetype')
            ->executeQuery()
            ->fetchAllAssociative();
        $views = [];
        foreach ($rows as $row) {
            $views[(int)$row['page']][(int)$row['pagetype']] = (int)$row['hits'];
        }
        return $views;
    }

    public function getDistinctPageTypes(): array
    {
        $queryBuilder = $this->getQueryBuilder();
        return $queryBuilder
            ->selectLiteral('DISTINCT pagetype')
            ->from(self::TABLE_NAME)
            ->orderBy('pagetype', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * @return list<int>
     */
    private function sanitizePageIds(array $pageIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $pageIds), static fn(int $id): bool => $id > 0)));
    }

    protected function getQueryBuilder(): QueryBuilder
    {
        return $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
    }
}
