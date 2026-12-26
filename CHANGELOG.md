# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
uses [Semantic Versioning](https://semver.org/).

## [1.0.0] - Unreleased

First release: a PHP SDK over the Advanced Sitemap engine 1.x.

### Added

- `Engine` runs the `advanced-sitemap` executable (no shell, no FFI):
  `generate`, `build`, `validate`, `explain`, `apply`, `doctor`, `inspect`,
  `diff` and `version`.
- Configurations as PHP arrays, JSON strings or JSON files. `urls` can be a
  generator, streamed to the engine as JSON Lines.
- `Report` over the engine's JSON documents, `Diagnostics::format()`,
  `EngineException`, `EngineNotFoundException`, `SitemapBuildException`.
- `vendor/bin/advanced-sitemap-php build` for PHP or JSON configuration
  files.
- MIT license.
