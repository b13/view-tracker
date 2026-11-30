<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\Templates;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageModuleHeaderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    #[Test]
    public function topRecordsAreListedBelowTheChart(): void
    {
        $html = $this->render([
            ['table' => 'tx_news_domain_model_news', 'uid' => 12, 'hits' => 40, 'title' => 'Spring <sale>', 'tableLabel' => 'News', 'deleted' => false],
            ['table' => 'tx_news_domain_model_news', 'uid' => 9, 'hits' => 3, 'title' => 'tx_news_domain_model_news:9', 'tableLabel' => 'News', 'deleted' => true],
        ]);

        self::assertStringContainsString('data-view-tracker="top-records"', $html);
        self::assertStringContainsString('Top records on this page', $html);
        self::assertStringContainsString('Spring &lt;sale&gt;', $html);
        self::assertStringContainsString('<td class="text-end">40</td>', $html);
        self::assertStringContainsString('[deleted] tx_news_domain_model_news:9', $html);
    }

    #[Test]
    public function pageWithoutRecordsShowsNoTopList(): void
    {
        self::assertStringNotContainsString('top-records', $this->render([]));
    }

    private function render(array $topRecords): string
    {
        $view = $this->get(ViewFactoryInterface::class)->create(new ViewFactoryData(
            templateRootPaths: ['EXT:view_tracker/Resources/Private/Templates/PageModule'],
        ));
        $view->assignMultiple(['dataSets' => [], 'topRecords' => $topRecords]);
        return $view->render('Header');
    }
}
