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
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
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
    /**
     * Path segments of the characters that both browsers and TYPO3 leave
     * unencoded in a URL path, or percent-encoded ones. Not "." or "..",
     * not even encoded. An empty segment ("//") passes as it is.
     */
    private const ENDPOINT_SEGMENT_PATTERN = '#^(?:[A-Za-z0-9._~$&+,;=:@-]|%[0-9A-Fa-f]{2})*$#D';
    private const SCRIPT_PATH = 'EXT:view_tracker/Resources/Public/JavaScript/b13vt.js';

    public function __construct(
        private readonly RecordResolver $recordResolver,
        private readonly Context $context,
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
     * markup. Empty if there is no page to count, and in a workspace
     * preview: drafts never count as views of the live page.
     */
    public function getSource(ServerRequestInterface $request): string
    {
        if ((int)$this->context->getPropertyFromAspect('workspace', 'id', 0) !== 0) {
            return '';
        }
        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$pageInformation instanceof PageInformation) {
            return '';
        }
        $pageRecord = $pageInformation->getPageRecord();
        $pageId = (int)($pageRecord['_LOCALIZED_UID'] ?? 0) ?: (int)($pageRecord['uid'] ?? 0);
        if (!$pageId) {
            return '';
        }
        $src = htmlspecialchars($this->getEndpoint($request)) . '?page=' . $pageId;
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
        $language = $request->getAttribute('language');
        return $site instanceof Site
            ? self::getEndpointPath($site, $language instanceof SiteLanguage ? $language : null)
            : self::DEFAULT_ENDPOINT;
    }

    /**
     * The path the pixel is requested from. A site whose base has a path,
     * such as /blog/, only gets requests below that path, so the endpoint
     * lives there too, unless the setting already names it with that path.
     * A language on a host of its own takes the path of its own base.
     */
    public static function getEndpointPath(Site $site, ?SiteLanguage $language = null): string
    {
        $endpoint = self::getConfiguredEndpoint($site);
        $base = self::getBasePath($site, $language);
        if ($base === '' || ($endpoint !== $base && str_starts_with($endpoint . '/', $base . '/'))) {
            return $endpoint;
        }
        return $base . $endpoint;
    }

    /**
     * Every path the middleware counts on for this site: the endpoint of the
     * site and of each language, and the setting as it is (as pages rendered
     * by earlier versions request it, wherever such a request still reaches
     * the site), each with and without a trailing slash. The start page of the site or a language on the host
     * of the request never is.
     *
     * @return list<string>
     */
    public static function getAcceptedEndpointPaths(Site $site, string $host = ''): array
    {
        $startPages = ['/'];
        $candidates = [self::getEndpointPath($site), self::getConfiguredEndpoint($site)];
        foreach (array_merge([null], $site->getAllLanguages()) as $language) {
            $base = $language === null ? $site->getBase() : $language->getBase();
            // Only start pages on the host of the request, or without host.
            if ($host === '' || $base->getHost() === '' || strcasecmp($base->getHost(), $host) === 0) {
                $startPages[] = rtrim($base->getPath(), '/');
                $startPages[] = rtrim($base->getPath(), '/') . '/';
            }
            if ($language !== null) {
                $candidates[] = self::getEndpointPath($site, $language);
            }
        }
        $paths = [];
        foreach ($candidates as $path) {
            foreach ([$path, $path . '/'] as $candidate) {
                if (!in_array($candidate, $startPages, true)) {
                    $paths[] = $candidate;
                }
            }
        }
        return array_values(array_unique($paths));
    }

    private static function getBasePath(Site $site, ?SiteLanguage $language): string
    {
        $siteBase = $site->getBase();
        if ($language !== null) {
            $languageBase = $language->getBase();
            // A host or port of its own: the site base does not route there.
            if ($languageBase->getHost() !== '' && ($languageBase->getHost() !== $siteBase->getHost() || $languageBase->getPort() !== $siteBase->getPort())) {
                return rtrim($languageBase->getPath(), '/');
            }
        }
        return rtrim($siteBase->getPath(), '/');
    }

    private static function getConfiguredEndpoint(Site $site): string
    {
        $endpoint = trim((string)$site->getSettings()->get('view_tracker.endpoint', self::DEFAULT_ENDPOINT), "/ \t\n\r\0\x0B");
        // An empty setting would turn the start page into the endpoint. A
        // path with characters that the browser or TYPO3 encodes, such as a
        // space or "'", never matches the request path, and a dot segment
        // is resolved by the browser, so neither is used.
        if ($endpoint === '') {
            return self::DEFAULT_ENDPOINT;
        }
        foreach (explode('/', $endpoint) as $segment) {
            if (in_array(rawurldecode($segment), ['.', '..'], true) || preg_match(self::ENDPOINT_SEGMENT_PATTERN, $segment) !== 1) {
                return self::DEFAULT_ENDPOINT;
            }
        }
        return '/' . $endpoint;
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
