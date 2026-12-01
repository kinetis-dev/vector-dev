# Changelog

All notable changes to `kinetis/vector-demo` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
