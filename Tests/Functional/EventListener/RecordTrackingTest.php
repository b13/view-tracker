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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders detail pages through a real route enhancer. The table "pages"
 * stands in for a record table such as tx_news_domain_model_news: it has
 * a slug and translations in every TYPO3 installation.
 */
final class RecordTrackingTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    /**
     * The testing framework puts the page cache on the NullBackend. A real
     * backend is needed to see what the page cache stores.
     */
    protected array $configurationToUseInTestInstance = [
        // Off in installations set up before TYPO3 v10: a page is rendered
        // even if its query has no cHash. The record must not count then.
        'FE' => [
            'cacheHash' => ['enforceValidation' => false],
        ],
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                        // Uncompressed, so the test can read the entry.
                        'options' => ['compression' => false],
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Home', 'slug' => '/', 'is_siteroot' => 1, 'doktype' => 1]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 0, 'title' => 'Start', 'slug' => '/', 'doktype' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 1]);
        // The "records" the detail page shows.
        $connection->insert('pages', ['uid' => 3, 'pid' => 1, 'title' => 'Apple', 'slug' => '/apple', 'doktype' => 254]);
        $connection->insert('pages', ['uid' => 4, 'pid' => 1, 'title' => 'Apfel', 'slug' => '/apfel', 'doktype' => 254, 'sys_language_uid' => 1, 'l10n_parent' => 3]);
        $this->setUpFrontendRootPage(1, ['EXT:view_tracker/Tests/Functional/EventListener/Fixtures/Page.typoscript']);
    }

    #[Test]
    public function recordOfTheRouteIsSignedIntoThePixel(): void
    {
        $this->writeSiteConfiguration();

        $body = $this->fetch('https://example.com/item/apple');

        self::assertMatchesRegularExpression('#data-src="/_b13vt\?page=1&amp;rt=pages&amp;ru=3&amp;rs=[0-9a-f]{16}"#', $body);
        // The pixel never carries the path or slug of the page.
        self::assertStringNotContainsString('apple', $this->pixelOf($body));
    }

    #[Test]
    public function pageFromTheCacheKeepsTheRecord(): void
    {
        $this->writeSiteConfiguration();

        $first = $this->pixelOf($this->fetch('https://example.com/item/apple'));

        $entries = $this->getConnectionPool()->getConnectionForTable('cache_pages')
            ->select(['content'], 'cache_pages')->fetchFirstColumn();
        self::assertCount(1, $entries);
        self::assertStringContainsString($first, (string)$entries[0]);
        self::assertStringContainsString('ru=3', $first);
        self::assertSame($first, $this->pixelOf($this->fetch('https://example.com/item/apple')));
    }

    #[Test]
    public function recordFromTheQueryNeedsAValidCacheHash(): void
    {
        $this->writeSiteConfiguration(['records' => ['pages:product']]);
        // Without enforceValidation the page is rendered, see above.

        self::assertStringNotContainsString('rt=', $this->pixelOf($this->fetch('https://example.com/?product=3')));

        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters('id=1&product=3');
        self::assertStringContainsString(
            'rt=pages&amp;ru=3&amp;',
            $this->pixelOf($this->fetch('https://example.com/?product=3&cHash=' . $cacheHash))
        );
    }

    #[Test]
    public function translatedRecordCountsWithTheUidOfTheDefaultLanguage(): void
    {
        $this->writeSiteConfiguration();

        self::assertStringContainsString('page=2&amp;rt=pages&amp;ru=3&amp;', $this->pixelOf($this->fetch('https://example.com/de/item/apfel')));
    }

    #[Test]
    public function pageWithoutRecordHasNone(): void
    {
        $this->writeSiteConfiguration();

        self::assertStringNotContainsString('rt=', $this->pixelOf($this->fetch('https://example.com/')));
    }

    #[Test]
    public function detectionCanBeSwitchedOff(): void
    {
        $this->writeSiteConfiguration(['recordDetection' => false]);

        self::assertStringNotContainsString('rt=', $this->pixelOf($this->fetch('https://example.com/item/apple')));
    }

    #[Test]
    public function signedPixelCountsTheRecord(): void
    {
        $this->writeSiteConfiguration();
        $pixel = $this->pixelOf($this->fetch('https://example.com/item/apple'));
        preg_match('#data-src="([^"]+)"#', $pixel, $match);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com' . html_entity_decode($match[1])))
                ->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36')
        );

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        $rows = $this->getConnectionPool()->getConnectionForTable('tx_view_tracker_count')
            ->select(['page', 'record_table', 'record_uid'], 'tx_view_tracker_count')->fetchAllAssociative();
        self::assertSame([['page' => 1, 'record_table' => 'pages', 'record_uid' => 3]], array_map(
            static fn(array $row): array => ['page' => (int)$row['page'], 'record_table' => $row['record_table'], 'record_uid' => (int)$row['record_uid']],
            $rows
        ));
    }

    private function fetch(string $uri): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame(200, $response->getStatusCode(), $uri);
        return (string)$response->getBody();
    }

    private function pixelOf(string $body): string
    {
        self::assertSame(1, preg_match('#<script[^>]+data-src="[^"]*"[^>]*></script>#', $body, $match), 'the page has a pixel');
        return $match[0];
    }

    private function writeSiteConfiguration(array $settings = []): void
    {
        $path = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($path);
        $settings = ['view_tracker' => $settings + ['pageTypes' => '0']];
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.com/'",
            'dependencies:',
            '  - b13/view-tracker',
            // Settings are part of config.yaml: cached site settings are keyed by it.
            'settings: ' . json_encode($settings),
            'languages:',
            '  - { title: English, enabled: true, languageId: 0, base: /, locale: en_US.UTF-8, flag: us }',
            '  - { title: Deutsch, enabled: true, languageId: 1, base: /de/, locale: de_DE.UTF-8, flag: de }',
            'routeEnhancers:',
            '  Item:',
            '    type: Simple',
            '    limitToPages: [1]',
            "    routePath: '/item/{item}'",
            '    _arguments:',
            '      item: record',
            '    aspects:',
            '      item:',
            '        type: PersistedAliasMapper',
            '        tableName: pages',
            '        routeFieldName: slug',
            "        routeValuePrefix: '/'",
        ]) . "\n");
    }
}
