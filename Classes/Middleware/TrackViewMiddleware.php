<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Middleware;

use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Event\EnrichTrackingDataEvent;
use B13\ViewTracker\Service\PixelRenderer;
use B13\ViewTracker\Service\RecordResolver;
use B13\ViewTracker\Service\StatisticsService;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class TrackViewMiddleware implements MiddlewareInterface
{
    public const PIXEL_PATH = 'EXT:view_tracker/Resources/Private/Image/pixel.png';
    /** Set by EXT:workspaces for a preview link, see WorkspacePreview. */
    private const WORKSPACE_PREVIEW_COOKIE = 'ADMCMD_prev';
    private const LANGUAGE_MAX_LENGTH = 10;
    private const ID_PATTERN = '/^[1-9][0-9]{0,9}$/';
    /** The largest value of the signed int(11) columns. */
    private const ID_MAX = 2147483647;

    public function __construct(
        protected StatisticsService $statisticsService,
        protected LoggerInterface $logger,
        protected StreamFactory $streamFactory,
        protected ResponseFactoryInterface $responseFactory,
        protected EventDispatcherInterface $eventDispatcher,
        protected RecordResolver $recordResolver,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            // No site context — nothing to track.
            return $handler->handle($request);
        }
        $query = $request->getQueryParams();
        // Also the paths pages cached by earlier versions request.
        if (!in_array($request->getUri()->getPath(), PixelRenderer::getAcceptedEndpointPaths($site, $request->getUri()->getHost()), true) || !($query['page'] ?? false)) {
            return $handler->handle($request);
        }
        // Editors and anyone viewing a workspace preview link: neither is a
        // visitor of the live page.
        $cookies = $request->getCookieParams();
        if (isset($cookies[BackendUserAuthentication::getCookieName()]) || isset($cookies[self::WORKSPACE_PREVIEW_COOKIE])) {
            return $this->pixelResponse();
        }
        // Everything below is client input: a value that does not fit is
        // not counted, it must never reach the database as it is.
        $pageId = $this->parseId($query['page']);
        if ($pageId === null) {
            return $this->pixelResponse();
        }
        $trackingData = new TrackingData($pageId, $this->parsePageType($pageId, $query));
        $trackingData->language = $this->parseLanguage($request->getHeaderLine('Accept-Language'));
        // A record without a valid signature was not rendered by the
        // website: the view counts for the page only.
        $record = $this->recordResolver->verify(
            $pageId,
            is_string($query['rt'] ?? null) ? $query['rt'] : '',
            $this->parseId($query['ru'] ?? null) ?? 0,
            is_string($query['rs'] ?? null) ? $query['rs'] : '',
        );
        if ($record !== null) {
            $trackingData->recordTable = $record->table;
            $trackingData->recordUid = $record->uid;
        }

        if ($this->isBot($request->getHeaderLine('User-Agent'))) {
            return $this->pixelResponse();
        }

        try {
            $this->eventDispatcher->dispatch(new EnrichTrackingDataEvent($trackingData, $request));
            if ($trackingData->skipTracking) {
                return $this->pixelResponse();
            }
            $this->statisticsService->addView($trackingData);
        } catch (\Throwable $e) {
            // A listener or a storage that fails, such as a table missing
            // before the schema update, must not turn every pixel into an
            // error page.
            // Class and code only: the message could quote client input,
            // which never goes to the log.
            $this->logger->warning('Page view could not be stored: {class} ({code})', ['class' => $e::class, 'code' => $e->getCode()]);
            return $this->pixelResponse();
        }

        // Never log request headers (Referer, User-Agent) or the client IP:
        // the extension promises not to persist anything beyond the counted fields.
        $this->logger->debug('Page view tracked', [
            'pageId' => $pageId,
            'pageType' => $trackingData->pageType,
        ]);

        return $this->pixelResponse();
    }

    /**
     * A positive integer that fits the database column, null otherwise.
     */
    private function parseId(mixed $value): ?int
    {
        if (!is_string($value) || preg_match(self::ID_PATTERN, $value) !== 1 || (int)$value > self::ID_MAX) {
            return null;
        }
        return (int)$value;
    }

    /**
     * The page type only counts with the signature the website rendered.
     * Otherwise anybody could invent page types, and every one of them
     * would show up in the statistics of the page.
     *
     * @param array<string, mixed> $query
     */
    private function parsePageType(int $pageId, array $query): int
    {
        $type = $this->parseId($query['type'] ?? null);
        $signature = $query['ts'] ?? null;
        if ($type === null || !is_string($signature) || !$this->recordResolver->verifyPageType($pageId, $type, $signature)) {
            return 0;
        }
        return $type;
    }


    /**
     * Simple bot detection — covers 95%+ of bot traffic.
     * For advanced UA parsing, install view-tracker-pro.
     */
    private function isBot(string $userAgent): bool
    {
        if ($userAgent === '') {
            return true;
        }
        $botPatterns = ['bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'fetcher', 'lighthouse', 'headless', 'curl/', 'wget/', 'python-requests', 'go-http-client', 'okhttp', 'preview'];
        $uaLower = strtolower($userAgent);
        foreach ($botPatterns as $pattern) {
            if (str_contains($uaLower, $pattern)) {
                return true;
            }
        }
        return false;
    }

    private function pixelResponse(): ResponseInterface
    {
        $file = GeneralUtility::getFileAbsFileName(self::PIXEL_PATH);
        return $this->responseFactory->createResponse()
            ->withBody($this->streamFactory->createStreamFromFile($file))
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('Expires', '0');
    }

    private function parseLanguage(string $acceptLanguage): string
    {
        if ($acceptLanguage === '') {
            return '';
        }
        $primary = strtok($acceptLanguage, ',');
        if ($primary === false) {
            return '';
        }
        $language = strtok(trim($primary), ';');
        if ($language === false) {
            return '';
        }
        $language = strtolower(trim($language));
        // The header is client input: keep only well-formed tags that fit
        // the column, an oversized value would fail the insert on strict
        // databases.
        if (strlen($language) > self::LANGUAGE_MAX_LENGTH || !preg_match('/^[a-z]{1,8}(-[a-z0-9]{1,8})*$/', $language)) {
            return '';
        }
        return $language;
    }
}
