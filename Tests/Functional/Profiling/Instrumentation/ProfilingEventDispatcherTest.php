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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Functional\Profiling\Instrumentation;

use KonradMichalik\Ttt\Attribute\WithEnvVar;
use KonradMichalik\Typo3RequestProfiler\Profiling\Collector\EventCollector;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\ProfilingEventDispatcher;
use KonradMichalik\Typo3RequestProfiler\Tests\Functional\DevelopmentContextTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use stdClass;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * ProfilingEventDispatcherTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ProfilingEventDispatcherTest extends FunctionalTestCase
{
    use DevelopmentContextTrait;

    protected bool $initializeDatabase = false;

    private EventCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collector = new EventCollector();
        GeneralUtility::setSingletonInstance(EventCollector::class, $this->collector);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_EVENTS', '1')]
    public function recordsTimingAndDelegatesWhenEnabled(): void
    {
        $event = new stdClass();
        $inner = $this->innerReturning($event);

        $this->inDevelopmentContext(static function () use ($inner, $event): void {
            $result = (new ProfilingEventDispatcher($inner))->dispatch($event);

            self::assertSame($event, $result);
        });

        self::assertSame(1, $this->collector->getGroups()[stdClass::class]['count']);
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_EVENTS', '0')]
    public function passesThroughWithoutRecordingWhenFlagDisabled(): void
    {
        $event = new stdClass();
        $inner = $this->innerReturning($event);

        $this->inDevelopmentContext(static function () use ($inner, $event): void {
            $result = (new ProfilingEventDispatcher($inner))->dispatch($event);

            self::assertSame($event, $result);
        });

        self::assertSame([], $this->collector->getGroups());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_EVENTS', '1')]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_FORCE', null)]
    public function recordsOutsideDevelopmentWithEventsFlagAlone(): void
    {
        $event = new stdClass();
        $inner = $this->innerReturning($event);

        $this->inApplicationContext('Production', static function () use ($inner, $event): void {
            (new ProfilingEventDispatcher($inner))->dispatch($event);
        });

        self::assertSame(1, $this->collector->getGroups()[stdClass::class]['count']);
    }

    private function innerReturning(object $event): EventDispatcherInterface
    {
        return new class($event) implements EventDispatcherInterface {
            public function __construct(private readonly object $event) {}

            public function dispatch(object $event): object
            {
                return $this->event;
            }
        };
    }
}
