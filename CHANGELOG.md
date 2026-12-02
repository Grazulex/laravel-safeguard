# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [v1.12.0] - 2026-12-02

### Security

- `no-secrets-in-code`: `*` in patterns stands for identifier characters (the shipped patterns matched nothing before), scan paths are resolved from the project root, a warning is raised when no configured path exists, and secret values are redacted in reports. See [GHSA-8wp4-qpww-9jpc](https://github.com/Grazulex/laravel-safeguard/security/advisories/GHSA-8wp4-qpww-9jpc).
- `csrf-enabled` fails when an exclusion matches every route and lists partial exclusions in `excluded_uris`.
- `database-connection-encrypted` only accepts settings the drivers actually apply (`sslmode` alone for MySQL and `TrustServerCertificate` alone for SQL Server are reported); `mariadb` is checked like MySQL.
- `composer-package-security` warns (`advisory_scan_skipped`) when the advisory scan could not run.
- `app-debug-false-in-production` treats the `prod` environment like `production`.

### Upgrade notes

- Expect new `no-secrets-in-code` findings now that the default patterns are active (review `API_*` / `AWS_*` false positives).

## [v1.7.0] - 2026-11-11

### Changed
- `composer-package-security` rule now runs a real `composer audit --locked --format=json --no-interaction --no-plugins` and maps the live advisories (keyed by package name) into issues, instead of checking a hardcoded placeholder dataset of two Symfony advisories. The installed version is resolved from `composer.lock`, and every advisory carries its title, CVE, link, severity and affected version ranges (#36, #43)
- The Composer exit-code bitmask (0-3) is tolerated, and the advisory scan is skipped with a distinct reason when Composer is missing or when the audit cannot run, rather than reporting made-up results (#43)
- Result details now include an `advisory_scan` key (`completed`, `skipped (composer not available)` or `skipped (composer audit could not run)`); `package_audit` stays keyed by package name only (#43)

### Removed
- `fixed_in` is no longer reported for advisories: `composer audit` does not provide it. Use `affected_versions` and `link` instead (#43)

## [v1.6.1] - 2026-11-07

### Changed
- Dependency floors raised: `pestphp/pest` `^3.8|^4.7|^5.3`, `larastan/larastan` `^3.14` (#42)

## [v1.6.0] - 2026-11-05

### Added
- Pest 5 support: `pestphp/pest` and `pestphp/pest-plugin-laravel` accept `^5.0` (dev dependencies only) (#41)

## [v1.5.1] - 2026-11-01

### Changed
- Dependency floors raised: `nesbot/carbon` `^3.15`, `symfony/yaml` `^7.4|^8.1`, plus dev tooling (Pint, Pest, Larastan, Rector, Doctrine DBAL) (#40)

## [v1.5.0] - 2026-10-08

### Changed
- **Minimum PHP version is now 8.4**: PHP 8.3 is no longer supported (#32)
- CI test matrix now runs PHP 8.4 and 8.5 (#32)

### Fixed
- `database-connection-encrypted` rule: MySQL SSL options are now read from `Pdo\Mysql::ATTR_SSL_*` (the `PDO::MYSQL_ATTR_*` constants are deprecated since PHP 8.5), and the rule no longer fails with an undefined constant when `pdo_mysql` is not loaded (#32)

## [v1.4.1] - 2026-09-17

### Fixed
- `csrf-enabled` rule: the check now inspects the router's real `web` middleware group instead of a non-existent `app.middleware_groups.web` config key, and recognises Laravel 13's `PreventRequestForgery` middleware (as well as `VerifyCsrfToken` and any subclass). Previously the rule reported "CSRF protection is disabled" on every Laravel 13 application.

### Changed
- Applied Rector (code quality / type declarations): repeated strict comparisons collapsed into `in_array(..., true)`, and explicit parameter/return types added to arrow functions. No behaviour change.
- GitHub Actions: `actions/checkout` bumped to v5 and `softprops/action-gh-release` to v2.

## [v1.4.0] - 2026-09-17

### Added
- Laravel 13 support (`illuminate/support` and `illuminate/contracts` `^12.19|^13.0`).
- Symfony 8 support for `symfony/yaml` (`^7.3|^8.0`).
- CI test matrix now covers PHP 8.3 / 8.4 with Laravel 12 (testbench 10) and Laravel 13 (testbench 11), in `prefer-lowest` and `prefer-stable` modes.

### Changed
- PHP 8.3 is the minimum supported version.
- Dev dependencies updated: `orchestra/testbench` `^10.0|^11.0`, `pestphp/pest` `^3.8|^4.0`, `pestphp/pest-plugin-laravel` `^3.2|^4.0`.
- Release workflow now runs against Laravel 13.
- README badges and requirements updated for Laravel 12 / 13.

### Fixed
- `rector.php`: removed the `strictBooleans` prepared set, which no longer exists in Rector 2.x (the rules are part of `codeQuality`), so `composer full` runs again.

## [v1.3.0] - 2025-07-20

Previous release. See the [GitHub releases](https://github.com/Grazulex/laravel-safeguard/releases) for details.

## [v1.2.2] - 2025-07-18

Previous release. See the [GitHub releases](https://github.com/Grazulex/laravel-safeguard/releases) for details.

[Unreleased]: https://github.com/Grazulex/laravel-safeguard/compare/v1.7.0...HEAD
[v1.7.0]: https://github.com/Grazulex/laravel-safeguard/compare/v1.6.1...v1.7.0
[v1.6.1]: https://github.com/Grazulex/laravel-safeguard/compare/v1.6.0...v1.6.1
[v1.6.0]: https://github.com/Grazulex/laravel-safeguard/compare/v1.5.1...v1.6.0
[v1.5.1]: https://github.com/Grazulex/laravel-safeguard/compare/v1.5.0...v1.5.1
[v1.5.0]: https://github.com/Grazulex/laravel-safeguard/compare/v1.4.1...v1.5.0
[v1.4.0]: https://github.com/Grazulex/laravel-safeguard/compare/v1.3.0...v1.4.0
[v1.3.0]: https://github.com/Grazulex/laravel-safeguard/compare/v1.2.2...v1.3.0
[v1.2.2]: https://github.com/Grazulex/laravel-safeguard/releases/tag/v1.2.2
