<?php

declare(strict_types=1);

namespace AdvancedSitemap\Tests;

use AdvancedSitemap\Engine;
use AdvancedSitemap\Exception\EngineException;
use AdvancedSitemap\Exception\EngineNotFoundException;
use AdvancedSitemap\Exception\SitemapBuildException;

final class EngineTest extends EngineTestCase
{
    private const SITE = 'https://example.com';

    /** @return array<string, mixed> */
    private function config(array $urls, array $extra = []): array
    {
        return array_replace_recursive([
            'site' => self::SITE,
            'output' => ['directory' => 'public', 'manifest' => false],
            'urls' => $urls,
        ], $extra);
    }

    public function testVersionIsSemver(): void
    {
        self::assertMatchesRegularExpression('/^1\.\d+\.\d+/', $this->engine()->version());
    }

    public function testGenerateWritesOneSitemap(): void
    {
        $report = $this->engine()->generate($this->config([
            ['loc' => self::SITE . '/'],
            ['loc' => self::SITE . '/about', 'lastmod' => '2026-12-01'],
        ]));

        self::assertSame('published', $report->status());
        self::assertTrue($report->isSuccessful());
        self::assertSame(['sitemap.xml'], $this->files($this->dir . '/public'));
        $xml = (string) file_get_contents($this->dir . '/public/sitemap.xml');
        self::assertStringContainsString('<loc>https://example.com/about</loc>', $xml);
        self::assertStringContainsString('<lastmod>2026-12-01</lastmod>', $xml);
        self::assertSame(2, $report->data['stats']['urlsWritten']);
    }

    public function testUrlsFromAGeneratorAreStreamed(): void
    {
        $urls = (static function (): \Generator {
            for ($i = 1; $i <= 250; $i++) {
                yield ['loc' => self::SITE . "/post/{$i}"];
            }
        })();

        $config = $this->config([]);
        $config['urls'] = $urls;
        $report = $this->engine()->generate($config);

        self::assertSame('published', $report->status());
        self::assertSame(250, $report->data['stats']['urlsWritten']);
    }

    public function testPartitionsAndIndex(): void
    {
        $urls = [];
        for ($i = 1; $i <= 5; $i++) {
            $urls[] = ['loc' => self::SITE . "/p/{$i}"];
        }
        $report = $this->engine()->generate($this->config($urls, [
            'publicBaseUrl' => self::SITE . '/',
            'partitioning' => ['maxUrls' => 2],
        ]));

        self::assertSame('published', $report->status());
        self::assertSame(
            ['sitemap-1.xml', 'sitemap-2.xml', 'sitemap-3.xml', 'sitemap.xml'],
            $this->files($this->dir . '/public'),
        );
        self::assertStringContainsString(
            '<sitemapindex',
            (string) file_get_contents($this->dir . '/public/sitemap.xml'),
        );
    }

