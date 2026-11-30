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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\SystemResource\Publishing\SystemResourcePublisherInterface;
use TYPO3\CMS\Core\SystemResource\SystemResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Renders the markup that requests the pixel for the current page: a small
 * script plus a plain pixel for browsers without JavaScript. Shared by the
 * ViewHelper and the site setting, so both count a page the same way.
 *
 * On a detail page the pixel names the record it shows, with a signature,
 * see RecordResolver. It never carries the path or slug of the page.
 */
final class PixelRenderer
{
    public const DEFAULT_ENDPOINT = '/_b13vt';
    private const SCRIPT_PATH = 'EXT:view_tracker/Resources/Public/JavaScript/b13vt.js';

    public function __construct(
        private readonly RecordResolver $recordResolver,
    ) {}

    public function render(ServerRequestInterface $request): string
    {
        $src = $this->getSource($request);
        return $src === '' ? '' : $this->renderSource($src, $request);
    }

    /**
     * The markup for a pixel URL from getSource(), so a caller that already
     * has the URL does not resolve the record a second time.
     */
    public function renderSource(string $src, ServerRequestInterface $request): string
    {
        $img = '<img src="' . $src . '" style="position: fixed; z-index: -1000;" alt="" role="presentation" width="1" height="1" loading="eager">';
        // The script adds the referring host name, which only the browser
        // knows. Without JavaScript the plain pixel is requested instead.
        return '<script src="' . htmlspecialchars($this->getScriptUri($request)) . '" data-src="' . $src . '" async></script>'
            . '<noscript>' . $img . '</noscript>';
    }

    /**
     * The pixel URL for the current page, HTML-encoded as it appears in the
     * markup. Empty if there is no page to count.
     */
    public function getSource(ServerRequestInterface $request): string
    {
        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$pageInformation instanceof PageInformation) {
            return '';
        }
        $pageRecord = $pageInformation->getPageRecord();
        $pageId = (int)($pageRecord['_LOCALIZED_UID'] ?? 0) ?: (int)($pageRecord['uid'] ?? 0);
        if (!$pageId) {
            return '';
        }
        $src = $this->getEndpoint($request) . '?page=' . $pageId;
        $type = $request->getAttribute('routing')?->getPageType();
        if ($type) {
            $src .= '&amp;type=' . (int)$type . '&amp;ts=' . $this->recordResolver->signPageType($pageId, (int)$type);
        }
        $record = $this->recordResolver->resolve($request, $pageId);
        if ($record !== null) {
            $src .= '&amp;rt=' . $record->table . '&amp;ru=' . $record->uid . '&amp;rs=' . $this->recordResolver->sign($pageId, $record);
        }
        return $src;
    }

    public function getEndpoint(ServerRequestInterface $request): string
    {
        $site = $request->getAttribute('site');
        return $site instanceof Site ? self::getEndpointPath($site) : self::DEFAULT_ENDPOINT;
    }

    /**
     * The path the pixel is requested from. A site whose base has a path,
     * such as /blog/, only gets requests below that path, so the endpoint
     * lives there too, unless the setting already names it with that path.
     */
    public static function getEndpointPath(Site $site): string
    {
        $endpoint = self::getConfiguredEndpoint($site);
        $base = rtrim($site->getBase()->getPath(), '/');
        if ($base === '' || ($endpoint !== $base && str_starts_with($endpoint . '/', $base . '/'))) {
            return $endpoint;
        }
        return $base . $endpoint;
    }

    /**
     * Every path the middleware counts on for this site: the endpoint, the
     * setting as it is (as pages rendered before the base path was added
     * request it), each with and without a trailing slash.
     *
     * @return list<string>
     */
    public static function getAcceptedEndpointPaths(Site $site): array
    {
        // The start page of the site is never the endpoint.
        $base = rtrim($site->getBase()->getPath(), '/');
        $startPage = [$base, $base . '/', '/'];
        $paths = [];
        foreach ([self::getEndpointPath($site), self::getConfiguredEndpoint($site)] as $path) {
            foreach ([$path, $path . '/'] as $candidate) {
                if (!in_array($candidate, $startPage, true)) {
                    $paths[] = $candidate;
                }
            }
        }
        return array_values(array_unique($paths));
    }

    private static function getConfiguredEndpoint(Site $site): string
    {
        $endpoint = trim((string)$site->getSettings()->get('view_tracker.endpoint', self::DEFAULT_ENDPOINT), '/ ');
        // An empty setting would turn the start page into the endpoint.
        return '/' . ($endpoint !== '' ? $endpoint : ltrim(self::DEFAULT_ENDPOINT, '/'));
    }

    /**
     * TYPO3 v14 deprecates getPublicResourceWebPath() in favor of the system
     * resource API, which v13 does not have yet. The v14 API adds a cache
     * busting parameter; on v13 the file time is appended by hand, as
     * browsers may keep JavaScript for a year.
     */
    private function getScriptUri(ServerRequestInterface $request): string
    {
        if (!interface_exists(SystemResourcePublisherInterface::class)) {
            $modified = @filemtime(GeneralUtility::getFileAbsFileName(self::SCRIPT_PATH));
            return PathUtility::getPublicResourceWebPath(self::SCRIPT_PATH) . ($modified ? '?' . $modified : '');
        }
        $resource = GeneralUtility::makeInstance(SystemResourceFactory::class)->createPublicResource(self::SCRIPT_PATH);
        return (string)GeneralUtility::makeInstance(SystemResourcePublisherInterface::class)->generateUri($resource, $request);
    }
}
