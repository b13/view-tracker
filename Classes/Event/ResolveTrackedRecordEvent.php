<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Event;

use B13\ViewTracker\DTO\TrackedRecord;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Dispatched while the pixel of a page is rendered, with the record found
 * in the route arguments, or none. A listener can set the record for a
 * detail view that has no route argument, such as an Extbase action that
 * reads its record elsewhere, or remove it.
 *
 * Use the uid of the record in the default language.
 */
final class ResolveTrackedRecordEvent
{
    public function __construct(
        public readonly ServerRequestInterface $request,
        public readonly int $pageId,
        private ?TrackedRecord $record,
    ) {}

    public function getRecord(): ?TrackedRecord
    {
        return $this->record;
    }

    public function setRecord(?TrackedRecord $record): void
    {
        $this->record = $record;
    }
}
