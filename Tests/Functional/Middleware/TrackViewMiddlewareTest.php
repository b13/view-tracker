<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\Middleware;

use B13\ViewTracker\Event\EnrichTrackingDataEvent;
use B13\ViewTracker\Middleware\TrackViewMiddleware;
use B13\ViewTracker\DTO\TrackedRecord;
use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Storage\DatabaseStorage;
use B13\ViewTracker\Service\RecordResolver;
use B13\ViewTracker\Service\StatisticsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TrackViewMiddlewareTest extends FunctionalTestCase
{
    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    /** @var list<callable(EnrichTrackingDataEvent): void> */
    private array $listeners = [];

    private bool $handlerCalled = false;

    private ?StatisticsService $statisticsService = null;

    #[Test]
    public function viewIsCountedAndPixelIsReturned(): void
    {
        $signature = $this->get(RecordResolver::class)->signPageType(12, 7);
        $response = $this->process($this->pixelRequest('/_b13vt?page=12&type=7&ts=' . $signature)
            ->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8'));

        self::assertFalse($this->handlerCalled);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringStartsWith("\x89PNG", (string)$response->getBody());

        $rows = $this->countedViews();
        self::assertCount(1, $rows);
        self::assertSame(12, (int)$rows[0]['page']);
        self::assertSame(7, (int)$rows[0]['pagetype']);
        self::assertSame('de-de', $rows[0]['language']);
        self::assertSame('', $rows[0]['referrer']);
        self::assertEqualsWithDelta(time(), (int)$rows[0]['timestamp'], 5);
    }

    #[Test]
    public function signedRecordIsCountedWithThePage(): void
    {
        $signature = $this->get(RecordResolver::class)->sign(12, new TrackedRecord('tx_news_domain_model_news', 34));

        $this->process($this->pixelRequest('/_b13vt?page=12&rt=tx_news_domain_model_news&ru=34&rs=' . $signature));

        $rows = $this->countedViews();
        self::assertSame('tx_news_domain_model_news', $rows[0]['record_table']);
        self::assertSame(34, (int)$rows[0]['record_uid']);
    }

    public static function unsignedRecordProvider(): \Generator
    {
        yield 'no signature' => ['&rt=tx_news_domain_model_news&ru=34'];
        yield 'wrong signature' => ['&rt=tx_news_domain_model_news&ru=34&rs=0123456789abcdef'];
        yield 'signature of another uid' => ['&rt=tx_news_domain_model_news&ru=35&rs=' . 'SIGN:34'];
        yield 'signature of another page' => ['&rt=tx_news_domain_model_news&ru=34&rs=' . 'SIGN13:34'];
        yield 'invalid table' => ['&rt=pages;DROP&ru=34&rs=0123456789abcdef'];
    }

    #[Test]
    #[DataProvider('unsignedRecordProvider')]
    public function recordWithoutValidSignatureCountsThePageOnly(string $query): void
    {
        $resolver = $this->get(RecordResolver::class);
        $query = (string)preg_replace_callback('/SIGN(\d*):(\d+)/', static fn(array $m): string => $resolver->sign((int)($m[1] ?: 12), new TrackedRecord('tx_news_domain_model_news', (int)$m[2])), $query);

        $this->process($this->pixelRequest('/_b13vt?page=12' . $query));

        $rows = $this->countedViews();
        self::assertCount(1, $rows, 'the view is counted, not dropped');
        self::assertSame(12, (int)$rows[0]['page']);
        self::assertSame('', $rows[0]['record_table']);
        self::assertSame(0, (int)$rows[0]['record_uid']);
    }

    public static function unsignedPageTypeProvider(): \Generator
    {
        yield 'no signature' => ['&type=7'];
        yield 'wrong signature' => ['&type=7&ts=0123456789abcdef'];
        yield 'signature of another type' => ['&type=8&ts=SIGN'];
        yield 'type out of range' => ['&type=99999999999&ts=SIGN'];
        yield 'type as array' => ['&type[]=7&ts=SIGN'];
    }

    #[Test]
    #[DataProvider('unsignedPageTypeProvider')]
    public function pageTypeWithoutValidSignatureCountsAsType0(string $query): void
    {
        $query = str_replace('SIGN', $this->get(RecordResolver::class)->signPageType(12, 7), $query);

        $this->process($this->pixelRequest('/_b13vt?page=12' . $query));

        $rows = $this->countedViews();
        self::assertCount(1, $rows);
        self::assertSame(0, (int)$rows[0]['pagetype']);
    }

    public static function invalidPageProvider(): \Generator
    {
        yield 'larger than the column' => ['/_b13vt?page=99999999999'];
        yield 'largest int plus one' => ['/_b13vt?page=2147483648'];
        yield 'negative' => ['/_b13vt?page=-5'];
        yield 'not a number' => ['/_b13vt?page=abc'];
        yield 'leading zero' => ['/_b13vt?page=012'];
        yield 'array' => ['/_b13vt?page[]=12'];
    }

    #[Test]
    #[DataProvider('invalidPageProvider')]
    public function invalidPageGetsThePixelButIsNotCounted(string $uri): void
    {
        $response = $this->process($this->pixelRequest($uri));

        self::assertFalse($this->handlerCalled);
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function largestPageIdIsCounted(): void
    {
        $this->process($this->pixelRequest('/_b13vt?page=2147483647'));

        self::assertSame(2147483647, (int)$this->countedViews()[0]['page']);
    }

    #[Test]
    public function recordParametersAsArraysCountThePageOnly(): void
    {
        $response = $this->process($this->pixelRequest('/_b13vt?page=12&rt[]=a&ru[]=1&rs[]=b'));

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        $rows = $this->countedViews();
        self::assertCount(1, $rows);
        self::assertSame('', $rows[0]['record_table']);
    }

    #[Test]
    public function failingStorageStillReturnsThePixel(): void
    {
        // As before the schema update: the storage cannot write.
        $this->statisticsService = new StatisticsService(new class ($this->getConnectionPool()) extends DatabaseStorage {
            public function addView(TrackingData $trackingData): void
            {
                throw new \RuntimeException('Table tx_view_tracker_count does not exist', 1764500001);
            }
        });

        $response = $this->process($this->pixelRequest('/_b13vt?page=12'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
    }

    public static function botUserAgentProvider(): \Generator
    {
        yield 'empty user agent' => [''];
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
        yield 'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'];
        yield 'Yahoo Slurp' => ['Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)'];
        yield 'generic crawler' => ['SomeCrawler/1.0'];
        yield 'spider' => ['Baiduspider/2.0'];
        yield 'AdSense' => ['Mediapartners-Google'];
        yield 'feed fetcher' => ['FeedFetcher-Google; (+http://www.google.com/feedfetcher.html)'];
        yield 'Lighthouse' => ['Mozilla/5.0 (Linux; Android 11) Chrome-Lighthouse'];
        yield 'headless Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'];
        yield 'curl' => ['curl/8.7.1'];
        yield 'Python requests' => ['python-requests/2.32.3'];
    }

    #[Test]
    #[DataProvider('botUserAgentProvider')]
    public function botsGetThePixelButAreNotCounted(string $userAgent): void
    {
        $response = $this->process($this->pixelRequest('/_b13vt?page=12')->withHeader('User-Agent', $userAgent));

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function viewsOfLoggedInEditorsAreNotCounted(): void
    {
        $response = $this->process($this->pixelRequest('/_b13vt?page=12')->withCookieParams(['be_typo_user' => 'abc']));

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function viewsOfEditorsWithAnotherCookieNameAreNotCounted(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['cookieName'] = ' editor_session ';

        $this->process($this->pixelRequest('/_b13vt?page=12')->withCookieParams(['editor_session' => 'abc']));

        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function viewsOfWorkspacePreviewLinksAreNotCounted(): void
    {
        $response = $this->process($this->pixelRequest('/_b13vt?page=12')->withCookieParams(['ADMCMD_prev' => 'abc']));

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    public static function passThroughProvider(): \Generator
    {
        yield 'other path' => ['/some/page?page=12'];
        yield 'endpoint without page' => ['/_b13vt'];
        yield 'endpoint with empty page' => ['/_b13vt?page='];
        yield 'old endpoint' => ['/_pixel?page=12'];
    }

    #[Test]
    #[DataProvider('passThroughProvider')]
    public function otherRequestsArePassedOn(string $uri): void
    {
        $this->process($this->pixelRequest($uri));

        self::assertTrue($this->handlerCalled);
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function requestsWithoutSiteArePassedOn(): void
    {
        $this->process($this->pixelRequest('/_b13vt?page=12')->withoutAttribute('site'));

        self::assertTrue($this->handlerCalled);
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function endpointFollowsSiteSetting(): void
    {
        $site = $this->site(['view_tracker' => ['endpoint' => '/_count']]);

        $this->process($this->pixelRequest('/_b13vt?page=12', $site));
        self::assertTrue($this->handlerCalled);
        self::assertSame([], $this->countedViews());

        $this->handlerCalled = false;
        $this->process($this->pixelRequest('/_count?page=12', $site));
        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());
    }

    #[Test]
    public function endpointLivesBelowThePathOfTheSiteBase(): void
    {
        $site = new Site('blog', 1, ['base' => 'https://example.com/blog/']);

        $this->process($this->pixelRequest('/blog/_b13vt?page=12', $site));
        // The plain path, for pages rendered before, where a route of the
        // site still leads there (the site attribute is set here by hand).
        $this->process($this->pixelRequest('/_b13vt?page=12', $site));

        self::assertFalse($this->handlerCalled);
        self::assertCount(2, $this->countedViews());
    }

    #[Test]
    public function endpointThatAlreadyNamesTheBasePathKeepsWorking(): void
    {
        $site = new Site('blog', 1, ['base' => 'https://example.com/blog/', 'settings' => ['view_tracker' => ['endpoint' => '/blog/_b13vt']]]);

        $this->process($this->pixelRequest('/blog/_b13vt?page=12', $site));
        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());

        $this->process($this->pixelRequest('/blog/blog/_b13vt?page=12', $site));
        self::assertTrue($this->handlerCalled);
    }

    #[Test]
    public function languageOnItsOwnHostWithAPathIsCounted(): void
    {
        $site = new Site('main', 1, ['base' => 'https://example.com/', 'languages' => [
            ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ['languageId' => 1, 'title' => 'Deutsch', 'base' => 'https://example.de/sub/', 'locale' => 'de_DE.UTF-8'],
        ]]);

        $this->process($this->pixelRequest('/sub/_b13vt?page=12', $site));
        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());

        // The start page of the language is never the endpoint.
        $site = new Site('main', 1, ['base' => 'https://example.com/', 'settings' => ['view_tracker' => ['endpoint' => '/sub']], 'languages' => [
            ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ['languageId' => 1, 'title' => 'Deutsch', 'base' => '/sub/', 'locale' => 'de_DE.UTF-8'],
        ]]);
        $this->process($this->pixelRequest('/sub/?page=12', $site));
        self::assertTrue($this->handlerCalled);
        self::assertCount(1, $this->countedViews());
    }

    #[Test]
    public function startPageOfALanguageOnAnotherHostDoesNotBlockTheEndpoint(): void
    {
        $site = new Site('main', 1, ['base' => 'https://example.com/', 'languages' => [
            ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ['languageId' => 1, 'title' => 'Other', 'base' => 'https://example.org/_b13vt/', 'locale' => 'de_DE.UTF-8'],
        ]]);

        $this->process($this->pixelRequest('/_b13vt?page=12', $site));

        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());
    }

    #[Test]
    public function endpointNamedLikeTheBasePathDoesNotTakeTheStartPage(): void
    {
        $site = new Site('blog', 1, ['base' => 'https://example.com/blog/', 'settings' => ['view_tracker' => ['endpoint' => '/blog']]]);

        $this->process($this->pixelRequest('/blog/?page=12', $site));
        $this->process($this->pixelRequest('/blog?page=12', $site));

        self::assertTrue($this->handlerCalled);
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function emptyEndpointSettingKeepsTheDefault(): void
    {
        $site = $this->site(['view_tracker' => ['endpoint' => '']]);

        $this->process($this->pixelRequest('/?page=12', $site));
        self::assertTrue($this->handlerCalled, 'the start page is not the endpoint');

        $this->handlerCalled = false;
        $this->process($this->pixelRequest('/_b13vt?page=12', $site));
        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());
    }

    #[Test]
    public function endpointSettingWithUnsafeCharactersKeepsTheDefault(): void
    {
        $site = $this->site(['view_tracker' => ['endpoint' => '/_b"onerror="x']]);

        $this->process($this->pixelRequest('/_b13vt?page=12', $site));

        self::assertFalse($this->handlerCalled);
        self::assertCount(1, $this->countedViews());
    }

    #[Test]
    public function endpointSettingWithPathCharactersIsCounted(): void
    {
        foreach (['/pv+1', '/a&b', '/stats//count', '/z%C3%A4hler'] as $endpoint) {
            $site = $this->site(['view_tracker' => ['endpoint' => $endpoint]]);
            $this->process($this->pixelRequest($endpoint . '?page=12', $site));
            self::assertFalse($this->handlerCalled, $endpoint);
        }

        self::assertCount(4, $this->countedViews());
    }

    #[Test]
    public function endpointWithTrailingSlashIsCounted(): void
    {
        $site = $this->site(['view_tracker' => ['endpoint' => '/track/']]);

        $this->process($this->pixelRequest('/track/?page=12', $site));
        $this->process($this->pixelRequest('/track?page=12', $site));

        self::assertFalse($this->handlerCalled);
        self::assertCount(2, $this->countedViews());
    }

    #[Test]
    public function failingListenerStillReturnsThePixel(): void
    {
        $this->listeners[] = static function (): void {
            throw new \RuntimeException('odd input', 1764500000);
        };

        $response = $this->process($this->pixelRequest('/_b13vt?page=12'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    #[Test]
    public function listenersCanAddData(): void
    {
        $this->listeners[] = static function (EnrichTrackingDataEvent $event): void {
            $event->trackingData->referrer = $event->request->getQueryParams()['ref'] ?? '';
            $event->trackingData->country = 'DE';
        };

        $this->process($this->pixelRequest('/_b13vt?page=12&ref=example.org'));

        $rows = $this->countedViews();
        self::assertCount(1, $rows);
        self::assertSame('example.org', $rows[0]['referrer']);
        self::assertSame('DE', $rows[0]['country']);
    }

    #[Test]
    public function listenersCanSkipTracking(): void
    {
        $this->listeners[] = static function (EnrichTrackingDataEvent $event): void {
            $event->trackingData->skipTracking = true;
        };

        $response = $this->process($this->pixelRequest('/_b13vt?page=12'));

        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame([], $this->countedViews());
    }

    public static function languageProvider(): \Generator
    {
        yield 'no header' => [null, ''];
        yield 'single language' => ['en', 'en'];
        yield 'region is lower-cased' => ['en-US,en;q=0.5', 'en-us'];
        yield 'quality of first entry is dropped' => ['fr-CH;q=0.9, fr;q=0.8', 'fr-ch'];
        yield 'wildcard' => ['*', ''];
        yield 'longest stored tag' => ['zh-Hant-TW', 'zh-hant-tw'];
        yield 'too long tag is dropped' => ['de-DE-x-very-long-private-use', ''];
        yield 'invalid characters are dropped' => ['<script>', ''];
    }

    #[Test]
    #[DataProvider('languageProvider')]
    public function primaryBrowserLanguageIsStored(?string $header, string $expected): void
    {
        $request = $this->pixelRequest('/_b13vt?page=12');
        if ($header !== null) {
            $request = $request->withHeader('Accept-Language', $header);
        }

        $this->process($request);

        $rows = $this->countedViews();
        self::assertCount(1, $rows);
        self::assertSame($expected, $rows[0]['language']);
    }

    private function process(ServerRequestInterface $request): ResponseInterface
    {
        $listeners = $this->listeners;
        $eventDispatcher = new class ($listeners) implements EventDispatcherInterface {
            public function __construct(private readonly array $listeners) {}

            public function dispatch(object $event): object
            {
                foreach ($this->listeners as $listener) {
                    $listener($event);
                }
                return $event;
            }
        };
        $handler = new class ($this->handlerCalled) implements RequestHandlerInterface {
            public function __construct(private bool &$called) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->called = true;
                return new HtmlResponse('page');
            }
        };
        $subject = new TrackViewMiddleware(
            $this->statisticsService ?? $this->get(StatisticsService::class),
            new NullLogger(),
            new StreamFactory(),
            new ResponseFactory(),
            $eventDispatcher,
            $this->get(RecordResolver::class),
        );
        return $subject->process($request, $handler);
    }

    private function pixelRequest(string $uri, ?Site $site = null): ServerRequestInterface
    {
        $request = new ServerRequest('https://example.com' . $uri, 'GET', 'php://input', ['User-Agent' => self::BROWSER]);
        parse_str((string)parse_url($uri, PHP_URL_QUERY), $queryParams);
        return $request
            ->withQueryParams($queryParams)
            ->withAttribute('site', $site ?? $this->site());
    }

    private function site(array $settings = []): Site
    {
        return new Site('main', 1, ['base' => 'https://example.com/', 'settings' => $settings]);
    }

    private function countedViews(): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('tx_view_tracker_count')
            ->select(['*'], 'tx_view_tracker_count')
            ->fetchAllAssociative();
    }
}
