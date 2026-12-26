<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap;

/** Turns the diagnostics of a report into readable text. */
final class Diagnostics
{
    private const ORDER = ['error' => 0, 'warning' => 1, 'recommendation' => 2, 'info' => 3];

    /**
     * One line per diagnostic, errors first, then up to `$limit` lines and a
     * count of the rest.
     */
    public static function format(Report $report, int $limit = 20): string
    {
        $diagnostics = $report->diagnostics();
        usort(
            $diagnostics,
            static fn (array $a, array $b): int => (self::ORDER[$a['severity'] ?? ''] ?? 4)
                <=> (self::ORDER[$b['severity'] ?? ''] ?? 4),
        );

        $lines = [];
        foreach (array_slice($diagnostics, 0, max(0, $limit)) as $d) {
            $line = sprintf('%s %s: %s', $d['severity'] ?? '?', $d['code'] ?? '?', $d['message'] ?? '');
            $where = self::location($d['location'] ?? null);
            if ($where !== '') {
                $line .= " ({$where})";
            }
            if (isset($d['suggestion']) && is_string($d['suggestion'])) {
                $line .= "\n  fix: {$d['suggestion']}";
            }
            $lines[] = $line;
        }

        $total = array_sum($report->severityCounts());
        $rest = max($total, count($diagnostics)) - count($lines);
        if ($rest > 0) {
            $lines[] = "... and {$rest} more";
        }

        return $lines === [] ? 'No diagnostics.' : implode("\n", $lines);
    }

    private static function location(mixed $location): string
    {
        if (!is_array($location)) {
            return '';
        }
        $parts = [];
        foreach (['file', 'record', 'line', 'field'] as $key) {
            if (isset($location[$key]) && is_scalar($location[$key])) {
                $parts[] = "{$key} {$location[$key]}";
            }
        }

        return implode(', ', $parts);
    }
}
