<?php

declare(strict_types=1);

namespace AdvancedSitemap\Tests;

use AdvancedSitemap\Diagnostics;
use AdvancedSitemap\Report;
use PHPUnit\Framework\TestCase;

final class DiagnosticsTest extends TestCase
{
    public function testErrorsFirstWithLocationAndFix(): void
    {
        $report = new Report([
            'status' => 'failed',
            'diagnostics' => [
                ['code' => 'PRIORITY_MISSING', 'severity' => 'recommendation', 'message' => 'no priority'],
                [
                    'code' => 'LASTMOD_INVALID',
                    'severity' => 'error',
                    'message' => 'bad date',
                    'location' => ['record' => 2, 'field' => 'lastmod'],
                    'suggestion' => 'Use YYYY-MM-DD.',
                ],
            ],
        ], 1);

        self::assertSame(
            "error LASTMOD_INVALID: bad date (record 2, field lastmod)\n  fix: Use YYYY-MM-DD.\n"
            . 'recommendation PRIORITY_MISSING: no priority',
            Diagnostics::format($report),
        );
    }

    public function testLimitCountsTheRestFromSeverityCounts(): void
    {
        $report = new Report([
            'severityCounts' => ['error' => 0, 'warning' => 5, 'recommendation' => 0, 'info' => 0],
            'diagnostics' => [
                ['code' => 'A', 'severity' => 'warning', 'message' => 'a'],
                ['code' => 'B', 'severity' => 'warning', 'message' => 'b'],
            ],
        ], 0);

        self::assertSame("warning A: a\n... and 4 more", Diagnostics::format($report, limit: 1));
    }

    public function testNoDiagnostics(): void
    {
        self::assertSame('No diagnostics.', Diagnostics::format(new Report(['status' => 'published'], 0)));
    }

    public function testReportAccessorsTolerateMissingFields(): void
    {
        $report = new Report([], 0);

        self::assertNull($report->status());
        self::assertSame([], $report->diagnostics());
        self::assertSame([], $report->artifacts());
        self::assertSame(['error' => 0, 'warning' => 0, 'recommendation' => 0, 'info' => 0], $report->severityCounts());
    }
}
