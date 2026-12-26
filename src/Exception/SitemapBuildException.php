<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap\Exception;

use AdvancedSitemap\Diagnostics;
use AdvancedSitemap\Report;

/** {@see \AdvancedSitemap\Engine::build()} ran, but nothing was published. */
final class SitemapBuildException extends \RuntimeException
{
    public function __construct(public readonly Report $report)
    {
        parent::__construct(
            'The sitemap was not published (status ' . ($report->status() ?? 'unknown') . ")\n"
            . Diagnostics::format($report),
            $report->exitCode,
        );
    }
}
