# Contributing

## Setup

```sh
composer install
```

The tests run against the real engine. Build it from
[fomadev/advanced-sitemap](https://github.com/fomadev/advanced-sitemap):

```sh
git clone https://github.com/fomadev/advanced-sitemap ../advanced-sitemap
cargo build --release --locked -p advanced-sitemap-cli --manifest-path ../advanced-sitemap/Cargo.toml
export ADVANCED_SITEMAP_BIN=../advanced-sitemap/target/release/advanced-sitemap
composer test
```

Without the engine, the tests that need it are skipped.

## Rules

- This package prepares input and reads reports. Sitemap logic
  (validation, XML, partitioning) belongs in the engine.
- Every public method is covered by a test against the engine.
- Small commits, one change each.
