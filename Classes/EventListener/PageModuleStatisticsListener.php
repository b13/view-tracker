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

use B13\ViewTracker\Configuration\ExtensionConfiguration;
use B13\ViewTracker\DTO\LastSevenDaysPeriod;
use B13\ViewTracker\DTO\LastThirtyDaysPeriod;
use B13\ViewTracker\DTO\LastTwelveMonthsPeriod;
use B13\ViewTracker\DTO\PeriodInterface;
use B13\ViewTracker\Security\PageModuleStatisticsVisibility;
use B13\ViewTracker\Service\PageTranslations;
use B13\ViewTracker\Service\StatisticsService;
use B13\ViewTracker\Service\TopRecordsProvider;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;
use TYPO3\CMS\Fluid\View\TemplatePaths;

#[AsEventListener(
    identifier: 'b13-view-tracker/page-module-statistics',
)]
final class PageModuleStatisticsListener
{
    private const MAX_PAGE_TYPES = 20;

    private readonly Locale $locale;

    public function __construct(
        private readonly PageRenderer $pageRenderer,
        private readonly StatisticsService $statisticsService,
        private readonly ViewFactoryInterface $viewFactory,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly Context $context,
        private readonly PageModuleStatisticsVisibility $visibility,
        private readonly TopRecordsProvider $topRecordsProvider,
        private readonly PageTranslations $pageTranslations,
    ) {
        $user = $GLOBALS['BE_USER'];
        if ($user->user['lang'] ?? false) {
            $this->locale = GeneralUtility::makeInstance(Locales::class)->createLocale($user->user['lang']);
        } else {
            $this->locale = new Locale();
        }
    }

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $user = $this->context->getAspect('backend.user');
        if (!$user instanceof UserAspect || !$this->visibility->isVisible($user, $event->getRequest()->getAttribute('site'))) {
            return;
        }

