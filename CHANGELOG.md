# Changelog

## Unreleased

### Added
- `PackageStatus`: `on_hold`, `customs_hold` and `returning`.

## 0.2.0 - 2026-12-11

### Changed
- `ApiException` messages now include the `errors` details (`field: detail`, `base` without prefix).
- Argument errors raised before a call (ids, tracking number, wallet type, webhook URL, idempotency key, missing webhook secret) are `InvalidParametersException` instead of `\InvalidArgumentException`. Constructor configuration errors of `TassiClient` still throw `\InvalidArgumentException`.
- `TassiClient::SANDBOX_URL`, `PRODUCTION_URL` and `ENVIRONMENTS` are private: the API URL is internal.
- API keys must match `^tassi_sec_[A-Za-z0-9_-]+$`.
- A negative `unit_value` is reported as "must be 0 or more".

### Added
- `Environment` constants (`SANDBOX`, `PRODUCTION`, `ALL`); `TassiClient::ENV_*` remain as aliases.
- `TassiClient::request()` accepts an `$idempotencyKey`, so a keyed POST is retried.
- `ApiException::isTemporary()` and `Amount::fromCents()`.
- `Shipments::confirm()` validates the route id.
- CHANGELOG, CI (PHP 8.1-8.4) and php-cs-fixer.

## 0.1.3 - 2026-12-04

- API values are available as constants: `OptionType`, `PackageStatus`, `LabelStatus`, `WalletMovementType`, `WebhookEndpointStatus`, `Currency`.

## 0.1.2 - 2026-12-04

- Version bump only (`VERSION` set to 0.1.2).

## 0.1.1 - 2026-12-04

- Library, messages and README translated to English.
- `environment` option (`sandbox` by default), 409 idempotency handling, safer retries.
