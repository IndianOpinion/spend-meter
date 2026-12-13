# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
The contract version `SPEND_METER_API` increases by one on every breaking change.

## [Unreleased]

### Added

- CI workflow: lint, phpcs, PHPStan and PHPUnit with the MySQL integration suite on PHP 8.1, 8.2 and 8.3, plus a check that the seed price file ships no prices, as CONTRIBUTING describes (#7).

### Fixed

- WP-CLI: with an explicit `--user`, every `wp spend-meter` subcommand now checks that user's capability, as the admin screens do: the configured capability to read and to change this site's caps, and on multisite the network capability for kill switches, prices, network caps, `reprice`, `prune` and `reservations expire`. Before, `--user=subscriber` could change caps, kill switches and prices. Without `--user` nothing changes (#15).
- README: the Composer install now works while the Packagist listing is pending. It adds the GitHub repository as a `vcs` source with `"no-api": true`, so no GitHub token is needed, and gives the steps that put the plugin in the site's plugins folder rather than `vendor/`: allowing and requiring `composer/installers`, and `installer-paths` when `composer.json` is not in the WordPress root (#6).

## [0.1.0] - 2026-11-14

### Added

- Pre-spend filter `spend_meter_pre_spend` and `spend_meter_check()`: global and purpose kill switches, intent validation, price lookup and estimate, reserve-then-sum caps (site, purpose, network; day and month), decision filter that can only deny. Contract version `SPEND_METER_API` 1.
- Record action `spend_meter_record` and `spend_meter_record()`: one row per attempt, settle in place, linked retries, unreserved records, idempotent `call_id`, cost source precedence, account errors, fallback model, shutdown retry buffer.
- Release action `spend_meter_release`, reservation lifetime with an hourly expiry task.
- `spend_meter_usage_from_response()` for both common usage shapes, with cached and reasoning tokens as subsets.
- Unpriced models denied by default (`unpriced_model`); the `allow_unpriced` setting lets them through, flagged and logged.
- Price table: shipped format with no prices, operator overrides, import and export with dry-run diff, prefix rows, `price_version`, staleness, `reprice` for unpriced rows.
- Cap alerts `spend_meter_cap_warning` and `spend_meter_cap_reached`, once per scope per window.
- Dashboard widget, network widget, settings screen, admin notices.
- WP-CLI `wp spend-meter`: status, report, check, caps, kill, prices, reprice, reservations, export, prune.
- Retention, uninstall with an option to keep the ledger, must-use loader.

[Unreleased]: https://github.com/IndianOpinion/spend-meter/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/spend-meter/releases/tag/v0.1.0
