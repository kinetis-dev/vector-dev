# Changelog

All notable changes to `kinetis/vector-demo` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.5.1] - 2026-12-29

### Security

- Requires `openspout/openspout` ^5.20.2. Releases up to 5.20.1 carry
  GHSA-7g7f-p94m-g5hm and GHSA-pq3h-25qj-3r5g: their XLSX and ODS
  readers exhaust memory on a crafted file.

## [1.5.0] - 2026-12-29

### Changed

- Every Kinetis requirement is raised to its latest release
  (`kinetis/framework` ^1.42.0, `kinetis/database-bridge` ^1.8.0,
  `kinetis/mcp` ^1.13.0, `kinetis/mcp-protocol` ^1.3.1,
  `kinetis/orbitron` ^1.17.0, `kinetis/queue` ^1.13.0,
  `kinetis/neuron` ^1.6.6, `kinetis/http-server` ^1.1.3 and the rest),
  as are `openspout/openspout` ^5.20.0 and the development tools:
  `phpunit/phpunit` ^13.5.7 and `vimeo/psalm` ^7.58.0.
- `AGENTS.md` follows Orbitron 1.17, whose tools and commands all read
  and none writes to the project.
- The `app` service is health-checked on the framework's readiness
  route, `/__kinetis/ready`: healthy once MySQL, both PostgreSQL
  databases, the queue on Redis and the upload storage answer.
- `VECTOR_IDEMPOTENCY=true` in `backend/.env.example`: Vector's
  create, action, batch and import requests honour an `Idempotency-Key`,
  claimed in the Redis cache, and CORS allows the header for
  `VECTOR_UI_ORIGIN`.
- The framework's `CrossOriginProtectionMiddleware` runs on every
  request, trusting `VECTOR_UI_ORIGIN`: a state-changing request a
  browser sends from another origin answers `403`, including a hosted
  session's request with a valid CSRF token.

## [1.4.0] - 2026-12-24

### Changed

- Breaking: the application is served by `kinetis-serve`
  (`kinetis/http-server` ^1.1.1), the Kinetis HTTP server, on port 8080:
  four server processes, each booting the application once and serving
  many requests at once on the native database drivers. It answers the
  files under `public/` itself (`APP_STATIC_ROOT`, with
  `APP_STATIC_CACHE_CONTROL`), is health-checked on
  `/__kinetis/health` and drains on `SIGTERM`. It is the only HTTP
  service, and `APP_HOST_PORT` moves its host port.
- Breaking: the event loop is the `kinetis_eventloop` extension, through
  `kinetis/eventloop-revolt-bridge` ^1.0.3, which runs Revolt on it;
  the demo requires `ext-kinetis_eventloop` and `ext-eio`, the
  non-blocking file I/O `kinetis/storage` and the static files run on.
- One PHP image for `app`, `worker` and `scheduler`, on the official
  non-thread-safe PHP 8.6.1 image, `php:8.6.1-nts-alpine`
  (`php:8.5.14-cli-alpine` with the `PHP_IMAGE` build argument).
  `kinetis_eventloop` is installed from its release's prebuilt binary,
  checked against the release's checksums; `eio` 4.0.2 is built with PIE.
  Every long-running process runs as the unprivileged `kinetis` user,
  so run `demo:seed` with `--user kinetis`; the entrypoint hands the
  session and storage volumes to it.
- opcache and the tracing JIT are on for the CLI, so for the server;
  the PHP 8.5 image, which carries pcov, runs without the JIT.
- `GET /_demo/runtime` reports the server, the event loop's class,
  driver and backend, the filesystem driver and the PHP build's thread
  safety.
- Every Kinetis requirement is raised to its latest release
  (`kinetis/framework` ^1.39.3, `kinetis/persistence` ^1.10.1,
  `kinetis/neuron` ^1.6.2, `kinetis/queue` ^1.12.1, `kinetis/storage`
  ^1.3.4 and the rest).
- The development tools are raised to their latest releases:
  `phpstan/phpstan` ^2.4.1, `phpunit/phpunit` ^13.5.5 and
  `vimeo/psalm` ^7.50.0. The frontend requires `vuetify` ^4.4.2.

### Security

- Requires `openspout/openspout` ^5.16.2. Releases up to 5.16.0 carry
  GHSA-84qc-g7hh-cwgg: their ODS and XLSX readers exhaust memory on a
  crafted file.

## [1.3.0] - 2026-12-20

### Changed

- Breaking: requires PHP 8.5 or 8.6 (`>=8.5 <8.7`). The images build on
  PHP 8.5.14 by default, and FrankenPHP is 1.14.2.
