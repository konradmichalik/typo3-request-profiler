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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Unit\Profiling\Section;

use KonradMichalik\Ttt\Http\Requests;
use KonradMichalik\Typo3RequestProfiler\Profiling\Section\{CacheSection, ProfileContext};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use TYPO3\CMS\Core\Cache\{CacheDataCollector, CacheEntry};
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * CacheSectionTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class CacheSectionTest extends TestCase
{
    #[Test]
    public function pageIsNoHitWhenItsCacheEntryWasQueuedDuringTheRequest(): void
    {
        $collector = new CacheDataCollector();
        $collector->enqueueCacheEntry(new CacheEntry('tsfe-page-cache', [], static function (): void {}));

        $result = (new CacheSection())->collect($this->context($collector));

        self::assertFalse($result['hit']);
        self::assertTrue($result['cacheable']);
    }

    #[Test]
    public function pageIsHitWhenNoPageCacheEntryWasQueued(): void
    {
        $collector = new CacheDataCollector();
        $collector->enqueueCacheEntry(new CacheEntry('other-cache', [], static function (): void {}));

        self::assertTrue((new CacheSection())->collect($this->context($collector))['hit']);
    }

    #[Test]
    public function pageIsHitWithoutCollectorAttribute(): void
    {
        self::assertTrue((new CacheSection())->collect($this->context(null))['hit']);
    }

    #[Test]
    public function uncacheablePageIsNoHitEvenWithoutQueuedEntry(): void
    {
        $instruction = new CacheInstruction();
        $instruction->disableCache('test');

        $result = (new CacheSection())->collect($this->context(new CacheDataCollector(), $instruction));

        self::assertFalse($result['hit']);
        self::assertFalse($result['cacheable']);
    }

    #[Test]
    public function failedRequestIsNoHit(): void
    {
        $result = (new CacheSection())->collect($this->context(new CacheDataCollector(), null, new RuntimeException('boom', 1700000000)));

        self::assertFalse($result['hit']);
    }

    private function context(?CacheDataCollector $collector, ?CacheInstruction $instruction = null, ?Throwable $exception = null): ProfileContext
    {
        $request = Requests::get('https://example.com/')->build();
        if (null !== $collector) {
            $request = $request->withAttribute('frontend.cache.collector', $collector);
        }
        if (null !== $instruction) {
            $request = $request->withAttribute('frontend.cache.instruction', $instruction);
        }

        return new ProfileContext($request, new Response(), 'tok', 1.0, $exception);
    }
}
