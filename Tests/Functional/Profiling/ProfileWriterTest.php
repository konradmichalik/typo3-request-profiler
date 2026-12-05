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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Functional\Profiling;

use ArrayIterator;
use KonradMichalik\Ttt\Assertion\JsonAssertions;
use KonradMichalik\Ttt\Attribute\WithEnvVar;
use KonradMichalik\Typo3RequestProfiler\Activation\ActivationMode;
use KonradMichalik\Typo3RequestProfiler\Profiling\Collector\{EventCollector, HttpCollector, LogCollector, QueryCollector};
use KonradMichalik\Typo3RequestProfiler\Profiling\ProfileWriter;
use KonradMichalik\Typo3RequestProfiler\Profiling\Section\{CacheSection, DuplicateQueriesSection, EventsSection, ExceptionSection, HttpSection, LogSection, MemorySection, PageSection, PhpSection, QueriesSection, SlowHttpSection, SlowQueriesSection, TimingSection};
use KonradMichalik\Typo3RequestProfiler\Profiling\Section\QueryAggregator;
use KonradMichalik\Typo3RequestProfiler\Tests\Functional\JsonArrayTrait;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\{Response, ServerRequest};
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

use function count;

/**
 * ProfileWriterTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ProfileWriterTest extends FunctionalTestCase
{
    use JsonArrayTrait;
    use JsonAssertions;

    protected bool $initializeDatabase = false;

    private ProfileWriter $subject;

    private QueryCollector $queryCollector;

    private LogCollector $logCollector;

    private HttpCollector $httpCollector;

    protected function setUp(): void
    {
        parent::setUp();

        $aggregator = new QueryAggregator();
        $this->subject = new ProfileWriter([
            new ExceptionSection(),
            new PageSection(),
            new CacheSection(),
            new TimingSection(),
            new MemorySection(),
            new PhpSection(),
            new QueriesSection($aggregator),
            new SlowQueriesSection($aggregator),
            new DuplicateQueriesSection($aggregator),
            new HttpSection(),
            new SlowHttpSection(),
            new LogSection(),
            new EventsSection(),
        ]);

        $this->queryCollector = new QueryCollector();
        $this->logCollector = new LogCollector();
        $this->httpCollector = new HttpCollector();
        GeneralUtility::setSingletonInstance(QueryCollector::class, $this->queryCollector);
        GeneralUtility::setSingletonInstance(LogCollector::class, $this->logCollector);
        GeneralUtility::setSingletonInstance(HttpCollector::class, $this->httpCollector);
        GeneralUtility::setSingletonInstance(EventCollector::class, new EventCollector());
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function writeCreatesCompactProfileAndFiltersInfrastructureQueries(): void
    {
        $pageInformation = new PageInformation();
        $pageInformation->setId(42);

        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.page.information', $pageInformation)
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->queryCollector->addQuery('SELECT title FROM pages WHERE uid = 1', 0.5);
        $this->queryCollector->addQuery('SELECT title FROM pages WHERE uid = 2', 0.5);
        $this->queryCollector->addQuery('SELECT DATABASE()', 0.1);
        $this->logCollector->record('warning', 'App.Service.Foo');
        $this->logCollector->record('warning', 'App.Service.Foo');

        $this->subject->write($request, new Response(), 'tok_main', 12.5, ActivationMode::Context);

        $profile = $this->readProfile('tok_main');
        self::assertJsonPath($profile, 'schemaVersion', ProfileWriter::SCHEMA_VERSION);
        self::assertJsonPath($profile, 'token', 'tok_main');
        self::assertJsonPath($profile, 'page.id', 42);
        self::assertJsonPath($profile, 'timing.total_ms', 12.5);
        // The SELECT DATABASE() infrastructure query is filtered out.
        self::assertJsonPath($profile, 'queries.count', 2);
        self::assertJsonPath($profile, 'cache.cacheable', true);
        self::assertCount(1, self::arrayAt($profile, 'duplicate_queries'));
        self::assertJsonPath($profile, 'duplicate_queries.0.count', 2);
        self::assertJsonPath($profile, 'duplicate_queries.0.sql', 'SELECT title FROM pages WHERE uid = ?');
        self::assertJsonHasPath($profile, 'memory.peak_mb');
        self::assertJsonHasPath($profile, 'memory.limit_mb');
        self::assertGreaterThan(0, self::arrayAt($profile, 'php')['included_files']);
        self::assertJsonPath($profile, 'log.count', 2);
        self::assertJsonPath($profile, 'log.by_level', ['warning' => 2]);
        self::assertJsonPath($profile, 'log.top_components.0.component', 'App.Service.Foo');
    }

    #[Test]
    public function writeAddsHttpAndSlowHttpSectionsWhenOutgoingCallsWereRecorded(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        // Query-value masking happens upstream in ProfilingHttpMiddleware, where
        // the PSR-7 UriInterface is still available; see ProfilingHttpMiddlewareTest.
        // The collector already holds the final, sanitised URL string here.
        $this->httpCollector->addRequest('GET', 'https://api.example.org/fast', 5.0, 200);
        $this->httpCollector->addRequest('GET', 'https://api.example.org/slow', 604.1, 200);
        $this->httpCollector->addRequest('GET', 'https://api.example.org/failed', 300.0, null);

        $this->subject->write($request, new Response(), 'tok_http', 1.0, ActivationMode::Context);

        $profile = $this->readProfile('tok_http');
        self::assertJsonPath($profile, 'http.count', 3);
        self::assertJsonPath($profile, 'http.total_ms', 909.1);
        self::assertJsonPath($profile, 'slow_http.0.url', 'https://api.example.org/slow');
        self::assertJsonPath($profile, 'slow_http.0.status', 200);
        self::assertArrayNotHasKey('status', self::arrayAt($profile, 'slow_http', 1));
    }

    #[Test]
    public function writeOmitsHttpSectionsWhenNoOutgoingCallsWereRecorded(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->subject->write($request, new Response(), 'tok_nohttp', 1.0, ActivationMode::Context);

        $profile = $this->readProfile('tok_nohttp');
        self::assertArrayNotHasKey('http', $profile);
        self::assertArrayNotHasKey('slow_http', $profile);
    }

    #[Test]
    public function writeAddsProvenanceMetadata(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->subject->write($request, new Response(), 'tok_meta', 1.0, ActivationMode::StateFile);

        $meta = self::arrayAt($this->readProfile('tok_meta'), 'meta');
        self::assertSame('stateFile', $meta['activationMode']);
        self::assertSame((string) Environment::getContext(), $meta['applicationContext']);
        self::assertSame((new Typo3Version())->getVersion(), $meta['typo3Version']);
        self::assertIsString($meta['extensionVersion']);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $meta['extensionVersion']);
    }

    #[Test]
    public function writeMasksQueryStringValuesInProfileUrl(): void
    {
        $request = (new ServerRequest('https://example.com/search?q=john%40example.com&page=2', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->subject->write($request, new Response(), 'tok_masked', 1.0, ActivationMode::Context);

        self::assertSame(
            'https://example.com/search?q=?&page=?',
            $this->readProfile('tok_masked')['url'],
        );
    }

    #[Test]
    public function writeKeepsSectionsInPriorityOrder(): void
    {
        $pageInformation = new PageInformation();
        $pageInformation->setId(1);

        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.page.information', $pageInformation)
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());
        $this->logCollector->record('notice', 'X');

        $this->subject->write($request, new Response(), 'tok_order', 1.0, ActivationMode::Context);

        self::assertSame(
            ['schemaVersion', 'token', 'time', 'method', 'url', 'status', 'meta', 'page', 'cache', 'timing', 'memory', 'php', 'queries', 'slow_queries', 'duplicate_queries', 'log'],
            array_keys($this->readProfile('tok_order')),
        );
    }

    #[Test]
    public function writeOmitsStatusAndAddsExceptionSectionWhenResponseIsNull(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());
        $exception = new RuntimeException('do not persist this message');
        $line = __LINE__ - 1;

        $this->subject->write($request, null, 'tok_exception', 5.0, ActivationMode::Context, $exception);

        $profile = $this->readProfile('tok_exception');
        self::assertArrayNotHasKey('status', $profile);
        self::assertJsonPath($profile, 'exception.class', RuntimeException::class);
        self::assertJsonPath($profile, 'exception.line', $line);
        self::assertArrayNotHasKey('message', self::arrayAt($profile, 'exception'));
    }

    #[Test]
    public function writeRecordsDisabledCacheReasonsForUncacheablePage(): void
    {
        $instruction = new CacheInstruction();
        $instruction->disableCache('no_cache parameter was given');

        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', $instruction);

        $this->subject->write($request, new Response(), 'tok_uncached', 5.0, ActivationMode::Context);

        $profile = $this->readProfile('tok_uncached');
        self::assertJsonPath($profile, 'cache.cacheable', false);
        self::assertJsonPath($profile, 'cache.hit', false);
        self::assertContains('no_cache parameter was given', self::arrayAt($profile, 'cache', 'disabled_reasons'));
    }

    #[Test]
    public function writeOmitsLogSectionWhenNoRecordsWereCollected(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->subject->write($request, new Response(), 'tok_nolog', 1.0, ActivationMode::Context);

        self::assertArrayNotHasKey('log', $this->readProfile('tok_nolog'));
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_KEEP', '3')]
    public function pruneRetainsOnlyTheConfiguredNumberOfProfiles(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'keep_'.$i, 1.0, ActivationMode::Context);
        }

        $files = glob(Environment::getVarPath().'/log/profiles/*.json') ?: [];
        self::assertLessThanOrEqual(3, count($files));
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_MAX_AGE_S', '60')]
    public function pruneRemovesProfilesOlderThanTheConfiguredMaxAge(): void
    {
        $directory = Environment::getVarPath().'/log/profiles';
        GeneralUtility::mkdir_deep($directory);
        $staleFile = $directory.'/stale.json';
        file_put_contents($staleFile, '{}');
        touch($staleFile, time() - 3600);

        $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'fresh', 1.0, ActivationMode::Context);

        self::assertFileDoesNotExist($staleFile);
        self::assertFileExists($directory.'/fresh.json');
    }

    #[Test]
    #[WithEnvVar('TYPO3_REQUEST_PROFILER_MAX_AGE_S', null)]
    public function pruneKeepsProfilesWhenMaxAgeIsNotConfigured(): void
    {
        $directory = Environment::getVarPath().'/log/profiles';
        GeneralUtility::mkdir_deep($directory);
        $oldFile = $directory.'/old.json';
        file_put_contents($oldFile, '{}');
        touch($oldFile, time() - 3600);

        $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'fresh2', 1.0, ActivationMode::Context);

        self::assertFileExists($oldFile);
    }

    #[Test]
    public function writeLeavesNoTemporaryFileBehind(): void
    {
        $request = (new ServerRequest('https://example.com/', 'GET'))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());

        $this->subject->write($request, new Response(), 'tok_atomic', 1.0, ActivationMode::Context);

        $directory = Environment::getVarPath().'/log/profiles';
        self::assertFileExists($directory.'/tok_atomic.json');
        self::assertSame([], glob($directory.'/*.tmp') ?: []);
    }

    #[Test]
    public function writeCleansUpTemporaryFileWhenRenameFails(): void
    {
        $directory = Environment::getVarPath().'/log/profiles';
        GeneralUtility::mkdir_deep($directory);
        // A directory occupying the target path makes the atomic rename fail.
        GeneralUtility::mkdir_deep($directory.'/tok_rename.json');

        $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'tok_rename', 1.0, ActivationMode::Context);

        self::assertFileDoesNotExist($directory.'/tok_rename.json.tmp');
    }

    #[Test]
    public function writeSkipsWhenTemporaryFileCannotBeWritten(): void
    {
        $directory = Environment::getVarPath().'/log/profiles';
        GeneralUtility::mkdir_deep($directory);
        // A directory at the temp path makes the temp write fail.
        GeneralUtility::mkdir_deep($directory.'/tok_temp.json.tmp');

        $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'tok_temp', 1.0, ActivationMode::Context);

        self::assertFileDoesNotExist($directory.'/tok_temp.json');
    }

    #[Test]
    public function writeAcceptsTraversableSections(): void
    {
        $writer = new ProfileWriter(new ArrayIterator([new TimingSection()]));

        $writer->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'tok_iter', 1.0, ActivationMode::Context);

        self::assertArrayHasKey('timing', $this->readProfile('tok_iter'));
    }

    #[Test]
    public function writeStoresTheProfileOnASingleLine(): void
    {
        $this->subject->write(new ServerRequest('https://example.com/', 'GET'), new Response(), 'tok_line', 1.0, ActivationMode::Context);

        $contents = (string) file_get_contents(Environment::getVarPath().'/log/profiles/tok_line.json');

        self::assertNotSame('', $contents);
        self::assertStringNotContainsString("\n", rtrim($contents));
        self::assertArrayHasKey('timing', $this->readProfile('tok_line'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function readProfile(string $token): array
    {
        $file = Environment::getVarPath().'/log/profiles/'.$token.'.json';
        self::assertFileExists($file);

        return self::decodeJson((string) file_get_contents($file));
    }
}
