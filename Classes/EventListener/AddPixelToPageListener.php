<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\EventListener;

use B13\ViewTracker\Service\PixelRenderer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;

/**
 * Adds the pixel to every page of the page types named in the site setting
 * view_tracker.pageTypes, so that no template needs <vt:pixel />.
 *
 * The pixel goes into the cacheable content, so a page served from the page
 * cache carries it as well and stays cacheable.
 */
#[AsEventListener(
    identifier: 'b13-view-tracker/add-pixel-to-page',
)]
final readonly class AddPixelToPageListener
{
    public function __construct(
        private PixelRenderer $pixelRenderer,
    ) {}

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        // TYPO3 v14 hands over the content, v13 keeps it in the controller.
        if (method_exists($event, 'getContent')) {
            $event->setContent($this->addPixel($event->getContent(), $event->getRequest()));
            return;
        }
        $controller = $event->getController();
        $controller->content = $this->addPixel((string)$controller->content, $event->getRequest());
    }

    public function addPixel(string $content, ServerRequestInterface $request): string
    {
        if (!$this->isEnabledFor($request)) {
            return $content;
        }
        // Only HTML documents get the pixel. JSON, XML, and fragments for
        // AJAX requests have no closing body tag, or declare another
        // content type.
        $position = strripos($content, '</body>');
        if ($position === false || !$this->isHtml($request)) {
            return $content;
        }
        // A template that already renders <vt:pixel /> keeps its own pixel,
        // so a page is never counted twice. Only the pixel of this very page
        // counts: a link to the endpoint in the content is no pixel.
        $src = $this->pixelRenderer->getSource($request);
        if ($src === '' || str_contains($content, 'data-src="' . $src . '"')) {
            return $content;
        }
        return substr($content, 0, $position) . $this->pixelRenderer->renderSource($src, $request) . substr($content, $position);
    }

    /**
     * The content type is sent with the response, after this event, so it is
     * read from config.additionalHeaders. Without such a header the page is
     * delivered as HTML.
     */
    private function isHtml(ServerRequestInterface $request): bool
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        if (!$typoScript instanceof FrontendTypoScript) {
            return true;
        }
        try {
            $headers = $typoScript->getConfigArray()['additionalHeaders.'] ?? [];
        } catch (\RuntimeException) {
            return true;
        }
        if (!is_array($headers)) {
            return true;
        }
        ksort($headers);
        $contentType = null;
        foreach ($headers as $options) {
            $header = is_array($options) ? (string)($options['header'] ?? '') : '';
            [$name, $value] = array_pad(explode(':', $header, 2), 2, '');
            if (strcasecmp(trim($name), 'Content-Type') === 0) {
                $contentType = strtolower(trim(explode(';', $value)[0]));
            }
        }
        return $contentType === null || in_array($contentType, ['text/html', 'application/xhtml+xml'], true);
    }

    private function isEnabledFor(ServerRequestInterface $request): bool
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return false;
        }
        $pageTypes = trim((string)$site->getSettings()->get('view_tracker.pageTypes', ''));
        if ($pageTypes === '') {
            return false;
        }
        if ($pageTypes === '*') {
            return true;
        }
        $pageType = (string)($request->getAttribute('routing')?->getPageType() ?: '0');
        return in_array($pageType, array_map(trim(...), explode(',', $pageTypes)), true);
    }
}
