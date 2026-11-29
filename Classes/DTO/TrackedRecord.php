<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\DTO;

/**
 * A record shown on a detail page, such as a news article, identified by
 * its table and the uid in the default language.
 */
final readonly class TrackedRecord
{
    public function __construct(
        public string $table,
        public int $uid,
    ) {}
}
