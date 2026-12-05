<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\Service;

use B13\ViewTracker\Service\PageTranslations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageTranslationsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'News']);
        $connection->insert('pages', ['uid' => 2, 'pid' => 0, 'title' => 'Neuigkeiten', 'sys_language_uid' => 1, 'l10n_parent' => 1, 'hidden' => 1]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 0, 'title' => 'Nouvelles', 'sys_language_uid' => 2, 'l10n_parent' => 1, 'starttime' => time() + 86400]);
        // A draft of the German translation in a workspace.
        $connection->insert('pages', ['uid' => 4, 'pid' => 0, 'title' => 'Neuigkeiten (Entwurf)', 'sys_language_uid' => 1, 'l10n_parent' => 1, 't3ver_wsid' => 1, 't3ver_oid' => 2, 't3ver_state' => 0]);
        // A translation created in a workspace, not yet live.
        $connection->insert('pages', ['uid' => 5, 'pid' => 0, 'title' => 'Notizie', 'sys_language_uid' => 3, 'l10n_parent' => 1, 't3ver_wsid' => 1, 't3ver_state' => 1]);
        $connection->insert('pages', ['uid' => 6, 'pid' => 0, 'title' => 'Noticias', 'sys_language_uid' => 4, 'l10n_parent' => 1, 'deleted' => 1]);
    }

    #[Test]
    public function liveTranslationsCountEvenIfHiddenOrScheduled(): void
    {
        $pages = $this->get(PageTranslations::class)->getLivePages(1, $this->site()->getLanguages());

        self::assertSame([0 => 1, 1 => 2, 2 => 3], array_map(static fn(array $page): int => $page['pageId'], $pages));
        self::assertSame('Deutsch', $pages[1]['title']);
    }

    #[Test]
    public function onlyLanguagesOfTheEditorCount(): void
    {
        $backendUser = new BackendUserAuthentication();
        $backendUser->user = ['uid' => 7, 'admin' => 0];
        $backendUser->groupData['allowed_languages'] = '0,2';

        $pages = $this->get(PageTranslations::class)->getLivePages(1, $this->site()->getLanguages(), $backendUser);

        self::assertSame([0, 2], array_keys($pages));
    }

    private function site(): Site
    {
        return new Site('main', 1, [
            'base' => 'https://example.com/',
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
                ['languageId' => 1, 'title' => 'Deutsch', 'base' => '/de/', 'locale' => 'de_DE.UTF-8'],
                ['languageId' => 2, 'title' => 'Français', 'base' => '/fr/', 'locale' => 'fr_FR.UTF-8'],
                ['languageId' => 3, 'title' => 'Italiano', 'base' => '/it/', 'locale' => 'it_IT.UTF-8'],
                ['languageId' => 4, 'title' => 'Español', 'base' => '/es/', 'locale' => 'es_ES.UTF-8'],
            ],
        ]);
    }
}
