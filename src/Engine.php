<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap;

use AdvancedSitemap\Exception\EngineException;
use AdvancedSitemap\Exception\EngineNotFoundException;
use AdvancedSitemap\Exception\SitemapBuildException;

/**
 * Runs the `advanced-sitemap` engine.
 *
 * Every call starts the engine executable once, without a shell, with
 * `--format json`, and returns the JSON document it prints as a
 * {@see Report}. The engine does the work: validation, partitioning, XML,
 * index, robots.txt, atomic publication. This class only prepares the input
 * and reads the result.
 *
 * A configuration is a protocol v1 document (see the engine's
 * `docs/protocol`): a path to a JSON file, a JSON string, or a PHP array.
 * In a JSON string or an array, relative paths (`output.directory`,
 * `source.path`, `state.directory`) are resolved against the base
 * directory, and `urls` may be any iterable, such as a generator reading a
 * database: it is streamed to a JSON Lines file, never held in memory.
 */
final class Engine
{
    private const OBJECT_SECTIONS = ['validation', 'partitioning', 'output', 'source', 'robots', 'state'];

    private readonly string $baseDir;

    private ?string $resolvedBinary = null;

    /**
     * @param string|null $binary  Path to the engine executable. Default: the
     *                             `ADVANCED_SITEMAP_BIN` environment variable,
     *                             then `advanced-sitemap` on the `PATH`.
     * @param string|null $baseDir Directory that relative paths are resolved
     *                             against, and where the engine runs. Default:
     *                             the current directory.
     * @param float       $timeout Seconds a run may take before it is stopped.
     */
    public function __construct(
        private readonly ?string $binary = null,
        ?string $baseDir = null,
        private readonly float $timeout = 300.0,
    ) {
        $dir = $baseDir ?? getcwd();
        if ($dir === false || !is_dir($dir)) {
            throw new \InvalidArgumentException('The base directory does not exist: ' . (string) $dir);
        }
        $this->baseDir = (string) realpath($dir);
    }

    /**
     * Validates the input and publishes the sitemap files.
     *
     * @param array<string, mixed>|string $config
     * @param string|null $outDir        Overrides `output.directory`.
     * @param string|null $executionMode `full`, `skip-unchanged` or `auto`.
     * @param string|null $expectState   State token from {@see Engine::explain()}.
     */
    public function generate(
        array|string $config,
        ?string $outDir = null,
        ?string $executionMode = null,
        ?string $expectState = null,
        bool $denyWarnings = false,
    ): Report {
        return $this->withConfig($config, function (string $file) use ($outDir, $executionMode, $expectState, $denyWarnings): Report {
            $args = ['generate', '--config', $file];
            $this->option($args, '--out', $outDir);
            $this->option($args, '--execution-mode', $executionMode);
            $this->option($args, '--expect-state', $expectState);
            $this->flag($args, '--deny-warnings', $denyWarnings);

            return $this->run($args);
        });
    }

    /**
     * {@see Engine::generate()} that throws unless the files were published.
     *
     * @param array<string, mixed>|string $config
     *
     * @throws SitemapBuildException when the status is not `published`
     */
    public function build(array|string $config, ?string $outDir = null): Report
    {
        $report = $this->generate($config, $outDir);
        if ($report->status() !== 'published') {
            throw new SitemapBuildException($report);
        }

        return $report;
    }

    /**
     * Runs the whole pipeline without writing any file.
     *
     * @param array<string, mixed>|string $config
     */
    public function validate(array|string $config, bool $denyWarnings = false): Report
    {
        return $this->withConfig($config, function (string $file) use ($denyWarnings): Report {
            $args = ['validate', '--config', $file];
            $this->flag($args, '--deny-warnings', $denyWarnings);

            return $this->run($args);
        });
    }

    /**
     * Describes what a run would do (execution plan, state token, migration
     * cost) without writing.
     *
     * @param array<string, mixed>|string $config
     * @param string|iterable<array<string, mixed>>|null $changes A change feed: plans an `apply`.
     */
    public function explain(
        array|string $config,
        ?int $sample = null,
        ?string $outDir = null,
        ?string $executionMode = null,
        string|iterable|null $changes = null,
    ): Report {
        return $this->withConfig($config, function (string $file, Workspace $ws) use ($sample, $outDir, $executionMode, $changes): Report {
            $args = ['explain', '--config', $file];
            $this->option($args, '--sample', $sample === null ? null : (string) $sample);
            $this->option($args, '--out', $outDir);
            $this->option($args, '--execution-mode', $executionMode);
            $this->option($args, '--changes', $changes === null ? null : $this->changeFeed($changes, $ws));

            return $this->run($args);
        });
    }

