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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Unit\Profiling\Instrumentation\Doctrine;

use KonradMichalik\Ttt\Attribute\WithEnvVar;
use KonradMichalik\Ttt\Traits\EnvVarSandbox;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\Doctrine\QueryOrigin;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * QueryOriginTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class QueryOriginTest extends TestCase
{
    use EnvVarSandbox;

    protected function setUp(): void
    {
        QueryOrigin::reset();
    }

    protected function tearDown(): void
    {
        QueryOrigin::reset();
    }

    #[Test]
    #[DataProvider('enabledFlagProvider')]
    public function isEnabledReflectsTheEnvironmentFlag(WithEnvVar $envVar, bool $expected): void
    {
        self::assertSame($expected, QueryOrigin::isEnabled());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '1')]
    public function isEnabledMemoizesTheFlagUntilReset(): void
    {
        self::assertTrue(QueryOrigin::isEnabled());

        // A later environment change is not observed until the memo is reset.
        $this->setEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '0');
        self::assertTrue(QueryOrigin::isEnabled());

        QueryOrigin::reset();
        self::assertFalse(QueryOrigin::isEnabled());
    }

    /**
     * @return iterable<string, array{WithEnvVar, bool}>
     */
    public static function enabledFlagProvider(): iterable
    {
        yield 'unset' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', null), false];
        yield 'zero' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '0'), false];
        yield 'empty' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', ''), false];
        yield 'one' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '1'), true];
        yield 'truthy' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', 'yes'), true];
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '0')]
    public function captureReturnsNullWhenDisabled(): void
    {
        self::assertNull(QueryOrigin::capture());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_TRACE', '1')]
    public function captureReturnsCallingMethodWhenEnabled(): void
    {
        $origin = QueryOrigin::capture();

        self::assertNotNull($origin);
        self::assertStringContainsString('QueryOriginTest', $origin);
        self::assertStringContainsString('captureReturnsCallingMethodWhenEnabled', $origin);
    }

    #[Test]
    public function locationReturnsNullWhenFrameHasNoFileOrLine(): void
    {
        $location = new ReflectionMethod(QueryOrigin::class, 'location');

        self::assertNull($location->invoke(null, ['line' => 5]));
    }
}
