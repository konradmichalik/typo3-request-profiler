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

namespace KonradMichalik\Typo3RequestProfiler\Profiling;

use KonradMichalik\Typo3RequestProfiler\Activation\ActivationMode;
use KonradMichalik\Typo3RequestProfiler\Profiling\Section\{ProfileContext, ProfileSection};
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Throwable;
use Traversable;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;

use function array_slice;
use function count;
use function dirname;
use function iterator_to_array;

/**
 * ProfileWriter.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ProfileWriter
{
    /**
     * Schema version of the written profile artifact. Increment whenever
     * top-level field or section names/shapes change in a breaking way.
     */
    public const SCHEMA_VERSION = 1;

    private const DEFAULT_MAX_PROFILES = 50;

    /**
     * @param iterable<ProfileSection> $sections
     */
    public function __construct(
        private iterable $sections,
        private readonly Context $context = new Context(),
    ) {}

    /**
     * The single source of truth for where profiles live: the directory the
     * writer persists to and that TYPO3-side {@see ProfileReader} callers read
     * from. Keeps the (TYPO3-specific) path resolution on the writer side so
     * the reader itself stays framework-agnostic.
     */
    public static function defaultDirectory(): string
    {
        return Environment::getVarPath().'/log/profiles';
    }

    public function write(
        ServerRequestInterface $request,
        ?ResponseInterface $response,
        string $token,
        float $totalMs,
        ActivationMode $activationMode,
        ?Throwable $exception = null,
    ): void {
        $directory = self::defaultDirectory();
        GeneralUtility::mkdir_deep($directory);

        $context = new ProfileContext($request, $response, $token, $totalMs, $exception);

        $profile = [
            'schemaVersion' => self::SCHEMA_VERSION,
            'token' => $token,
            'time' => date('c', $this->context->getAspect('date')->getDateTime()->getTimestamp()),
            'method' => $request->getMethod(),
            'url' => UrlSanitizer::maskQueryValues($request->getUri()),
            'status' => $response?->getStatusCode(),
            'meta' => $this->meta($activationMode),
        ];
        if (null === $response) {
            // A request that threw before a response existed has nothing
            // truthful to report here; synthesising a status would misrepresent
            // what TYPO3's own exception handler decides afterwards.
            unset($profile['status']);
        }

        foreach ($this->sortedSections() as $section) {
            if (!$section->isEnabled()) {
                continue;
            }
            $payload = $section->collect($context);
            if (null !== $payload) {
                $profile[$section->name()] = $payload;
            }
        }

        $json = json_encode($profile, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        if (false !== $json) {
            $this->writeAtomically($directory.'/'.$token.'.json', $json);
        }

        $this->prune($directory);
    }

    /**
     * Provenance metadata for machine consumers (LLM agents, CLI, ai-mate MCP
     * tools): why the profile was taken and in what environment, so a
     * near-empty profile (e.g. a full page-cache hit) can be told apart from
     * "wrong mode/context" without guessing.
     *
     * @return array{activationMode: string, applicationContext: string, typo3Version: string, extensionVersion: string}
     */
    private function meta(ActivationMode $activationMode): array
    {
        return [
            'activationMode' => $activationMode->value,
            'applicationContext' => (string) Environment::getContext(),
            'typo3Version' => (new Typo3Version())->getVersion(),
            'extensionVersion' => $this->extensionVersion(),
        ];
    }

    /**
     * Reads the version straight out of ext_emconf.php instead of going
     * through PackageManager: the extension's own metadata must be
     * resolvable regardless of whether it happens to be an "active" package
     * in the current bootstrap (e.g. in this extension's own functional test
     * sandbox, it isn't).
     */
    private function extensionVersion(): string
    {
        $contents = @file_get_contents(dirname(__DIR__, 2).'/ext_emconf.php');
        if (false === $contents) {
            return ''; // @codeCoverageIgnore
        }

        return 1 === preg_match("/'version'\s*=>\s*'([^']+)'/", $contents, $matches) ? $matches[1] : '';
    }

    /**
     * Write to a sibling temp file and atomically rename it into place, so a
     * concurrent {@see ProfileReader} never observes a half-written profile.
     * fixPermissions() applies TYPO3's configured fileCreateMask; the rename
     * carries those permissions over to the final file.
     */
    private function writeAtomically(string $target, string $json): void
    {
        // The token is a unique request id, so the temp name never collides
        // with a concurrent request writing its own profile.
        $temp = $target.'.tmp';
        if (false === @file_put_contents($temp, $json)) {
            return;
        }

        GeneralUtility::fixPermissions($temp);
        if (!@rename($temp, $target)) {
            @unlink($temp);
        }
    }

    /**
     * @return list<ProfileSection>
     */
    private function sortedSections(): array
    {
        $sections = $this->sections instanceof Traversable
            ? iterator_to_array($this->sections, false)
            : array_values($this->sections);

        usort($sections, static fn (ProfileSection $a, ProfileSection $b): int => $a->priority() <=> $b->priority());

        return $sections;
    }

    private function prune(string $directory): void
    {
        $files = glob($directory.'/*.json') ?: [];
        $files = $this->pruneExpired($files);
        $this->pruneExcess($files);
    }

    /**
     * Remove profiles older than TYPO3_REQUEST_PROFILER_MAX_AGE_S (disabled by
     * default: max-count retention alone is the existing safety net).
     *
     * @param list<string> $files
     *
     * @return list<string> the files that survived age-based pruning
     */
    private function pruneExpired(array $files): array
    {
        $maxAge = $this->maxAgeSeconds();
        if ($maxAge <= 0) {
            return $files;
        }

        $threshold = $this->context->getAspect('date')->getDateTime()->getTimestamp() - $maxAge;
        $remaining = [];
        foreach ($files as $file) {
            if ((@filemtime($file) ?: 0) < $threshold) {
                @unlink($file);
                continue;
            }
            $remaining[] = $file;
        }

        return $remaining;
    }

    /**
     * @param list<string> $files
     */
    private function pruneExcess(array $files): void
    {
        $keep = $this->maxProfiles();
        if (count($files) <= $keep) {
            return;
        }

        usort($files, static fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));
        foreach (array_slice($files, 0, count($files) - $keep) as $stale) {
            @unlink($stale);
        }
    }

    /**
     * Number of profiles to retain. Configurable via TYPO3_REQUEST_PROFILER_KEEP
     * (defaults to 50); invalid or non-positive values fall back to the default.
     */
    private function maxProfiles(): int
    {
        $configured = (int) getenv('TYPO3_REQUEST_PROFILER_KEEP');

        return $configured > 0 ? $configured : self::DEFAULT_MAX_PROFILES;
    }

    /**
     * Max age in seconds, configurable via TYPO3_REQUEST_PROFILER_MAX_AGE_S.
     * 0 (default) disables age-based pruning.
     */
    private function maxAgeSeconds(): int
    {
        $configured = (int) getenv('TYPO3_REQUEST_PROFILER_MAX_AGE_S');

        return $configured > 0 ? $configured : 0;
    }
}