    /**
     * Applies a change feed to the published sitemaps, rewriting only the
     * partitions it touches.
     *
     * @param array<string, mixed>|string $config
     * @param string|iterable<array<string, mixed>> $changes A JSON Lines file, or
     *        operations such as `['op' => 'delete', 'loc' => '...']`.
     */
    public function apply(
        array|string $config,
        string|iterable $changes,
        ?string $outDir = null,
        bool $dryRun = false,
        ?string $expectState = null,
        ?int $maxOperations = null,
        bool $denyWarnings = false,
    ): Report {
        return $this->withConfig($config, function (string $file, Workspace $ws) use ($changes, $outDir, $dryRun, $expectState, $maxOperations, $denyWarnings): Report {
            $args = ['apply', '--config', $file, '--changes', $this->changeFeed($changes, $ws)];
            $this->option($args, '--out', $outDir);
            $this->flag($args, '--dry-run', $dryRun);
            $this->option($args, '--expect-state', $expectState);
            $this->option($args, '--max-operations', $maxOperations === null ? null : (string) $maxOperations);
            $this->flag($args, '--deny-warnings', $denyWarnings);

            return $this->run($args);
        });
    }

    /**
     * Checks the output and state directories against the configuration.
     *
     * @param array<string, mixed>|string $config
     */
    public function doctor(array|string $config, ?string $outDir = null, bool $denyWarnings = false): Report
    {
        return $this->withConfig($config, function (string $file) use ($outDir, $denyWarnings): Report {
            $args = ['doctor', '--config', $file];
            $this->option($args, '--out', $outDir);
            $this->flag($args, '--deny-warnings', $denyWarnings);

            return $this->run($args);
        });
    }

    /**
     * Reads existing sitemap or index files (plain or gzip) and checks them.
     * Local files only: the engine does not download.
     *
     * @param string|list<string> $files
     */
    public function inspect(
        string|array $files,
        ?string $site = null,
        ?string $referenceTime = null,
        bool $strict = false,
        bool $dedupe = true,
        ?int $maxBytes = null,
        bool $denyWarnings = false,
    ): Report {
        $files = (array) $files;
        if ($files === []) {
            throw new \InvalidArgumentException('inspect needs at least one file');
        }
        $args = ['inspect'];
        $this->option($args, '--site', $site);
        $this->option($args, '--reference-time', $referenceTime);
        $this->flag($args, '--strict', $strict);
        $this->flag($args, '--no-dedupe', !$dedupe);
        $this->option($args, '--max-bytes', $maxBytes === null ? null : (string) $maxBytes);
        $this->flag($args, '--deny-warnings', $denyWarnings);
        $args[] = '--';
        array_push($args, ...array_map('strval', $files));

        return $this->run($args);
    }

    /**
     * Compares two sets of published sitemaps (files or directories).
     */
    public function diff(
        string $old,
        string $new,
        ?int $maxListed = null,
        ?int $maxBytes = null,
        bool $failOnChange = false,
    ): Report {
        $args = ['diff'];
        $this->option($args, '--max-listed', $maxListed === null ? null : (string) $maxListed);
        $this->option($args, '--max-bytes', $maxBytes === null ? null : (string) $maxBytes);
        $this->flag($args, '--fail-on-change', $failOnChange);
        array_push($args, '--', $old, $new);

        return $this->run($args);
    }

    /** Version of the engine executable, such as `1.0.0`. */
    public function version(): string
    {
        [$code, $stdout, $stderr] = $this->exec(['--version']);
        if ($code !== 0 || !preg_match('/(\d+\.\d+\.\d+\S*)/', $stdout, $m)) {
            throw new EngineException('Could not read the engine version: ' . trim($stderr ?: $stdout), 'internal', $code, $stderr);
        }

        return $m[1];
    }

    /** Path of the engine executable this instance runs. */
    public function binary(): string
    {
        return $this->resolvedBinary ??= self::locate($this->binary);
    }

