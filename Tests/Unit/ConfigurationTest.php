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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Unit;

use Closure;
use KonradMichalik\Ttt\Attribute\{InApplicationContext, WithEnvVar, WithEnvironment};
use KonradMichalik\Typo3RequestProfiler\Configuration;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\Doctrine\ProfilingDriverMiddleware;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\Http\ProfilingHttpMiddleware;
use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\Log\ProfilingLogWriter;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use ReflectionFunction;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\{LogManager, Logger};
use TYPO3\CMS\Core\Utility\{ArrayUtility, GeneralUtility};

use function is_array;

/**
 * ConfigurationTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[WithEnvironment]
final class ConfigurationTest extends TestCase
{
    /**
     * @var array<mixed>
     */
    private array $backup = [];

    protected function setUp(): void
    {
        $existing = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        $this->backup = is_array($existing) ? $existing : [];
        $GLOBALS['TYPO3_CONF_VARS'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = $this->backup;
        GeneralUtility::purgeInstances();
    }

    #[Test]
    #[DataProvider('envFlagProvider')]
    public function isEnvFlagEnabledTreatsAnyNonEmptyNonZeroValueAsEnabled(WithEnvVar $envVar, bool $expected): void
    {
        self::assertSame($expected, Configuration::isEnvFlagEnabled('TYPO3_REQUEST_PROFILER_TEST_FLAG'));
    }

    /**
     * @return iterable<string, array{WithEnvVar, bool}>
     */
    public static function envFlagProvider(): iterable
    {
        yield 'unset' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TEST_FLAG', null), false];
        yield 'zero' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TEST_FLAG', '0'), false];
        yield 'empty' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TEST_FLAG', ''), false];
        yield 'one' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TEST_FLAG', '1'), true];
        yield 'truthy' => [new WithEnvVar('TYPO3_REQUEST_PROFILER_TEST_FLAG', 'yes'), true];
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_BUDGETS', null)]
    public function budgetsFileIsNullWhenTheVariableIsUnset(): void
    {
        self::assertNull(Configuration::budgetsFile());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_BUDGETS', '')]
    public function budgetsFileIsNullWhenTheVariableIsEmpty(): void
    {
        self::assertNull(Configuration::budgetsFile());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_BUDGETS', '/etc/ci/budgets.json')]
    public function budgetsFileKeepsAnAbsolutePath(): void
    {
        self::assertSame('/etc/ci/budgets.json', Configuration::budgetsFile());
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_BUDGETS', 'config/profiler-budgets.json')]
    public function budgetsFileResolvesARelativePathAgainstTheProjectPath(): void
    {
        self::assertSame(Environment::getProjectPath().'/config/profiler-budgets.json', Configuration::budgetsFile());
    }

    #[Test]
    #[InApplicationContext('Development')]
    public function isProfilingActiveIsTrueInDevelopmentContext(): void
    {
        self::assertTrue(Configuration::isProfilingActive());
    }

    #[Test]
    #[InApplicationContext('Production')]
    public function isProfilingActiveIsFalseOutsideDevelopmentWithoutForce(): void
    {
        self::assertFalse(Configuration::isProfilingActive());
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_FORCE', '1')]
    public function isProfilingActiveIsTrueOutsideDevelopmentWhenForced(): void
    {
        self::assertTrue(Configuration::isProfilingActive());
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_FORCE', 'true')]
    public function isProfilingActiveIsFalseOutsideDevelopmentWhenForceIsNotExactlyOne(): void
    {
        self::assertFalse(Configuration::isProfilingActive());
    }

    #[Test]
    #[InApplicationContext('Development')]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_FORCE', '1')]
    public function warnIfForcedOutsideDevelopmentDoesNothingInDevelopmentContext(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        GeneralUtility::setSingletonInstance(LogManager::class, $this->logManagerReturning($logger));

        Configuration::warnIfForcedOutsideDevelopment();
    }

    #[Test]
    #[InApplicationContext('Production')]
    public function warnIfForcedOutsideDevelopmentDoesNothingWhenNotForced(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        GeneralUtility::setSingletonInstance(LogManager::class, $this->logManagerReturning($logger));

        Configuration::warnIfForcedOutsideDevelopment();
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_FORCE', '1')]
    public function warnIfForcedOutsideDevelopmentLogsWarningWhenForcedInProduction(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(self::stringContains('TYPO3_REQUEST_PROFILER_FORCE'));
        GeneralUtility::setSingletonInstance(LogManager::class, $this->logManagerReturning($logger));

        Configuration::warnIfForcedOutsideDevelopment();
    }

    #[Test]
    public function registerProfilingDriverMiddlewareKeepsTheSlashedIdentifierIntact(): void
    {
        Configuration::registerProfilingDriverMiddleware();

        $middlewares = $this->confVarsValue(['DB', 'Connections', 'Default', 'driverMiddlewares']);

        self::assertArrayHasKey(Configuration::EXT_KEY.'/profiling', $middlewares);
        $entry = $middlewares[Configuration::EXT_KEY.'/profiling'];
        self::assertIsArray($entry);
        self::assertSame(ProfilingDriverMiddleware::class, $entry['target']);
    }

    #[Test]
    public function registerProfilingDriverMiddlewarePreservesExistingMiddlewares(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath(
            $this->backup,
            ['DB', 'Connections', 'Default', 'driverMiddlewares', 'vendor/existing'],
            ['target' => 'X'],
        );

        Configuration::registerProfilingDriverMiddleware();

        $middlewares = $this->confVarsValue(['DB', 'Connections', 'Default', 'driverMiddlewares']);

        self::assertArrayHasKey('vendor/existing', $middlewares);
        self::assertArrayHasKey(Configuration::EXT_KEY.'/profiling', $middlewares);
    }

    #[Test]
    public function registerProfilingLogWriterAddsWriterAtDebugLevel(): void
    {
        Configuration::registerProfilingLogWriter();

        $writers = $this->confVarsValue(['LOG', 'writerConfiguration', LogLevel::DEBUG]);

        self::assertArrayHasKey(ProfilingLogWriter::class, $writers);
    }

    #[Test]
    public function registerProfilingHttpMiddlewareRegistersTheCallableAtTheKnownKey(): void
    {
        Configuration::registerProfilingHttpMiddleware();

        $handlers = $this->confVarsValue(['HTTP', 'handler']);

        self::assertArrayHasKey(Configuration::EXT_KEY.'/profiling', $handlers);
        $registered = $handlers[Configuration::EXT_KEY.'/profiling'];

        // A first-class callable is a fresh Closure instance each time it is
        // created, so identity/value comparison against a second one made
        // here would never match; reflection is the correct way to assert
        // "this closure is ProfilingHttpMiddleware::wrap".
        self::assertInstanceOf(Closure::class, $registered);
        $reflection = new ReflectionFunction($registered);
        self::assertSame('wrap', $reflection->getName());
        self::assertSame(ProfilingHttpMiddleware::class, $reflection->getClosureScopeClass()?->getName());
    }

    #[Test]
    public function registerProfilingHttpMiddlewarePreservesExistingHandlers(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath(
            $this->backup,
            ['HTTP', 'handler', 'vendor/existing'],
            static fn (callable $handler): callable => $handler,
        );

        Configuration::registerProfilingHttpMiddleware();

        $handlers = $this->confVarsValue(['HTTP', 'handler']);

        self::assertArrayHasKey('vendor/existing', $handlers);
        self::assertArrayHasKey(Configuration::EXT_KEY.'/profiling', $handlers);
    }

    #[Test]
    public function registrationIsANoOpWhenConfVarsIsNotAnArray(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = 'not-an-array';

        Configuration::registerProfilingLogWriter();

        self::assertSame('not-an-array', $GLOBALS['TYPO3_CONF_VARS']);
    }

    private function logManagerReturning(Logger $logger): LogManager
    {
        $logManager = $this->createMock(LogManager::class);
        $logManager->method('getLogger')->willReturn($logger);

        return $logManager;
    }

    /**
     * @param list<string> $path
     *
     * @return array<mixed>
     */
    private function confVarsValue(array $path): array
    {
        $confVars = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        self::assertIsArray($confVars);

        $value = ArrayUtility::getValueByPath($confVars, $path);
        self::assertIsArray($value);

        return $value;
    }
}