- Every Kinetis requirement is raised to its latest release
  (`kinetis/framework` ^1.38.1, `kinetis/mcp` ^1.12.1 and the rest), as
  are `openspout/openspout` ^5.16.0 and the development tools:
  `phpunit/phpunit` ^13.5.4, `vimeo/psalm` ^7.45.2 and
  `infection/infection` ^0.35.16.

## [1.2.0] - 2026-12-06

### Changed

- The demo's label translations are the project's
  `lang/{locale}/vector.php`, read by `kinetis/i18n`, which comes with
  `kinetis/vector`. The admin's messages arrive in the user's language,
  and a user who has not chosen one gets their browser's.

### Removed

- The `translations/{locale}.php` files and `VECTOR_TRANSLATIONS_DIR` in
  `.env.example`: `kinetis/vector` does not read them. The labels
  they translated are in `lang/{locale}/vector.php`.

## [1.1.0] - 2026-12-06

### Added

- A customer may buy for a company, an embedded value stored in the
  customer's own row: its name, its VAT number (a value object a
  converter stores as normalized text) and a billing address embedded in
  it, all optional. The migration
  `20261206000001_add_customers_company_and_tax_rates` adds the columns.
- Tax rates, a readonly class administered at `tax-rates`: created and
  deleted, never edited. The same migration adds `tax_rates`, and the
  seeder fills four rates.
- An order keeps the number it was placed under: `Order::$number` is
  readonly, so the order form writes it on create only.

### Changed

- Requires the latest `kinetis/*` releases: `kinetis/framework` ^1.34.0,
  `kinetis/orm` ^1.17.1, `kinetis/persistence` ^1.6.0,
  `kinetis/database-bridge` ^1.5.0, `kinetis/query-builder` ^1.8.8,
  `kinetis/queue-sql` ^1.7.0, `kinetis/auth-jwt` ^1.5.6,
  `kinetis/authorization` ^1.0.10, `kinetis/cache-redis` ^1.3.6,
  `kinetis/mcp` ^1.10.2, `kinetis/migrations` ^1.5.2,
  `kinetis/neuron` ^1.3.7, `kinetis/queue` ^1.10.4,
  `kinetis/queue-failed-jobs` ^1.2.2, `kinetis/queue-redis` ^1.8.7,
  `kinetis/session` ^1.4.2 and `kinetis/storage` ^1.2.10, and for
  development `kinetis/mcp-docs` ^1.10.1, `kinetis/mcp-protocol` ^1.1.5
  and `kinetis/orbitron` ^1.14.0.
- Ships with `kinetis/vector` 1.1.0, `kinetis/vector-ai` 1.0.1 and
  `@kinetis/vector-ui` 1.0.1.

## [1.0.2] - 2026-12-05

### Changed

- Ships with the `kinetis/vector` patch release that tidies the job store and the rich-text field compile.

## [1.0.1] - 2026-12-04

### Changed

- The backend requires and passes PHPStan 2.4.

## [1.0.0] - 2026-12-02

### Changed

- The first stable release, 1.0.0.
- Requires `kinetis/vector` 1.0.0 and `kinetis/vector-ai` 1.0.0.
- The decoupled admin requires `@kinetis/vector-ui` 1.0.0.

## [0.1.2] - 2026-12-02

### Changed

- `docker compose up` starts the decoupled admin on `localhost:3000`
  with the rest of the stack.
- The README sets `JWT_SECRET` as a step of its own, before the stack
  starts.

## [0.1.1] - 2026-12-02

### Changed

- Requires `kinetis/vector` 0.23.2.
- The decoupled admin requires `@kinetis/vector-ui` 0.20.2, `nuxt`
  `^4.7.0` and `vuetify-nuxt-module` `^1.0.0-rc.7`.
- The PHPUnit suite's application logs nothing: the failure paths the
  tests take on purpose do not print log lines to the test output. A
  test that asserts on log output binds its own logger.

## [0.1.0] - 2026-12-01

### Added

- The Vector demo as a Composer project of its own, `kinetis/vector-demo`:
  `composer create-project --no-install kinetis/vector-demo vector`, then
  `docker compose up` from the project's root. It requires exactly the
  `kinetis/vector` and `kinetis/vector-ai` releases cut beside it, and
  the decoupled admin in `frontend/` exactly the `@kinetis/vector-ui`
  release they pin.
- The hosted admin is the default: `vector:install-ui` installs the
  pinned `@kinetis/vector-ui` release from npm. The decoupled admin runs
  under the `ui` profile.
- The AI features are on out of the box, on a scripted `fake` provider
  (`VECTOR_AI_PROVIDERS=demo`); anything it has no reply for is answered
  with the sentences it does answer.
- `AGENTS.md` and the MCP configuration for building on the demo with an
  AI coding agent through Orbitron.