    public function testRobotsTxt(): void
    {
        $this->engine()->generate($this->config([['loc' => self::SITE . '/']], [
            'publicBaseUrl' => self::SITE . '/',
            'robots' => ['groups' => [['userAgents' => ['*'], 'disallow' => ['/admin/']]]],
        ]));

        $robots = (string) file_get_contents($this->dir . '/public/robots.txt');
        self::assertStringContainsString('Disallow: /admin/', $robots);
        self::assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $robots);
    }

    public function testInvalidDataFailsWithDiagnosticsAndPublishesNothing(): void
    {
        $report = $this->engine()->generate($this->config([
            ['loc' => self::SITE . '/'],
            ['loc' => self::SITE . '/bad', 'lastmod' => '21/11/2026'],
        ]));

        self::assertSame('failed', $report->status());
        self::assertSame(1, $report->exitCode);
        self::assertSame('LASTMOD_INVALID', $report->errors()[0]['code']);
        self::assertSame(1, $report->severityCounts()['error']);
        self::assertFileDoesNotExist($this->dir . '/public/sitemap.xml');
    }

    public function testBuildThrowsWhenNothingIsPublished(): void
    {
        try {
            $this->engine()->build($this->config([['loc' => 'not a url']]));
            self::fail('build should throw');
        } catch (SitemapBuildException $e) {
            self::assertSame('failed', $e->report->status());
            self::assertStringContainsString('error ', $e->getMessage());
        }
    }

    public function testSkipInvalidPublishesTheRest(): void
    {
        $report = $this->engine()->build($this->config([
            ['loc' => self::SITE . '/'],
            ['loc' => 'not a url'],
        ], ['validation' => ['onInvalid' => 'skip']]));

        self::assertSame('published', $report->status());
        self::assertSame(1, $report->data['stats']['urlsWritten']);
        self::assertNotEmpty($report->errors());
    }

    public function testConfigurationErrorThrows(): void
    {
        try {
            $this->engine()->generate($this->config([['loc' => self::SITE . '/']], ['lastMod' => 'typo']));
            self::fail('an unknown field should be refused');
        } catch (EngineException $e) {
            self::assertSame('config', $e->kind);
            self::assertSame(2, $e->exitCode);
            self::assertStringContainsString('lastMod', $e->getMessage());
        }
    }

    public function testValidateWritesNothing(): void
    {
        $report = $this->engine()->validate($this->config([['loc' => self::SITE . '/']]));

        self::assertSame('valid', $report->status());
        self::assertDirectoryDoesNotExist($this->dir . '/public');
    }

    public function testJsonStringAndConfigFile(): void
    {
        $json = json_encode($this->config([['loc' => self::SITE . '/']]), JSON_THROW_ON_ERROR);
        self::assertSame('valid', $this->engine()->validate($json)->status());

        // A file keeps the engine's rule: relative paths follow the file.
        mkdir($this->dir . '/conf');
        file_put_contents($this->dir . '/conf/sitemap.json', json_encode(
            ['schemaVersion' => '1.1'] + $this->config([['loc' => self::SITE . '/']]),
            JSON_THROW_ON_ERROR,
        ));
        $report = $this->engine()->generate('conf/sitemap.json');
        self::assertSame('published', $report->status());
        self::assertFileExists($this->dir . '/conf/public/sitemap.xml');
    }

    public function testEmptySectionsAreSentAsObjects(): void
    {
        $report = $this->engine()->validate($this->config([['loc' => self::SITE . '/']], ['validation' => []]));

        self::assertSame('valid', $report->status());
    }

    public function testOutDirOverride(): void
    {
        $this->engine()->generate($this->config([['loc' => self::SITE . '/']]), outDir: 'dist');

        self::assertFileExists($this->dir . '/dist/sitemap.xml');
        self::assertDirectoryDoesNotExist($this->dir . '/public');
    }

    public function testInspectAndDiff(): void
    {
        $engine = $this->engine();
        $engine->build($this->config([['loc' => self::SITE . '/'], ['loc' => self::SITE . '/a']]), outDir: 'old');
        $engine->build($this->config([['loc' => self::SITE . '/'], ['loc' => self::SITE . '/b']]), outDir: 'new');

        $inspection = $engine->inspect($this->dir . '/new/sitemap.xml', site: self::SITE);
        self::assertTrue($inspection->isSuccessful());
        self::assertSame('valid', $inspection->status());
        self::assertSame(2, $inspection->data['files'][0]['validEntries']);

        file_put_contents($this->dir . '/broken.xml', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>nope</loc></url></urlset>');
        $broken = $engine->inspect($this->dir . '/broken.xml');
        self::assertSame(1, $broken->exitCode);
        self::assertGreaterThan(0, $broken->severityCounts()['error']);
        self::assertStringEndsWith('broken.xml', $broken->errors()[0]['location']['file']);

        $diff = $engine->diff($this->dir . '/old', $this->dir . '/new');
        self::assertSame(['https://example.com/b'], $diff->data['changes']['addedUrls']);
        self::assertSame(['https://example.com/a'], $diff->data['changes']['removedUrls']);

        $failing = $engine->diff($this->dir . '/old', $this->dir . '/new', failOnChange: true);
        self::assertSame(1, $failing->exitCode);
    }

    public function testExplainApplyAndDoctor(): void
    {
        $engine = $this->engine();
        $urls = [['loc' => self::SITE . '/old']];
        for ($i = 0; $i < 20; $i++) {
            $urls[] = ['loc' => self::SITE . "/p{$i}"];
        }
        $config = $this->config(
            $urls,
            [
                'publicBaseUrl' => self::SITE . '/',
                'partitioning' => ['strategy' => 'stable-hash', 'partitions' => 2],
                'state' => ['directory' => 'state'],
                'output' => ['manifest' => true],
            ],
        );
        $engine->build($config);

        $plan = $engine->explain($config, outDir: 'public');
        self::assertIsString($plan->data['execution']['stateToken']);

        $changes = [['op' => 'delete', 'loc' => self::SITE . '/old'], ['op' => 'upsert', 'url' => ['loc' => self::SITE . '/new']]];
        $applied = $engine->apply($config, $changes);
        self::assertSame('published', $applied->status(), json_encode($applied->data, JSON_PRETTY_PRINT));
        self::assertSame([self::SITE . '/new'], $applied->data['changes']['addedUrls']);
        self::assertSame([self::SITE . '/old'], $applied->data['changes']['removedUrls']);
        $xml = '';
        foreach (glob($this->dir . '/public/sitemap-*.xml') ?: [] as $part) {
            $xml .= (string) file_get_contents($part);
        }
        self::assertStringContainsString('/new</loc>', $xml);
        self::assertStringNotContainsString('/old</loc>', $xml);

        $doctor = $engine->doctor($config);
        self::assertTrue($doctor->isSuccessful(), json_encode($doctor->data, JSON_PRETTY_PRINT));
    }

    public function testMissingExecutable(): void
    {
        $this->expectException(EngineNotFoundException::class);
        (new Engine(binary: $this->dir . '/nope'))->version();
    }
}
