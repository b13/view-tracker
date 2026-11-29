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

/**
 * Finds the record a detail page shows, such as a news article, so that
 * the pixel can count it next to the page.
 *
 * The record comes from the arguments of the page's route, never from the
 * address the browser sends. Which arguments count is taken from the
 * route enhancers of the site (every argument mapped by a
 * PersistedAliasMapper with a table) and from the site setting
 * view_tracker.records. Pagination and other arguments never count.
 *
 * The pixel carries the record with a signature, so nobody can count
 * records that the website did not render.
 */
final class RecordResolver
{
    private const SIGNATURE_SECRET = 'b13-view-tracker-record';
    private const SIGNATURE_LENGTH = 16;
    private const TABLE_PATTERN = '/^[a-z0-9_]{1,64}$/';

    /** @var array<string, array<string, string>> argument path => table, per site */
    private array $argumentsPerSite = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly HashService $hashService,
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
     * @param array<string, string> $trackedArguments argument path => table
     */
    private function fromArguments(array $trackedArguments, PageArguments $routing): ?TrackedRecord
    {
        // Arguments resolved by a route enhancer come first; without an
        // enhancer, the argument is part of the cHash-protected query.
        foreach ([$routing->getRouteArguments(), $routing->getArguments()] as $arguments) {
            foreach ($trackedArguments as $path => $table) {
                $value = $arguments;
                foreach (explode('/', $path) as $key) {
                    $value = is_array($value) ? ($value[$key] ?? null) : null;
                }
                if (is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/', (string)$value) === 1) {
                    return new TrackedRecord($table, (int)$value);
                }
            }
        }
        return null;
    }

    /**
     * @return array<string, string> argument path => table
     */
    private function getTrackedArguments(Site $site): array
    {
        $identifier = $site->getIdentifier();
        if (isset($this->argumentsPerSite[$identifier])) {
            return $this->argumentsPerSite[$identifier];
        }
        $settings = $site->getSettings();
        $arguments = (bool)$settings->get('view_tracker.recordDetection', true)
            ? $this->detectFromRouteEnhancers($site->getConfiguration()['routeEnhancers'] ?? [])
            : [];
        // Read from the settings tree: a list without set definition is
        // flattened into one key per entry otherwise.
        $records = $settings->getAll()['view_tracker']['records'] ?? [];
        foreach (is_array($records) ? $records : [] as $entry) {
            // "table:argument/path", for example "tx_news_domain_model_news:tx_news_pi1/news"
            [$table, $path] = array_map('trim', explode(':', (string)$entry, 2)) + [1 => ''];
            if (preg_match(self::TABLE_PATTERN, $table) === 1 && $path !== '') {
                $arguments[trim($path, '/')] = $table;
            }
        }
        return $this->argumentsPerSite[$identifier] = $arguments;
    }

    /**
     * Every route argument that a PersistedAliasMapper maps to a table.
     *
     * @return array<string, string> argument path => table
     */
    private function detectFromRouteEnhancers(mixed $enhancers): array
    {
        $arguments = [];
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
            $mappings = [is_array($enhancer['_arguments'] ?? null) ? $enhancer['_arguments'] : []];
            foreach (is_array($enhancer['routes'] ?? null) ? $enhancer['routes'] : [] as $route) {
                $mappings[] = is_array($route['_arguments'] ?? null) ? $route['_arguments'] : [];
            }
            foreach ($mappings as $mapping) {
                foreach ($mapping as $placeholder => $argument) {
                    if (isset($tables[$placeholder]) && is_string($argument) && $argument !== '') {
                        $arguments[ltrim($namespace . '/' . $argument, '/')] = $tables[$placeholder];
                    }
                }
            }
            // A placeholder without an _arguments entry is the argument itself.
            foreach ($tables as $placeholder => $table) {
                $arguments[ltrim($namespace . '/' . $placeholder, '/')] ??= $table;
            }
        }
        return $arguments;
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
