<?php

declare(strict_types=1);

namespace AdvancedSitemap\Tests;

final class CliTest extends EngineTestCase
{
    /** @return array{int, string} exit code, stdout + stderr */
    private function cli(string ...$args): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/bin/advanced-sitemap-php', ...$args],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $this->dir,
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($process), $output];
    }

    public function testBuildFromAPhpConfigWithAGenerator(): void
    {
        file_put_contents($this->dir . '/sitemap.config.php', <<<'PHP'
            <?php
            return [
                'site' => 'https://example.com',
                'output' => ['directory' => 'public', 'manifest' => false],
                'urls' => (function () {
                    foreach (['/', '/blog'] as $path) {
                        yield ['loc' => 'https://example.com' . $path];
                    }
                })(),
            ];
            PHP);

        [$code, $output] = $this->cli('build');

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('Published 1 file(s): sitemap.xml', $output);
        self::assertFileExists($this->dir . '/public/sitemap.xml');
    }

    public function testFailedBuildExitsWithOne(): void
    {
        file_put_contents($this->dir . '/bad.json', json_encode([
            'schemaVersion' => '1.1',
            'urls' => [['loc' => 'not a url']],
        ]));

        [$code, $output] = $this->cli('build', 'bad.json', '--out', 'out');

        self::assertSame(1, $code, $output);
        self::assertStringContainsString('Not published (status failed)', $output);
        self::assertFileDoesNotExist($this->dir . '/out/sitemap.xml');
    }

    public function testUsageErrors(): void
    {
        self::assertSame(2, $this->cli()[0]);
        self::assertSame(2, $this->cli('build', 'missing.json')[0]);
        self::assertSame(2, $this->cli('build', '--bogus')[0]);
        self::assertSame(0, $this->cli('--help')[0]);
    }
}
