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

namespace KonradMichalik\Typo3RequestProfiler\Tests\Functional;

/**
 * JsonArrayTrait.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
trait JsonArrayTrait
{
    /**
     * @return array<array-key, mixed>
     */
    private static function decodeJsonArray(string $json): array
    {
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * Follows the keys into nested arrays and fails the test if any step is missing or no array.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function arrayAt(array $data, int|string ...$keys): array
    {
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
            self::assertIsArray($data);
        }

        return $data;
    }
}