        $id = (int)($event->getRequest()->getQueryParams()['id'] ?? 0);
        if ($id > 0) {
            $pageRecord = BackendUtility::getRecord('pages', $id);
            if (!$pageRecord || $this->extensionConfiguration->isDoktypeExcluded($pageRecord)) {
                return;
            }

            $this->pageRenderer->loadJavaScriptModule('@b13/view-tracker/main.js');
            /** @var Site $site */
            $site = $event->getRequest()->getAttribute('site');
            // The Page module passes the translated page after a language
            // switch; the statistics always cover the page in all languages,
            // disabled ones included, as their views stay in the history.
            $defaultLanguagePageId = (int)($pageRecord['l10n_parent'] ?? 0) ?: $id;
            $languages = $this->pageTranslations->getLivePages($defaultLanguagePageId, $site->getAllLanguages(), $GLOBALS['BE_USER'] ?? null);
            // A page that exists only in a workspace, or only in languages
            // the editor may not see, has no statistics to show.
            if ($languages === []) {
                return;
            }

            $view = $this->viewFactory->create(new ViewFactoryData());
            if (!$view instanceof FluidViewAdapter) {
                return;
            }
            $templatePaths = new TemplatePaths();
            $templatePaths->setTemplateRootPaths(['EXT:view_tracker/Resources/Private/Templates/PageModule']);
            $view->getRenderingContext()->setTemplatePaths($templatePaths);

            $dataSets = [
                [
                    'label' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.total'),
                    'type' => 'percentage',
                    'data' => $this->getTotalViews($languages),
                ],
            ];
            $dataSets[] = [
                'label' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.last7days'),
                'type' => 'axis-mixed',
                'data' => $this->getViewsForPeriod($languages, new LastSevenDaysPeriod($this->locale)),
            ];
            $dataSets[] = [
                'label' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.last30days'),
                'type' => 'axis-mixed',
                'data' => $this->getViewsForPeriod($languages, new LastThirtyDaysPeriod($this->locale)),
            ];
            $dataSets[] = [
                'label' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.last12months'),
                'type' => 'axis-mixed',
                'data' => $this->getViewsForPeriod($languages, new LastTwelveMonthsPeriod($this->locale)),
            ];
            $dataSets[] = [
                'label' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.byPageType'),
                'type' => 'bar',
                'data' => $this->getViewsByPageType($languages),
            ];
            $view->assignMultiple([
                'dataSets' => $dataSets,
                'topRecords' => $this->topRecordsProvider->getTopRecords(array_values(array_column($languages, 'pageId'))),
            ]);

            $event->addHeaderContent($view->render('Header'));
        }
    }

    protected function getTotalViews(array $languages): array
    {
        $views = $this->statisticsService->getTotalViews(array_values(array_column($languages, 'pageId')));
        $labels = [];
        $dataset = [
            'name' => 'views',
            'values' => [],
        ];
        foreach ($languages as $language) {
            $count = $views[$language['pageId']] ?? 0;
            $labels[] = $language['title'] . ' (' . $count . ')';
            $dataset['values'][] = $count;
        }

        return [
            'labels' => $labels,
            'datasets' => [$dataset],
        ];
    }

    protected function getViewsForPeriod(array $languages, PeriodInterface $period): array
    {
        // Each bar runs from its date up to the date of the next one.
        $boundaries = [];
        foreach ($period->getPeriod() as $date) {
            $boundaries[] = $date;
        }
        $bars = count($boundaries);
        if ($bars > 0) {
            $boundaries[] = \DateTimeImmutable::createFromInterface($boundaries[$bars - 1])->add($period->getInterval());
        }
        $views = $this->statisticsService->getViewsPerPeriod(array_values(array_column($languages, 'pageId')), $boundaries);

        $dataSets = [];
        $totals = array_fill(0, $bars, 0);
        foreach ($languages as $id => $language) {
            $values = array_replace(array_fill(0, $bars, 0), $views[$language['pageId']] ?? []);
            foreach ($values as $i => $value) {
                $totals[$i] += $value;
            }
            $dataSets[$id] = [
                'name' => $language['title'] . ' (' . array_sum($values) . ')',
                'chartType' => 'bar',
                'values' => $values,
            ];
        }
        $dataSets['total'] = [
            'name' => LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.total') . ' (' . array_sum($totals) . ')',
            'chartType' => 'line',
            'values' => $totals,
        ];

        return [
            'labels' => $period->getLabels(),
            'datasets' => array_values($dataSets), // remove keys to force a JS array instead of an object
        ];
    }

    protected function getViewsByPageType(array $languages): array
    {
        $views = $this->statisticsService->getViewsPerPageType(array_values(array_column($languages, 'pageId')));
        // The page types this page was viewed with, the most viewed first,
        // capped so that the chart stays readable.
        $totals = [];
        foreach ($languages as $language) {
            foreach ($views[$language['pageId']] ?? [] as $pageType => $count) {
                $totals[$pageType] = ($totals[$pageType] ?? 0) + $count;
            }
        }
        arsort($totals);
        $pageTypes = array_slice(array_keys($totals), 0, self::MAX_PAGE_TYPES);
        sort($pageTypes);
        if ($pageTypes === []) {
            $pageTypes = [0];
        }

        $label = LocalizationUtility::translate('LLL:EXT:view_tracker/Resources/Private/Language/locallang_be.xlf:statistics.pageType');
        $labels = array_map(static fn(int $type): string => $label . ' ' . $type, $pageTypes);

        $dataSets = [];
        foreach ($languages as $language) {
            $values = array_map(static fn(int $type): int => $views[$language['pageId']][$type] ?? 0, $pageTypes);
            $dataSets[] = [
                'name' => $language['title'] . ' (' . array_sum($values) . ')',
                'values' => $values,
            ];
        }

        return [
            'labels' => $labels,
            'datasets' => $dataSets,
        ];
    }
}
