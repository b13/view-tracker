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

use B13\ViewTracker\DTO\TrackedRecord;
use B13\ViewTracker\Event\ResolveTrackedRecordEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;

/**
 * Finds the record a detail page shows, such as a news article, so that
 * the pixel can count it next to the page.
 *
 * The record comes from the arguments the page's route resolved. Which
 * arguments count is taken from the site setting view_tracker.records and
 * from the route enhancers of the site (every argument mapped by a
 * PersistedAliasMapper with a table). Pagination and other arguments never
 * count. An entry of view_tracker.records may also come from the query
 * string, but only if a valid cHash covers it: otherwise anybody could put
 * any record into the address, and the first such render would be cached
 * for the plain page.
 *
 * The pixel carries the record with a signature, so nobody can count
 * records that the website did not render.
 */
final class RecordResolver
{
    private const SIGNATURE_SECRET = 'b13-view-tracker-record';
    private const SIGNATURE_LENGTH = 16;
    private const TABLE_PATTERN = '/^[a-z0-9_]{1,64}$/';

    private const UID_PATTERN = '/^[1-9][0-9]{0,9}$/';

    /** The default of the setting view_tracker.records in the site set. */
    private const DEFAULT_RECORDS = ['tx_news_domain_model_news:tx_news_pi1/news'];

