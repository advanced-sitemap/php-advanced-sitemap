<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/advanced-sitemap/php-advanced-sitemap/main/assets/brand/logo-wordmark-dark.svg">
    <img src="https://raw.githubusercontent.com/advanced-sitemap/php-advanced-sitemap/main/assets/brand/logo-wordmark.svg" alt="Advanced Sitemap" width="420">
  </picture>
</p>

<p align="center">
  PHP SDK for the <a href="https://github.com/fomadev/advanced-sitemap">Advanced Sitemap engine</a>.
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="MIT license"></a>
  <a href="https://github.com/advanced-sitemap/php-advanced-sitemap/actions/workflows/ci.yml"><img src="https://github.com/advanced-sitemap/php-advanced-sitemap/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <img src="https://img.shields.io/badge/php-%3E%3D8.2-777bb4" alt="PHP 8.2 or later">
</p>

`advanced-sitemap/php-advanced-sitemap` publishes XML sitemaps, sitemap
indexes and `robots.txt` from PHP. The work is done by the engine, a Rust
executable: validation of every URL, partitioning at the protocol limits,
atomic publication, delta updates, inspection of existing files. This
package starts it, gives it your configuration and returns its report.

- Works with any framework, or none: plain PHP 8.2 or later, no extension
  beyond `json`. No FFI.
- URLs can come from a generator (a database cursor, for instance): they are
  streamed to the engine, not held in memory.
- Data problems are diagnostics with a code, a location and a suggested fix;
  nothing is published when a record is invalid, unless you ask to skip it.

## Install

```sh
composer require advanced-sitemap/php-advanced-sitemap
```

The package needs the `advanced-sitemap` executable (engine 1.x). Download
the archive for your platform from the
[engine releases](https://github.com/fomadev/advanced-sitemap/releases)
(none is published yet), or build it from the engine repository with
`cargo build --release --locked -p advanced-sitemap-cli`, then either
put it on the `PATH`, set `ADVANCED_SITEMAP_BIN=/path/to/advanced-sitemap`,
or pass the path to `new Engine(binary: ...)`.

```php
echo (new AdvancedSitemap\Engine())->version(); // 1.0.0
```

## Generate

```php
use AdvancedSitemap\Engine;

$engine = new Engine(baseDir: __DIR__);

$report = $engine->build([
    'site' => 'https://example.com',
    'publicBaseUrl' => 'https://example.com/',
    'output' => ['directory' => 'public'],
    'urls' => (function () use ($pdo) {
        yield ['loc' => 'https://example.com/'];
        foreach ($pdo->query('SELECT slug, updated_at FROM posts') as $post) {
            yield [
                'loc' => "https://example.com/blog/{$post['slug']}",
                'lastmod' => date(DATE_ATOM, strtotime($post['updated_at'])),
            ];
        }
    })(),
    'robots' => ['groups' => [['userAgents' => ['*'], 'disallow' => ['/admin/']]]],
]);

foreach ($report->artifacts() as $file) {
    echo $file['name'], "\n"; // sitemap.xml, robots.txt, sitemap.manifest.json
}
```

`build()` throws a `SitemapBuildException` (with the report) when nothing
was published. `generate()` takes the same arguments and returns the report
whatever its status.

The configuration is the engine's
[protocol v1](https://github.com/fomadev/advanced-sitemap/tree/main/docs/protocol)
document, as a PHP array, a JSON string or the path of a JSON file.
`schemaVersion` defaults to `1.1`. In an array or a JSON string, relative
paths are resolved against `baseDir` (the current directory by default); in
a file, against the file, as the engine does.

## Command line

```sh
vendor/bin/advanced-sitemap-php build                 # sitemap.config.php or sitemap.config.json
vendor/bin/advanced-sitemap-php build config/sitemap.php --out public
```

A PHP configuration file returns the array (or a closure that returns it):

```php
<?php // sitemap.config.php
return [
    'site' => 'https://example.com',
    'output' => ['directory' => 'public'],
    'urls' => [['loc' => 'https://example.com/']],
];
```

Exit codes: 0 published, 1 not published (diagnostics on stderr), 2 usage
or configuration error, 3 I/O error or a run already in progress.

## Everything else

| Method | Does |
|---|---|
| `generate($config, outDir:, executionMode:, expectState:, denyWarnings:)` | Validates and publishes |
| `build($config, outDir:)` | `generate`, throws unless published |
| `validate($config)` | The same pipeline, writes nothing |
| `explain($config, sample:, outDir:, executionMode:, changes:)` | Execution plan, state token, migration cost |
| `apply($config, $changes, outDir:, dryRun:, expectState:, maxOperations:)` | Delta update from a change feed (`stable-hash` or `consistent-hash` partitioning, `state.directory`) |
| `doctor($config, outDir:)` | Checks the output and state directories |
| `inspect($files, site:, referenceTime:, strict:, dedupe:, maxBytes:)` | Checks existing sitemap files (local, plain or gzip) |
| `diff($old, $new, maxListed:, maxBytes:, failOnChange:)` | Compares two sets of sitemaps |
| `version()` | Engine version |

Each returns a `Report`: `status()`, `isSuccessful()`, `diagnostics()`,
`errors()`, `warnings()`, `severityCounts()`, `artifacts()`, and the whole
JSON document in `$report->data`. `Diagnostics::format($report)` prints them
for a log. A run the engine refuses (invalid configuration, locked
directory, I/O error) throws an `EngineException` with its `kind` and exit
code.

A change feed is a JSON Lines file or any iterable of operations:

```php
$engine->apply($config, [
    ['op' => 'upsert', 'url' => ['loc' => 'https://example.com/new']],
    ['op' => 'delete', 'loc' => 'https://example.com/old'],
]);
```

## Good to know

- The engine never deletes a file it no longer produces: it reports
  `STALE_ARTIFACT`. It leaves an empty `.advanced-sitemap.lock` in the
  output directory.
- A sitemap index (partitions) needs `publicBaseUrl`. `robots.txt` lists the
  sitemap only when `publicBaseUrl` is set.
- Each call starts one engine process. Generate at deploy time or from a
  scheduled job, and serve the files as static files.

## License

[MIT](LICENSE), Copyright (c) 2026 Fordima Inc. The engine has its own
license.
