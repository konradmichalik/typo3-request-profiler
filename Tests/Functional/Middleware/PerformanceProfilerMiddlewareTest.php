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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Functional\Middleware;

use KonradMichalik\Ttt\Attribute\WithEnvVar;
use KonradMichalik\Typo3RequestProfiler\Activation\{Duration, ProfilerActivation, ProfilerStateService};
use KonradMichalik\Typo3RequestProfiler\Middleware\PerformanceProfilerMiddleware;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\ProfilingEventDispatcher;
use KonradMichalik\Typo3RequestProfiler\Profiling\ProfileWriter;
use KonradMichalik\Typo3RequestProfiler\Profiling\Section\{EventsSection, ExceptionSection, ProfileContext, ProfileSection, TimingSection};
use KonradMichalik\Typo3RequestProfiler\Tests\Functional\{DevelopmentContextTrait, JsonArrayTrait};
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use stdClass;
use TYPO3\CMS\Core\Core\{Environment, RequestId};
use TYPO3\CMS\Core\Http\{Response, ServerRequest};
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * PerformanceProfilerMiddlewareTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PerformanceProfilerMiddlewareTest extends FunctionalTestCase
{
    use DevelopmentContextTrait;
    use JsonArrayTrait;

    protected bool $initializeDatabase = false;

    protected function tearDown(): void
    {
        (new ProfilerStateService())->deactivate();
        parent::tearDown();
    }

    #[Test]
    public function passesThroughAndWritesNoProfileOutsideDevelopmentContext(): void
    {
        // The functional test runs in the "Testing" context, so the dev guard
        // must short-circuit: the handler response is returned unchanged and no
        // profile file is created.
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([]), $this->activation());

        $response = $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->handler());

        self::assertSame(200, $response->getStatusCode());
        self::assertFileDoesNotExist(
            Environment::getVarPath().'/log/profiles/'.$requestId.'.json',
        );
    }

    #[Test]
    public function writesProfileInDevelopmentContext(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([new TimingSection()]), $this->activation());

        $this->inDevelopmentContext(function () use ($middleware): void {
            $response = $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->handler());

            self::assertSame(200, $response->getStatusCode());
        });

        self::assertFileExists(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function writesProfileWhenStateFileToggleIsActiveOutsideDevelopmentContext(): void
    {
        $requestId = new RequestId();
        $stateService = new ProfilerStateService();
        $stateService->activate(Duration::fromString('1m'));
        $middleware = new PerformanceProfilerMiddleware(
            $requestId,
            new ProfileWriter([new TimingSection()]),
            new ProfilerActivation($stateService, GeneralUtility::makeInstance(LogManager::class)),
        );

        $response = $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->handler());

        self::assertSame(200, $response->getStatusCode());
        self::assertFileExists(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_EVENTS', '1')]
    public function stateFileActivationOutsideDevelopmentContextRecordsEventsWhenEventsFlagIsSet(): void
    {
        $requestId = new RequestId();
        $stateService = new ProfilerStateService();
        $stateService->activate(Duration::fromString('1m'));
        $middleware = new PerformanceProfilerMiddleware(
            $requestId,
            new ProfileWriter([new TimingSection(), new EventsSection()]),
            new ProfilerActivation($stateService, GeneralUtility::makeInstance(LogManager::class)),
        );
        // Built after the flag is set, like the decorated core dispatcher in a fresh request.
        $dispatcher = new ProfilingEventDispatcher($this->get(EventDispatcherInterface::class));
        $handler = new class($dispatcher) implements RequestHandlerInterface {
            public function __construct(private readonly EventDispatcherInterface $dispatcher) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->dispatcher->dispatch(new stdClass());

                return new Response();
            }
        };

        $this->inApplicationContext('Production', static function () use ($middleware, $handler): void {
            $middleware->process(new ServerRequest('https://example.com/', 'GET'), $handler);
        });

        $file = Environment::getVarPath().'/log/profiles/'.$requestId.'.json';
        self::assertFileExists($file);
        $events = self::arrayAt(self::decodeJsonArray((string) file_get_contents($file)), 'events');
        self::assertSame(1, $events['count']);
        self::assertSame(stdClass::class, self::arrayAt($events, 'top', 0)['event']);
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_MIN_MS', '600000')]
    public function skipsProfilingWhenBelowMinimumDuration(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([new TimingSection()]), $this->activation());

        $this->inDevelopmentContext(function () use ($middleware): void {
            $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->handler());
        });

        self::assertFileDoesNotExist(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function headerTriggerAddsArtifactAndNoStoreHeadersAndWritesTheProfile(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([new TimingSection()]), $this->activation());
        $request = (new ServerRequest('https://example.com/', 'GET'))->withHeader('Typo3-Profiler', '1');

        $this->inDevelopmentContext(function () use ($middleware, $request, $requestId): void {
            $response = $middleware->process($request, $this->handler());

            self::assertSame((string) $requestId, $response->getHeaderLine('Typo3-Profiler-Artifact'));
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertFalse($response->hasHeader('Vary'));
        });

        self::assertFileExists(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_MIN_MS', '600000')]
    public function headerTriggerBypassesTheMinimumDurationSampling(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([new TimingSection()]), $this->activation());
        $request = (new ServerRequest('https://example.com/', 'GET'))->withHeader('Typo3-Profiler', '1');

        $this->inDevelopmentContext(function () use ($middleware, $request): void {
            $middleware->process($request, $this->handler());
        });

        self::assertFileExists(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function invalidHeaderTokenOutsideDevelopmentFailsSilentlyWithNoResponseMutation(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([]), $this->activation());
        $request = (new ServerRequest('https://example.com/', 'GET'))->withHeader('Typo3-Profiler', 'wrong-token');

        $response = $middleware->process($request, $this->handler());

        self::assertFalse($response->hasHeader('Typo3-Profiler-Artifact'));
        self::assertFalse($response->hasHeader('Cache-Control'));
        self::assertFileDoesNotExist(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function writesProfileAndRethrowsWhenHandlerThrows(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware(
            $requestId,
            new ProfileWriter([new TimingSection(), new ExceptionSection()]),
            $this->activation(),
        );

        $this->inDevelopmentContext(function () use ($middleware): void {
            try {
                $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->throwingHandler());
                self::fail('Expected exception was not thrown.');
            } catch (RuntimeException $exception) {
                self::assertSame('handler exploded', $exception->getMessage());
            }
        });

        $file = Environment::getVarPath().'/log/profiles/'.$requestId.'.json';
        self::assertFileExists($file);
        $profile = self::decodeJsonArray((string) file_get_contents($file));
        self::assertArrayNotHasKey('status', $profile);
        $exception = self::arrayAt($profile, 'exception');
        self::assertSame(RuntimeException::class, $exception['class']);
        self::assertArrayNotHasKey('message', $exception);
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_MIN_MS', '600000')]
    public function handlerExceptionBypassesTheMinimumDurationSampling(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([new TimingSection()]), $this->activation());

        $this->inDevelopmentContext(function () use ($middleware): void {
            try {
                $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->throwingHandler());
            } catch (RuntimeException) {
                // Expected; asserted on the artifact below.
            }
        });

        self::assertFileExists(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function handlerExceptionPropagatesUnchangedWhenProfileWritingAlsoThrows(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([$this->throwingSection()]), $this->activation());

        $this->inDevelopmentContext(function () use ($middleware): void {
            try {
                $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->throwingHandler());
                self::fail('Expected exception was not thrown.');
            } catch (RuntimeException $exception) {
                // The handler's exception must win, not the section's.
                self::assertSame('handler exploded', $exception->getMessage());
            }
        });

        self::assertFileDoesNotExist(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    #[Test]
    public function failsSafeAndReturnsResponseWhenProfileWritingThrows(): void
    {
        $requestId = new RequestId();
        $middleware = new PerformanceProfilerMiddleware($requestId, new ProfileWriter([$this->throwingSection()]), $this->activation());

        $this->inDevelopmentContext(function () use ($middleware): void {
            $response = $middleware->process(new ServerRequest('https://example.com/', 'GET'), $this->handler());

            self::assertSame(200, $response->getStatusCode());
        });

        self::assertFileDoesNotExist(Environment::getVarPath().'/log/profiles/'.$requestId.'.json');
    }

    private function activation(): ProfilerActivation
    {
        return new ProfilerActivation(new ProfilerStateService(), GeneralUtility::makeInstance(LogManager::class));
    }

    private function throwingSection(): ProfileSection
    {
        return new class implements ProfileSection {
            public function name(): string
            {
                return 'boom';
            }

            public function priority(): int
            {
                return 0;
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function collect(ProfileContext $context): ?array
            {
                throw new RuntimeException('boom', 1764849600);
            }
        };
    }

    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
    }

    private function throwingHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('handler exploded', 1764849601);
            }
        };
    }
}
