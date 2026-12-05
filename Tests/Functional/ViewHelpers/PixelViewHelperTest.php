<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "view_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ViewTracker\Tests\Functional\ViewHelpers;

use B13\ViewTracker\Service\PixelRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

final class PixelViewHelperTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/view-tracker'];

    #[Test]
    public function scriptCarriesThePixelUrlAndNoscriptFallback(): void
    {
        $output = $this->render(['uid' => 12], '0');

        self::assertMatchesRegularExpression(
            '#^<script src="[^"]*b13vt\.js[^"]*" data-src="/_b13vt\?page=12" async></script>'
            . '<noscript><img src="/_b13vt\?page=12" [^>]+></noscript>$#',
            $output
        );
    }

    #[Test]
    public function scriptUrlChangesWithTheScript(): void
    {
        // Browsers keep JavaScript for a long time; without a version in
        // the URL a changed script would not reach visitors.
        self::assertMatchesRegularExpression('#src="[^"]*b13vt\.js\?[^"]+"#', $this->render(['uid' => 12], '0'));
    }

    #[Test]
    public function localizedPageIdAndPageTypeAreUsed(): void
    {
        $output = $this->render(['uid' => 12, '_LOCALIZED_UID' => 34], '7');

        self::assertStringContainsString('data-src="/_b13vt?page=34&amp;type=7&amp;ts=', $output);
        self::assertStringContainsString('<img src="/_b13vt?page=34&amp;type=7&amp;ts=', $output);
    }

    #[Test]
    public function endpointFollowsSiteSetting(): void
    {
        $output = $this->render(['uid' => 12], '0', ['view_tracker' => ['endpoint' => '/_count']]);

        self::assertStringContainsString('data-src="/_count?page=12"', $output);
    }

    public static function unsafeEndpointProvider(): \Generator
    {
        yield 'double quote' => ['/_b"onerror="alert(1)'];
        yield 'angle bracket' => ['/_b<script>'];
        yield 'space' => ['/my count'];
        yield 'umlaut' => ['/zähler'];
        yield 'dot segment' => ['/../_count'];
        yield 'encoded dot segment' => ['/%2e%2E/_count'];
        yield 'encoded single dot' => ['%2e'];
        yield 'apostrophe' => ["/a'b"];
        yield 'parenthesis' => ['/a(b)'];
        yield 'newline inside' => ["/a\n/b"];
        yield 'newline at the end of a segment' => ["/a\n/b/"];
        yield 'query' => ['/_count?x=1'];
    }

    #[Test]
    #[DataProvider('unsafeEndpointProvider')]
    public function endpointSettingWithUnsafeCharactersKeepsTheDefault(string $endpoint): void
    {
        $output = $this->render(['uid' => 12], '0', ['view_tracker' => ['endpoint' => $endpoint]]);

        self::assertStringContainsString('data-src="/_b13vt?page=12"', $output);
    }

    public static function pathEndpointProvider(): \Generator
    {
        yield 'nested path' => ['/stats/v1.count', '/stats/v1.count'];
        yield 'plus and colon' => ['/pv+1:x', '/pv+1:x'];
        yield 'percent-encoded' => ['/z%C3%A4hler', '/z%C3%A4hler'];
        yield 'ampersand, escaped' => ['/a&b', '/a&amp;b'];
        yield 'empty segment' => ['/stats//count', '/stats//count'];
        yield 'trailing newline, as from a YAML block' => ["/count\n", '/count'];
    }

    #[Test]
    #[DataProvider('pathEndpointProvider')]
    public function endpointSettingWithPathCharactersIsUsed(string $endpoint, string $expected): void
    {
        $output = $this->render(['uid' => 12], '0', ['view_tracker' => ['endpoint' => $endpoint]]);

        self::assertStringContainsString('data-src="' . $expected . '?page=12"', $output);
        self::assertStringContainsString('<img src="' . $expected . '?page=12"', $output);
    }

    #[Test]
    public function nothingIsRenderedInAWorkspacePreview(): void
    {
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));

        self::assertSame('', $this->render(['uid' => 12], '0'));
    }

    #[Test]
    public function endpointLivesBelowThePathOfTheSiteBase(): void
    {
        $output = $this->render(['uid' => 12], '0', [], 'https://example.com/blog/');

        self::assertStringContainsString('data-src="/blog/_b13vt?page=12"', $output);
    }

    #[Test]
    public function languageOnItsOwnHostUsesThePathOfItsBase(): void
    {
        $output = $this->renderInLanguage('https://example.de/sub/');

        self::assertStringContainsString('data-src="/sub/_b13vt?page=12"', $output);
        self::assertStringContainsString('data-src="/_b13vt?page=12"', $this->renderInLanguage('/de/'));
    }

    private function renderInLanguage(string $languageBase): string
    {
        $site = new Site('main', 1, ['base' => 'https://example.com/', 'languages' => [
            ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ['languageId' => 1, 'title' => 'Deutsch', 'base' => $languageBase, 'locale' => 'de_DE.UTF-8'],
        ]]);
        $pageInformation = new PageInformation();
        $pageInformation->setPageRecord(['uid' => 12]);
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('frontend.page.information', $pageInformation)
            ->withAttribute('routing', new PageArguments(12, '0', []))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getLanguageById(1))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        return $this->get(PixelRenderer::class)->render($request);
    }

    #[Test]
    public function nothingIsRenderedWithoutRequest(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource(
            '<html xmlns:vt="http://typo3.org/ns/B13/ViewTracker/ViewHelpers" data-namespace-typo3-fluid="true"><vt:pixel /></html>'
        );

        self::assertSame('', trim((new TemplateView($context))->render()));
    }

    #[Test]
    public function nothingIsRenderedWithoutPage(): void
    {
        self::assertSame('', $this->render(['uid' => 0], '0'));
    }

    private function render(array $pageRecord, string $pageType, array $settings = [], string $base = 'https://example.com/'): string
    {
        $pageInformation = new PageInformation();
        $pageInformation->setPageRecord($pageRecord);
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('frontend.page.information', $pageInformation)
            ->withAttribute('routing', new PageArguments((int)$pageRecord['uid'], $pageType, []))
            ->withAttribute('site', new Site('main', 1, ['base' => $base, 'settings' => $settings]))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->setAttribute(ServerRequestInterface::class, $request);
        $context->getTemplatePaths()->setTemplateSource(
            '<html xmlns:vt="http://typo3.org/ns/B13/ViewTracker/ViewHelpers" data-namespace-typo3-fluid="true"><vt:pixel /></html>'
        );
        return trim((new TemplateView($context))->render());
    }
}
