<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap\Exception;

/**
 * The engine stopped before producing a report: a configuration, I/O,
 * internal, `busy`, `delta-refused` or `state-changed` error, as the engine
 * reports it with `"status": "error"`.
 *
 * Problems in the data (an invalid URL, a duplicate) are not exceptions:
 * they are diagnostics of the report.
 */
class EngineException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $kind,
        public readonly int $exitCode,
        public readonly string $stderr = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $exitCode, $previous);
    }
}
