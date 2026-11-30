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
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders real frontend pages, so the page cache and the language overlay
 * are part of the test.
 */
final class AddPixelToPageListenerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    /**
     * The testing framework puts the page cache on the NullBackend. A real
     * backend is needed to see what the page cache stores.
     */
    protected array $configurationToUseInTestInstance = [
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
        $connection->insert('pages', [
            'uid' => 1, 'pid' => 0, 'title' => 'Home', 'slug' => '/', 'is_siteroot' => 1, 'doktype' => 1,
        ]);
        $connection->insert('pages', [
            'uid' => 2, 'pid' => 0, 'title' => 'Start', 'slug' => '/', 'doktype' => 1,
            'sys_language_uid' => 1, 'l10n_parent' => 1,
        ]);
        $this->setUpFrontendRootPage(1, ['EXT:view_tracker/Tests/Functional/EventListener/Fixtures/Page.typoscript']);
    }

    #[Test]
    public function withoutSettingNothingIsAdded(): void
    {
        $this->writeSiteConfiguration('');

        self::assertSame(0, $this->countPixels($this->fetch('https://example.com/')));
    }

    #[Test]
    public function pixelIsAddedOnceBeforeTheClosingBodyTag(): void
    {
        $this->writeSiteConfiguration('0');

        $body = $this->fetch('https://example.com/');

        self::assertSame(1, $this->countPixels($body));
        self::assertMatchesRegularExpression('#data-src="/_b13vt\?page=1" async></script><noscript>.*</noscript>\s*</body>#s', $body);
    }

    #[Test]
    public function pageFromThePageCacheKeepsThePixel(): void
    {
        $this->writeSiteConfiguration('0');

        $this->fetch('https://example.com/');

        $entries = $this->getConnectionPool()->getConnectionForTable('cache_pages')
            ->select(['content'], 'cache_pages')->fetchFirstColumn();
        self::assertCount(1, $entries);
        self::assertSame(1, $this->countPixels((string)$entries[0]));
        self::assertSame(1, $this->countPixels($this->fetch('https://example.com/')));
    }

    #[Test]
    public function translatedPageIsCountedWithItsOwnId(): void
    {
        $this->writeSiteConfiguration('0');

        self::assertStringContainsString('data-src="/_b13vt?page=2"', $this->fetch('https://example.com/de/'));
    }

    #[Test]
    public function pageTypeNotInTheListIsLeftAlone(): void
    {
        $this->writeSiteConfiguration('0');

        self::assertSame(0, $this->countPixels($this->fetch('https://example.com/?type=9')));
    }

    #[Test]
    public function pixelFromTheViewHelperIsNotAddedTwice(): void
    {
        $this->writeSiteConfiguration('*');

        self::assertSame(1, $this->countPixels($this->fetch('https://example.com/?type=7')));
    }

    #[Test]
    public function documentWithoutBodyGetsNothing(): void
    {
        $this->writeSiteConfiguration('*');

        self::assertSame('{"hello":"world"}', $this->fetch('https://example.com/?type=8'));
    }

    #[Test]
    public function onlyListedPageTypesGetThePixelWithTheirType(): void
    {
        $this->writeSiteConfiguration('9, 8');

        self::assertStringContainsString('data-src="/_b13vt?page=1&amp;type=9&amp;ts=', $this->fetch('https://example.com/?type=9'));
        self::assertSame(0, $this->countPixels($this->fetch('https://example.com/')));
        // Type 8 is listed, but it is no HTML document.
        self::assertSame('{"hello":"world"}', $this->fetch('https://example.com/?type=8'));
    }

    #[Test]
    public function documentWithAnotherContentTypeGetsNothing(): void
    {
        $this->writeSiteConfiguration('*');

        self::assertSame(
            '{"html":"<html><body><p>Hello</p></body></html>"}',
            $this->fetch('https://example.com/?type=10')
        );
    }

    #[Test]
    public function documentRenderedWithoutHeaderCodeGetsThePixel(): void
    {
        $this->writeSiteConfiguration('*');

        self::assertSame(1, $this->countPixels($this->fetch('https://example.com/?type=11')));
    }

    #[Test]
    public function linkToTheEndpointDoesNotSuppressThePixel(): void
    {
        $this->writeSiteConfiguration('*');

        self::assertSame(1, $this->countPixels($this->fetch('https://example.com/?type=12')));
    }

    private function fetch(string $uri): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame(200, $response->getStatusCode());
        return (string)$response->getBody();
    }

    private function countPixels(string $body): int
    {
        return substr_count($body, 'data-src="/_b13vt?page=');
    }

    private function writeSiteConfiguration(string $pageTypes): void
    {
        $path = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($path);
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.com/'",
            'dependencies:',
            '  - b13/view-tracker',
            // Settings are part of config.yaml, not settings.yaml: the cached
            // site settings are keyed by config.yaml and outlive a test.
            "settings: { view_tracker: { pageTypes: '" . $pageTypes . "' } }",
            'languages:',
            '  - { title: English, enabled: true, languageId: 0, base: /, locale: en_US.UTF-8, flag: us }',
            '  - { title: Deutsch, enabled: true, languageId: 1, base: /de/, locale: de_DE.UTF-8, flag: de }',
        ]) . "\n");
    }
}
