<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap;

/**
 * A JSON document produced by the engine (report, plan, inspection, diff or
 * doctor result), with the exit code of the run.
 *
 * The document is kept as the engine wrote it in {@see Report::$data}; the
 * methods only read it. Its shape is described by the JSON schemas of the
 * engine (`schemas/*.schema.json`).
 */
final class Report
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly int $exitCode,
    ) {
    }

    /**
     * `published`, `failed`, `valid` or `invalid` for generate, validate and
     * apply. Plans, inspections and diffs may have no status.
     */
    public function status(): ?string
    {
        $status = $this->data['status'] ?? null;

        return is_string($status) ? $status : null;
    }

    /** The run ended with exit code 0. */
    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }

    public function engineVersion(): ?string
    {
        $version = $this->data['engineVersion'] ?? null;

        return is_string($version) ? $version : null;
    }

    /**
     * Diagnostics listed in the report. The list is capped by
     * `validation.maxDiagnostics`; {@see Report::severityCounts()} stays exact.
     *
     * An inspection lists diagnostics per file: they are returned together,
     * each with the file's path in `location.file`.
     *
     * @return list<array<string, mixed>>
     */
    public function diagnostics(): array
    {
        $diagnostics = $this->data['diagnostics'] ?? null;
        if (is_array($diagnostics)) {
            return array_values($diagnostics);
        }

        $all = [];
        foreach ($this->files() as $file) {
            foreach (is_array($file['diagnostics'] ?? null) ? $file['diagnostics'] : [] as $diagnostic) {
                if (is_array($diagnostic)) {
                    $location = is_array($diagnostic['location'] ?? null) ? $diagnostic['location'] : [];
                    $location['file'] ??= $file['path'] ?? null;
                    $diagnostic['location'] = $location;
                    $all[] = $diagnostic;
                }
            }
        }

        return $all;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function errors(): array
    {
        return $this->withSeverity('error');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function warnings(): array
    {
        return $this->withSeverity('warning');
    }

    /**
     * @return array{error: int, warning: int, recommendation: int, info: int}
     */
    public function severityCounts(): array
    {
        $counts = ['error' => 0, 'warning' => 0, 'recommendation' => 0, 'info' => 0];
        $reported = $this->data['severityCounts'] ?? null;
        if (is_array($reported)) {
            foreach ($counts as $severity => $_) {
                $counts[$severity] = (int) ($reported[$severity] ?? 0);
            }
        } elseif ($this->files() !== []) {
            foreach ($this->files() as $file) {
                foreach ($counts as $severity => $_) {
                    $counts[$severity] += (int) ($file['severityCounts'][$severity] ?? 0);
                }
            }
        } else {
            foreach ($this->diagnostics() as $diagnostic) {
                $severity = $diagnostic['severity'] ?? null;
                if (is_string($severity) && isset($counts[$severity])) {
                    $counts[$severity]++;
                }
            }
        }

        return $counts;
    }

    /**
     * Files the run wrote or would write (generate, validate, apply).
     *
     * @return list<array<string, mixed>>
     */
    public function artifacts(): array
    {
        $artifacts = $this->data['artifacts'] ?? [];

        return is_array($artifacts) ? array_values($artifacts) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function files(): array
    {
        $files = $this->data['files'] ?? [];

        return is_array($files) ? array_values(array_filter($files, 'is_array')) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function withSeverity(string $severity): array
    {
        return array_values(array_filter(
            $this->diagnostics(),
            static fn (array $d): bool => ($d['severity'] ?? null) === $severity,
        ));
    }
}
