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

use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * A page in the languages of its site, for the statistics of the Page
 * module. Views are stored with the live page, so only live pages count:
 * hidden and scheduled translations keep their history, workspace versions
 * never take the place of the live page.
 */
final class PageTranslations
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @param SiteLanguage[] $languages
     * @param BackendUserAuthentication|null $backendUser only the languages this user may see, all without a user
     * @return array<int, array{title: string, pageId: int}> per language ID
     */
    public function getLivePages(int $pageId, array $languages, ?BackendUserAuthentication $backendUser = null): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $pagesByLanguage = $queryBuilder->select('sys_language_uid', 'uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, ParameterType::INTEGER)),
                    $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, ParameterType::INTEGER)),
                ),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchAllKeyValue();

        $pages = [];
        foreach ($languages as $language) {
            $languageId = $language->getLanguageId();
            if ($backendUser !== null && !$backendUser->checkLanguageAccess($languageId)) {
                continue;
            }
            $pageInLanguage = (int)($pagesByLanguage[$languageId] ?? 0);
            if ($pageInLanguage > 0) {
                $pages[$languageId] = ['title' => $language->getTitle(), 'pageId' => $pageInLanguage];
            }
        }
        return $pages;
    }
}
