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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Unit\Activation;

use KonradMichalik\Ttt\Attribute\{InApplicationContext, WithEnvVar, WithEnvironment};
use KonradMichalik\Typo3RequestProfiler\Activation\{ProfilerActivation, ProfilerStateService};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\{LogManager, Logger};
use TYPO3\CMS\Core\Utility\GeneralUtility;

use function str_repeat;

/**
 * ProfilerActivationTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[WithEnvironment]
final class ProfilerActivationTest extends TestCase
{
    private const SECRET_ENV_VAR = 'TYPO3_REQUEST_PROFILER_SECRET';
    private const MINIMUM_LENGTH_SECRET = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const VALID_SECRET = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const WEAK_SECRET = 'weak-secret-value';

    private LogManager&MockObject $logManager;

    protected function setUp(): void
    {
        $this->logManager = $this->createMock(LogManager::class);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, self::MINIMUM_LENGTH_SECRET)]
    public function headerTriggerIsActiveWithASecretOfExactlyTheMinimumLength(): void
    {
        self::assertTrue($this->subject()->isHeaderTriggered($this->request(self::MINIMUM_LENGTH_SECRET)));
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[DataProvider('tooShortSecretLengthProvider')]
    public function headerTriggerIsInactiveWithASecretBelowTheMinimumLength(WithEnvVar $secretVar): void
    {
        $this->expectLogManagerReturning($this->createMock(Logger::class));

        self::assertFalse($this->subject()->isHeaderTriggered($this->request($secretVar->value)));
    }

    /**
     * @return iterable<string, array{WithEnvVar}>
     */
    public static function tooShortSecretLengthProvider(): iterable
    {
        yield 'one character' => [new WithEnvVar(self::SECRET_ENV_VAR, str_repeat('a', 1))];
        yield 'eighteen characters' => [new WithEnvVar(self::SECRET_ENV_VAR, str_repeat('a', 18))];
        yield 'one below the minimum' => [new WithEnvVar(self::SECRET_ENV_VAR, str_repeat('a', 31))];
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, self::WEAK_SECRET)]
    public function weakSecretWarningNamesTheRequirementButNeverTheSecret(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(self::logicalAnd(
                self::stringContains(self::SECRET_ENV_VAR),
                self::stringContains('32'),
                self::logicalNot(self::stringContains(self::WEAK_SECRET)),
            ));
        $this->expectLogManagerReturning($logger);

        $this->subject()->isHeaderTriggered($this->request(self::WEAK_SECRET));
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, 'short')]
    public function weakSecretWarningIsLoggedOnlyOncePerInstance(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())->method('warning');
        $this->expectLogManagerReturning($logger);

        $subject = $this->subject();
        $subject->isHeaderTriggered($this->request('short'));
        $subject->isHeaderTriggered($this->request('short'));
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, 'short')]
    public function noWarningIsLoggedWithoutAHeader(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        $this->expectLogManagerReturning($logger);

        $this->subject()->isHeaderTriggered($this->request());
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, null)]
    public function noWarningIsLoggedForAnUnsetSecret(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        $this->expectLogManagerReturning($logger);

        $this->subject()->isHeaderTriggered($this->request('anything'));
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithEnvVar(self::SECRET_ENV_VAR, self::VALID_SECRET)]
    public function noWarningIsLoggedForAValidSecret(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        $this->expectLogManagerReturning($logger);

        $this->subject()->isHeaderTriggered($this->request(self::VALID_SECRET));
    }

    #[Test]
    #[InApplicationContext('Development')]
    #[WithEnvVar(self::SECRET_ENV_VAR, 'short')]
    public function developmentIgnoresTheSecretAndNeverWarns(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('warning');
        $this->expectLogManagerReturning($logger);

        self::assertTrue($this->subject()->isHeaderTriggered($this->request('1')));
    }

    private function subject(): ProfilerActivation
    {
        return new ProfilerActivation(new ProfilerStateService(), $this->logManager);
    }

    private function request(?string $headerValue = null): ServerRequest
    {
        $request = new ServerRequest('https://example.com/', 'GET');

        return null === $headerValue ? $request : $request->withHeader('Typo3-Profiler', $headerValue);
    }

    private function expectLogManagerReturning(Logger $logger): void
    {
        $this->logManager->method('getLogger')->willReturn($logger);
    }
}
