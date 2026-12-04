<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_request_profiler" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3RequestProfiler\Profiling\Section;

use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

use function is_string;

/**
 * CacheSection.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CacheSection implements ProfileSection
{
    public function name(): string
    {
        return 'cache';
    }

    public function priority(): int
    {
        return 20;
    }

    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * @return array{hit: bool, cacheable: bool, disabled_reasons?: list<string>}
     */
    public function collect(ProfileContext $context): array
    {
        $cacheable = true;
        $reasons = [];
        $instruction = $context->request->getAttribute('frontend.cache.instruction');
        if ($instruction instanceof CacheInstruction) {
            $cacheable = $instruction->isCachingAllowed();
            // Why caching is disabled (no_cache, USER_INT cObj, …) — the #1 cause
            // of slow pages. Borrowed from EXT:adminpanel's GeneralInformation
            // module; getDisabledCacheReasons() exists on v13 and v14.
            $reasons = array_values(array_filter(
                $instruction->getDisabledCacheReasons(),
                is_string(...),
            ));
        }

        // A hit needs a cacheable page that was neither generated nor failed in
        // this request. Uncacheable pages never queue a page cache entry.
        $cache = [
            'hit' => $cacheable && null === $context->exception && !$this->isPageGenerated($context),
            'cacheable' => $cacheable,
        ];
        if ([] !== $reasons) {
            $cache['disabled_reasons'] = $reasons;
        }

        return $cache;
    }

    /**
     * The page cache write is deferred past the middleware stack, so the shared
     * collector already holds the entry once the page was generated. The
     * identifier is a core internal, identical on v13 and v14.
     */
    private function isPageGenerated(ProfileContext $context): bool
    {
        $collector = $context->request->getAttribute('frontend.cache.collector');
        if (!$collector instanceof CacheDataCollectorInterface) {
            return false;
        }

        foreach ($collector->getCacheEntries() as $entry) {
            if ('tsfe-page-cache' === $entry->identifier) {
                return true;
            }
        }

        return false;
    }
}