    /**
     * Finds the engine executable.
     *
     * @throws EngineNotFoundException
     */
    public static function locate(?string $binary = null): string
    {
        $candidate = $binary ?? (getenv('ADVANCED_SITEMAP_BIN') ?: null);
        if ($candidate !== null) {
            if (is_file($candidate)) {
                return $candidate;
            }
            throw new EngineNotFoundException("The engine executable does not exist: {$candidate}");
        }

        $windows = PHP_OS_FAMILY === 'Windows';
        $names = $windows ? ['advanced-sitemap.exe', 'advanced-sitemap'] : ['advanced-sitemap'];
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir === '') {
                continue;
            }
            foreach ($names as $name) {
                $path = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $name;
                if (is_file($path) && ($windows || is_executable($path))) {
                    return $path;
                }
            }
        }

        throw new EngineNotFoundException(
            'The advanced-sitemap engine was not found. Install the executable and put it on the PATH, '
            . 'set ADVANCED_SITEMAP_BIN, or pass its path to new Engine(binary: ...).',
        );
    }

    /**
     * @template T
     *
     * @param array<string, mixed>|string $config
     * @param \Closure(string, Workspace): T $run
     *
     * @return T
     */
    private function withConfig(array|string $config, \Closure $run): mixed
    {
        $ws = new Workspace();
        try {
            return $run($this->configFile($config, $ws), $ws);
        } finally {
            $ws->remove();
        }
    }

    /**
     * @param array<string, mixed>|string $config
     */
    private function configFile(array|string $config, Workspace $ws): string
    {
        if (is_string($config)) {
            $trimmed = ltrim($config);
            if (!str_starts_with($trimmed, '{')) {
                $path = $this->absolute($config);
                if (!is_file($path)) {
                    throw new \InvalidArgumentException("The configuration file does not exist: {$config}");
                }

                return $path;
            }
            $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('The JSON configuration must be an object');
            }
            $config = $decoded;
        }

        $config['schemaVersion'] ??= '1.1';

        $output = $config['output'] ?? [];
        if (!is_array($output)) {
            throw new \InvalidArgumentException('output must be an array');
        }
        $output['directory'] = $this->absolute((string) ($output['directory'] ?? '.'));
        $config['output'] = $output;

        if (isset($config['source']['path']) && is_string($config['source']['path']) && $config['source']['path'] !== '-') {
            $config['source']['path'] = $this->absolute($config['source']['path']);
        }
        if (isset($config['state']['directory']) && is_string($config['state']['directory'])) {
            $config['state']['directory'] = $this->absolute($config['state']['directory']);
        }

        if (isset($config['urls']) && !is_array($config['urls'])) {
            if (!is_iterable($config['urls'])) {
                throw new \InvalidArgumentException('urls must be an array or an iterable');
            }
            if (isset($config['source'])) {
                throw new \InvalidArgumentException('urls and source cannot both be set');
            }
            $config['source'] = ['format' => 'jsonl', 'path' => $ws->jsonLines('urls.jsonl', $config['urls'])];
            unset($config['urls']);
        } elseif (isset($config['urls'])) {
            $config['urls'] = array_values($config['urls']);
        }

        foreach (self::OBJECT_SECTIONS as $section) {
            if (isset($config[$section]) && $config[$section] === []) {
                $config[$section] = new \stdClass();
            }
        }

        return $ws->write('config.json', json_encode(
            $config,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    /**
     * @param string|iterable<array<string, mixed>> $changes
     */
    private function changeFeed(string|iterable $changes, Workspace $ws): string
    {
        if (is_string($changes)) {
            $path = $this->absolute($changes);
            if (!is_file($path)) {
                throw new \InvalidArgumentException("The change feed does not exist: {$changes}");
            }

            return $path;
        }

        return $ws->jsonLines('changes.jsonl', $changes);
    }

    /**
     * @param list<string> $args
     */
    private function run(array $args): Report
    {
        [$code, $stdout, $stderr] = $this->exec(['--format', 'json', ...$args]);

        try {
            $data = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $detail = trim($stderr) !== '' ? trim($stderr) : trim($stdout);
            throw new EngineException(
                "The engine did not print a JSON document (exit code {$code}): " . substr($detail, 0, 2000),
                'protocol',
                $code,
                $stderr,
                $e,
            );
        }
        if (!is_array($data)) {
            throw new EngineException("The engine printed JSON that is not an object (exit code {$code})", 'protocol', $code, $stderr);
        }

        if (($data['status'] ?? null) === 'error') {
            $error = is_array($data['error'] ?? null) ? $data['error'] : [];
            throw new EngineException(
                (string) ($error['message'] ?? 'The engine stopped with an error'),
                (string) ($error['kind'] ?? 'internal'),
                $code,
                $stderr,
            );
        }

        return new Report($data, $code);
    }

    /**
     * Starts the engine (no shell) and waits for it.
     *
     * @param list<string> $args
     *
     * @return array{int, string, string} exit code, stdout, stderr
     */
    private function exec(array $args): array
    {
        $ws = new Workspace();
        try {
            $out = $ws->path('stdout');
            $err = $ws->path('stderr');
            // Files, not pipes: waiting on pipes with stream_select does not
            // work on Windows, and a full pipe would block the engine.
            $process = @proc_open(
                [$this->binary(), ...$args],
                [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']],
                $pipes,
                $this->baseDir,
                null,
                ['bypass_shell' => true],
            );
            if (!is_resource($process)) {
                throw new EngineNotFoundException('Could not start the engine: ' . $this->binary());
            }
            fclose($pipes[0]);

            $deadline = microtime(true) + $this->timeout;
            $code = -1;
            while (true) {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $code = (int) $status['exitcode'];
                    break;
                }
                if (microtime(true) > $deadline) {
                    proc_terminate($process);
                    proc_close($process);
                    throw new EngineException(sprintf('The engine did not finish within %.0f seconds', $this->timeout), 'timeout', -1);
                }
                usleep(5000);
            }
            $closed = proc_close($process);
            if ($code === -1) {
                $code = $closed;
            }

            return [$code, (string) file_get_contents($out), (string) file_get_contents($err)];
        } finally {
            $ws->remove();
        }
    }

    private function absolute(string $path): string
    {
        if ($path === '' || $path === '.') {
            return $this->baseDir;
        }
        if (preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1) {
            return $path;
        }

        return $this->baseDir . DIRECTORY_SEPARATOR . $path;
    }

    /**
     * @param list<string> $args
     */
    private function option(array &$args, string $name, ?string $value): void
    {
        if ($value !== null) {
            array_push($args, $name, $value);
        }
    }

    /**
     * @param list<string> $args
     */
    private function flag(array &$args, string $name, bool $on): void
    {
        if ($on) {
            $args[] = $name;
        }
    }
}
