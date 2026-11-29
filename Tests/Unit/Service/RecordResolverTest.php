<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Unit\Service;

use B13\ViewTracker\DTO\TrackedRecord;
use B13\ViewTracker\Event\ResolveTrackedRecordEvent;
use B13\ViewTracker\Service\RecordResolver;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RecordResolverTest extends UnitTestCase
{
    private const NEWS_ENHANCER = [
        'type' => 'Extbase',
        'extension' => 'News',
        'plugin' => 'Pi1',
        'routes' => [
            ['routePath' => '/{news-title}', '_controller' => 'News::detail', '_arguments' => ['news-title' => 'news']],
            ['routePath' => '/page-{page}', '_controller' => 'News::list', '_arguments' => ['page' => 'currentPage']],
        ],
        'aspects' => [
            'news-title' => ['type' => 'PersistedAliasMapper', 'tableName' => 'tx_news_domain_model_news', 'routeFieldName' => 'path_segment'],
            'page' => ['type' => 'StaticRangeMapper', 'start' => '1', 'end' => '100'],
        ],
    ];

    /** @var list<callable(ResolveTrackedRecordEvent): void> */
    private array $listeners = [];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('0123456789abcdef', 6);
    }

    #[Test]
    public function extbaseDetailArgumentIsFoundThroughItsEnhancer(): void
    {
        $record = $this->resolve(['routeEnhancers' => ['News' => self::NEWS_ENHANCER]], [], ['tx_news_pi1' => ['action' => 'detail', 'news' => '42']]);

        self::assertEquals(new TrackedRecord('tx_news_domain_model_news', 42), $record);
    }

    #[Test]
    public function paginationIsNoRecord(): void
    {
        self::assertNull($this->resolve(['routeEnhancers' => ['News' => self::NEWS_ENHANCER]], ['recordDetection' => true, 'records' => []], ['tx_news_pi1' => ['currentPage' => '2']]));
    }

    #[Test]
    public function pluginEnhancerUsesItsNamespace(): void
    {
        $enhancer = [
            'type' => 'Plugin',
            'namespace' => 'tx_events_show',
            'routePath' => '/{event}',
            'aspects' => ['event' => ['type' => 'PersistedAliasMapper', 'tableName' => 'tx_events_event', 'routeFieldName' => 'slug']],
        ];

        self::assertEquals(new TrackedRecord('tx_events_event', 7), $this->resolve(['routeEnhancers' => ['Events' => $enhancer]], [], ['tx_events_show' => ['event' => '7']]));
    }

    #[Test]
    public function newsWithoutEnhancerIsSetUpByDefault(): void
    {
        $routing = new PageArguments(5, '0', [], [], ['tx_news_pi1' => ['news' => '9', 'controller' => 'News']]);

        self::assertEquals(new TrackedRecord('tx_news_domain_model_news', 9), $this->resolveWith($this->site([], ['records' => ['tx_news_domain_model_news:tx_news_pi1/news']]), $routing));
    }

    #[Test]
    public function otherArgumentsAndInvalidValuesAreNoRecord(): void
    {
        $site = $this->site([], ['records' => ['tx_news_domain_model_news:tx_news_pi1/news', 'not a table:x']]);

        self::assertNull($this->resolveWith($site, new PageArguments(5, '0', [], [], ['tx_news_pi1' => ['news' => '0']])));
        self::assertNull($this->resolveWith($site, new PageArguments(5, '0', [], [], ['tx_news_pi1' => ['news' => '12abc']])));
        self::assertNull($this->resolveWith($site, new PageArguments(5, '0', [], [], ['x' => '3', 'page' => '2'])));
    }

    #[Test]
    public function listenersCanSetOrRemoveTheRecord(): void
    {
        $this->listeners[] = static function (ResolveTrackedRecordEvent $event): void {
            $event->setRecord(new TrackedRecord('tx_shop_product', $event->pageId * 10));
        };
        self::assertEquals(new TrackedRecord('tx_shop_product', 50), $this->resolve([], [], []));

        $this->listeners = [static fn(ResolveTrackedRecordEvent $event) => $event->setRecord(null)];
        self::assertNull($this->resolve(['routeEnhancers' => ['News' => self::NEWS_ENHANCER]], [], ['tx_news_pi1' => ['news' => '42']]));
    }

    #[Test]
    public function signatureBindsPageTableAndUid(): void
    {
        $resolver = $this->resolver();
        $signature = $resolver->sign(5, new TrackedRecord('tx_news_domain_model_news', 42));

        self::assertSame(16, strlen($signature));
        self::assertEquals(new TrackedRecord('tx_news_domain_model_news', 42), $resolver->verify(5, 'tx_news_domain_model_news', 42, $signature));
        self::assertNull($resolver->verify(6, 'tx_news_domain_model_news', 42, $signature));
        self::assertNull($resolver->verify(5, 'tx_news_domain_model_news', 43, $signature));
        self::assertNull($resolver->verify(5, 'pages', 42, $signature));
        self::assertNull($resolver->verify(5, 'tx_news_domain_model_news', 42, ''));
    }

    private function resolve(array $configuration, array $settings, array $routeArguments): ?TrackedRecord
    {
        return $this->resolveWith($this->site($configuration, $settings), new PageArguments(5, '0', $routeArguments));
    }

    private function resolveWith(Site $site, PageArguments $routing): ?TrackedRecord
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('site', $site)
            ->withAttribute('routing', $routing);
        return $this->resolver()->resolve($request, 5);
    }

    private function resolver(): RecordResolver
    {
        $listeners = $this->listeners;
        $dispatcher = new class ($listeners) implements EventDispatcherInterface {
            public function __construct(private readonly array $listeners) {}

            public function dispatch(object $event): object
            {
                foreach ($this->listeners as $listener) {
                    $listener($event);
                }
                return $event;
            }
        };
        return new RecordResolver($dispatcher, new HashService());
    }

    private function site(array $configuration, array $settings): Site
    {
        return new Site('main', 1, $configuration + ['base' => 'https://example.com/', 'settings' => ['view_tracker' => $settings]]);
    }
}