    /**
     * Per site: the configured arguments, and per route the detected
     * arguments in the order of the route path.
     *
     * @var array<string, array{configured: array<string, string>, routes: list<list<array{string, string}>>}>
     */
    private array $argumentsPerSite = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly HashService $hashService,
        private readonly CacheHashCalculator $cacheHashCalculator,
    ) {}

    public function resolve(ServerRequestInterface $request, int $pageId): ?TrackedRecord
    {
        $record = null;
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        if ($site instanceof Site && $routing instanceof PageArguments) {
            $record = $this->fromArguments($this->getTrackedArguments($site), $routing);
        }
        $event = new ResolveTrackedRecordEvent($request, $pageId, $record);
        $this->eventDispatcher->dispatch($event);
        $record = $event->getRecord();
        if ($record === null || $record->uid <= 0 || preg_match(self::TABLE_PATTERN, $record->table) !== 1) {
            return null;
        }
        return $record;
    }

    public function sign(int $pageId, TrackedRecord $record): string
    {
        return substr($this->hashService->hmac($pageId . '|' . $record->table . '|' . $record->uid, self::SIGNATURE_SECRET), 0, self::SIGNATURE_LENGTH);
    }

    /**
     * The signature of a page type other than 0, so that the pixel can only
     * count page types the website rendered.
     */
    public function signPageType(int $pageId, int $pageType): string
    {
        return substr($this->hashService->hmac('type|' . $pageId . '|' . $pageType, self::SIGNATURE_SECRET), 0, self::SIGNATURE_LENGTH);
    }

    public function verifyPageType(int $pageId, int $pageType, string $signature): bool
    {
        return strlen($signature) === self::SIGNATURE_LENGTH && hash_equals($this->signPageType($pageId, $pageType), $signature);
    }

    /**
     * The record of a pixel request, if its signature fits the page.
     */
    public function verify(int $pageId, string $table, int $uid, string $signature): ?TrackedRecord
    {
        if ($uid <= 0 || preg_match(self::TABLE_PATTERN, $table) !== 1 || strlen($signature) !== self::SIGNATURE_LENGTH) {
            return null;
        }
        $record = new TrackedRecord($table, $uid);
        return hash_equals($this->sign($pageId, $record), $signature) ? $record : null;
    }

    /**
     * @param array{configured: array<string, string>, routes: list<list<array{string, string}>>} $tracked
     */
    private function fromArguments(array $tracked, PageArguments $routing): ?TrackedRecord
    {
        // Only arguments a mapper resolved, such as a PersistedAliasMapper,
        // or that the enhancer declares static,
        // are part of the route as TYPO3 generated it. A route argument
        // without mapper is dynamic: it counts only with a valid cHash, as
        // a query argument does.
        $routeArguments = $routing->getStaticArguments();
        // A configured argument is the record the site owner named.
        foreach ($tracked['configured'] as $path => $table) {
            $uid = $this->getUid($routeArguments, $path);
            if ($uid !== null) {
                return new TrackedRecord($table, $uid);
            }
        }
        // Route arguments come from the one route that matched. That route
        // has the most mapped arguments filled; its last one in the route
        // path is the record of the detail page, as in /{category}/{article}.
        $record = null;
        $found = 0;
        foreach ($tracked['routes'] as $route) {
            $present = [];
            foreach ($route as [$path, $table]) {
                $uid = $this->getUid($routeArguments, $path);
                if ($uid !== null) {
                    $present[] = new TrackedRecord($table, $uid);
                }
            }
            if (count($present) > $found) {
                $found = count($present);
                $record = end($present);
            }
        }
        if ($record !== null) {
            return $record;
        }
        // Without a mapper, a configured argument is part of the query or a
        // dynamic route argument.
        foreach ($tracked['configured'] as $path => $table) {
            $uid = $this->getUid($routing->getDynamicArguments(), $path);
            if ($uid !== null && $this->isCoveredByCacheHash($routing, $path, $uid)) {
                return new TrackedRecord($table, $uid);
            }
        }
        return null;
    }

    private function getUid(array $arguments, string $path): ?int
    {
        $value = $arguments;
        foreach (explode('/', $path) as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }
        return is_scalar($value) && preg_match(self::UID_PATTERN, (string)$value) === 1 ? (int)$value : null;
    }

    /**
     * Whether the request carries a valid cHash that includes the argument,
     * calculated the same way as TYPO3's PageArgumentValidator.
     */
    private function isCoveredByCacheHash(PageArguments $routing, string $path, int $uid): bool
    {
        $cacheHash = $routing->getArguments()['cHash'] ?? '';
        if (!is_scalar($cacheHash) || (string)$cacheHash === '') {
            return false;
        }
        $parameters = $routing->getDynamicArguments();
        $parameters['id'] = $routing->getPageId();
        $relevant = $this->cacheHashCalculator->getRelevantParameters(HttpUtility::buildQueryString($parameters));
        $calculated = $this->cacheHashCalculator->calculateCacheHash($relevant);
        if (!hash_equals($calculated, (string)$cacheHash)) {
            $legacy = !empty($GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['fallbackToLegacyHash'])
                && method_exists($this->cacheHashCalculator, 'calculateLegacyCacheHash')
                ? $this->cacheHashCalculator->calculateLegacyCacheHash($relevant)
                : '';
            if ($legacy === '' || !hash_equals($legacy, (string)$cacheHash)) {
                return false;
            }
        }
        $segments = explode('/', $path);
        $name = array_shift($segments) . implode('', array_map(static fn(string $key): string => '[' . $key . ']', $segments));
        return (string)($relevant[$name] ?? '') === (string)$uid;
    }

    /**
     * @return array{configured: array<string, string>, routes: list<list<array{string, string}>>}
     */
    private function getTrackedArguments(Site $site): array
    {
        $identifier = $site->getIdentifier();
        if (isset($this->argumentsPerSite[$identifier])) {
            return $this->argumentsPerSite[$identifier];
        }
        $settings = $site->getSettings();
        $routes = (bool)$settings->get('view_tracker.recordDetection', true)
            ? $this->detectFromRouteEnhancers($site->getConfiguration()['routeEnhancers'] ?? [])
            : [];
        $configured = [];
        // Read from the settings tree: a list without set definition is
        // flattened into one key per entry otherwise. A site without the
        // site set gets the default of the set, like every other setting.
        $tree = $settings->getAll()['view_tracker'] ?? [];
        $records = is_array($tree) && array_key_exists('records', $tree) ? $tree['records'] : self::DEFAULT_RECORDS;
        foreach (is_array($records) ? $records : [] as $entry) {
            // "table:argument/path", for example "tx_news_domain_model_news:tx_news_pi1/news"
            [$table, $path] = array_map('trim', explode(':', (string)$entry, 2)) + [1 => ''];
            if (preg_match(self::TABLE_PATTERN, $table) === 1 && trim($path, '/') !== '') {
                $configured[trim($path, '/')] = $table;
            }
        }
        return $this->argumentsPerSite[$identifier] = ['configured' => $configured, 'routes' => $routes];
    }

    /**
     * Per route, every argument that a PersistedAliasMapper maps to a table,
     * in the order of the route path.
     *
     * @return list<list<array{string, string}>> per route: [argument path, table]
     */
    private function detectFromRouteEnhancers(mixed $enhancers): array
    {
        $routes = [];
        foreach (is_array($enhancers) ? $enhancers : [] as $enhancer) {
            if (!is_array($enhancer) || !is_array($enhancer['aspects'] ?? null)) {
                continue;
            }
            $tables = [];
            foreach ($enhancer['aspects'] as $placeholder => $aspect) {
                if (is_array($aspect) && ($aspect['type'] ?? '') === 'PersistedAliasMapper' && is_string($aspect['tableName'] ?? null)) {
                    $tables[(string)$placeholder] = $aspect['tableName'];
                }
            }
            if ($tables === []) {
                continue;
            }
            $namespace = $this->getNamespace($enhancer);
            $enhancerArguments = is_array($enhancer['_arguments'] ?? null) ? $enhancer['_arguments'] : [];
            $definitions = is_array($enhancer['routes'] ?? null) ? $enhancer['routes'] : [$enhancer];
            foreach ($definitions as $definition) {
                if (!is_array($definition)) {
                    continue;
                }
                $routeArguments = is_array($definition['_arguments'] ?? null) ? $definition['_arguments'] : [];
                // Without a route path, every mapped placeholder may occur.
                $placeholders = array_keys($tables);
                if (is_string($definition['routePath'] ?? null)) {
                    preg_match_all('/\{([^}?]+)\??\}/', $definition['routePath'], $matches);
                    $placeholders = $matches[1];
                }
                $route = [];
                foreach ($placeholders as $placeholder) {
                    if (!isset($tables[$placeholder])) {
                        continue;
                    }
                    $argument = $routeArguments[$placeholder] ?? $enhancerArguments[$placeholder] ?? $placeholder;
                    if (is_string($argument) && $argument !== '') {
                        $route[] = [ltrim($namespace . '/' . $argument, '/'), $tables[$placeholder]];
                    }
                }
                if ($route !== []) {
                    $routes[] = $route;
                }
            }
        }
        return $routes;
    }

    /**
     * The namespace of the arguments, as the route enhancers build it.
     */
    private function getNamespace(array $enhancer): string
    {
        if (is_string($enhancer['namespace'] ?? null) && $enhancer['namespace'] !== '') {
            return $enhancer['namespace'];
        }
        if (($enhancer['type'] ?? '') === 'Extbase' && is_string($enhancer['extension'] ?? null) && is_string($enhancer['plugin'] ?? null)) {
            $extension = str_replace(' ', '', ucwords(str_replace('_', ' ', $enhancer['extension'])));
            return 'tx_' . strtolower($extension . '_' . $enhancer['plugin']);
        }
        return '';
    }
}
