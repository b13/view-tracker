<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\ViewHelpers;

use B13\ViewTracker\Service\PixelRenderer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Adds the ViewHelper for adding a pixel to the current page.
 *   <html
 *     xmlns:f="http://typo3.org/ns/TYPO3/CMS/Fluid/ViewHelpers"
 *     xmlns:vt="http://typo3.org/ns/B13/ViewTracker/ViewHelpers"
 *     data-namespace-typo3-fluid="true"
 *   >
 *
 *   <f:if condition="!{settings.t3dnt}">
 *     <vt:pixel />
 *   </f:if>
 *
 * </html>
 */
final class PixelViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function render(): string
    {
        // Outside a frontend request, such as in a mail, there is no page
        // to count.
        if (!$this->renderingContext->hasAttribute(ServerRequestInterface::class)) {
            return '';
        }
        $request = $this->renderingContext->getAttribute(ServerRequestInterface::class);
        return GeneralUtility::makeInstance(PixelRenderer::class)->render($request);
    }
}
