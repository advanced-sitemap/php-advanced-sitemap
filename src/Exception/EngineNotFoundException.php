<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace AdvancedSitemap\Exception;

/** The `advanced-sitemap` executable could not be found or run. */
final class EngineNotFoundException extends EngineException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'engine-not-found', 127);
    }
}
