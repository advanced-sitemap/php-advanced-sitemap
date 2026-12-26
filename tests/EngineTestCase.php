<?php

declare(strict_types=1);

namespace AdvancedSitemap\Tests;

use AdvancedSitemap\Engine;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the real engine: set ADVANCED_SITEMAP_BIN, or put
 * `advanced-sitemap` on the PATH. Tests are skipped when it is missing.
 */
abstract class EngineTestCase extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        try {
            Engine::locate();
        } catch (\Throwable $e) {
            self::markTestSkipped($e->getMessage());
        }
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'as-php-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir) && is_dir($this->dir)) {
            self::removeTree($this->dir);
        }
    }

    protected function engine(): Engine
    {
        return new Engine(baseDir: $this->dir);
    }

    /** @return list<string> file names in a directory, without dotfiles */
    protected function files(string $dir): array
    {
        $names = array_values(array_filter(
            scandir($dir) ?: [],
            static fn (string $n): bool => !str_starts_with($n, '.'),
        ));
        sort($names);

        return $names;
    }

    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? self::removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }
}
