<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap;

/**
 * A private temporary directory for one engine run (configuration, streamed
 * records, captured output), removed afterwards.
 *
 * @internal
 */
final class Workspace
{
    private ?string $dir = null;

    public function path(string $name): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . $name;
    }

    public function write(string $name, string $contents): string
    {
        $path = $this->path($name);
        if (file_put_contents($path, $contents) === false) {
            throw new \RuntimeException("Could not write {$path}");
        }

        return $path;
    }

    /**
     * Writes one JSON document per line, one item at a time.
     *
     * @param iterable<mixed> $items
     */
    public function jsonLines(string $name, iterable $items): string
    {
        $path = $this->path($name);
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException("Could not write {$path}");
        }
        try {
            foreach ($items as $item) {
                fwrite($handle, json_encode($item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    public function remove(): void
    {
        if ($this->dir === null) {
            return;
        }
        foreach (scandir($this->dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                @unlink($this->dir . DIRECTORY_SEPARATOR . $entry);
            }
        }
        @rmdir($this->dir);
        $this->dir = null;
    }

    private function dir(): string
    {
        if ($this->dir === null) {
            $dir = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'advanced-sitemap-' . bin2hex(random_bytes(8));
            if (!mkdir($dir, 0700)) {
                throw new \RuntimeException("Could not create {$dir}");
            }
            $this->dir = $dir;
        }

        return $this->dir;
    }
}
