---
name: push-ready
description: Pre-push checklist for this repository. Run it before any push of a branch, and report what passed. It never stages, commits or pushes.
---

# Push ready

A checklist to complete before a branch is pushed. It reads and runs
checks only: it never stages, commits or pushes, and it does not fix
what it finds. Report each step as passed, failed (with the output) or
not applicable, and stop at the first failure that needs a change.

Pushing stays the human's decision. Completing this checklist does not
authorize a push.

## 1. One base

Resolve the base once and use it for every step below:

```sh
BASE="${VECTOR_BASE_REF:-refs/remotes/origin/main}"
git rev-parse --verify --quiet "$BASE^{commit}"
test "$(git rev-parse --is-shallow-repository)" = false
git merge-base --is-ancestor "$BASE" HEAD
git diff --name-only "$BASE"...HEAD
```

Stop when the base does not resolve, the clone is shallow (the versions
check reads history), or the base is not an ancestor of `HEAD` (rebase
or merge the base first). The last command is the branch's changed
files: it decides which steps below apply.

## 2. Versions

`docs/releasing.md` ("Bumping in the pull request") is the rule. Check
the changed files against it:

- One bump per product per branch, with `node scripts/bump.mjs <product>
  <patch|minor|major>`, after its CHANGELOG's `## [Unreleased]` entry is
  written. The versions check measures the branch against its merge
  base as one change, so a second bump of the same product is refused.
- A change under `packages/vector` bumps `vector`.
- A change under `packages/vector-ui` bumps `vector-ui` and `vector`
  too: `bump.mjs vector-ui` moves `packages/vector/resources/ui.json`,
  which is a `packages/vector` change.
- A change under `packages/vector-ai` bumps `vector-ai`.
- A change under `demo/`, or under any package, bumps `vector-demo`
  too: the demo includes every package's path and releases with each.
- `bump.mjs` keeps the demo's requirements on the new versions: exactly
  in `demo/backend/composer.json` (`vector`, `vector-ai`) and
  `demo/frontend/package.json` with `pnpm-lock.yaml` (`vector-ui`). On
  a `vector` or `vector-ai` minor or major bump it also moves the
  `dev-main as X.Y.0` alias in `demo/backend/composer.monorepo.json`;
  then update `demo/backend/composer.monorepo.lock` in the stack
  (`docker compose exec app composer update kinetis/vector kinetis/vector-ai`).
- A `vector` major bump also moves `kinetis/vector`'s `^X.0` constraint
  in `packages/vector-ai/composer.json` by hand (so `vector-ai` is
  bumped too).

Then run the versions check against the same base:

```sh
node scripts/validate-versions.mjs --base="$(git merge-base "$BASE" HEAD)"
```

## 3. Script tests

```sh
node --test 'scripts/*.test.mjs'
```

This is `pnpm test:scripts`. Run it on the host: in the demo's `node`
container, git is not installed and the tests that need it are skipped.

## 4. Monorepo

```sh
node scripts/validate-monorepo.mjs
```

## 5. Tests and static analysis of the touched packages

From `demo/`, in the Docker stack started with the monorepo's overlay
(`COMPOSE_FILE=docker-compose.yml:docker-compose.monorepo.yml`;
`AGENTS.md`, `docs/contributing.md`):

PHP, when `packages/vector`, `packages/vector-ai` or `demo/backend`
changed:

```sh
docker compose exec app composer validate --strict
docker compose exec app composer validate --strict --no-check-all composer.json
docker compose exec app vendor/bin/phpunit
docker compose exec -e VECTOR_TEST_DB_CONNECTION=default app vendor/bin/phpunit
docker compose exec app composer phpstan
docker compose exec app composer psalm
```

The UI layer, when `packages/vector-ui` or `demo/frontend` changed:

```sh
docker compose exec node pnpm lint
docker compose exec node pnpm typecheck
docker compose exec node pnpm test
```

## 6. Docs

When `docs/` changed, build the manual strictly, as `ci.yml`'s docs job
does, from the repository root:

```sh
docker run --rm -v "$PWD/docs":/docs -w /docs python:3.12-slim \
  sh -c "pip install -q -r requirements.txt && sphinx-build -W --keep-going -b html . _build/html && python -m pagefind --site _build/html"
python3 docs/tools/check_url_baseline.py check docs/_build/html
```

## CI only

Infection (`infection.yml`), SonarQube Cloud (`sonarqube.yml`) and
Semgrep (`semgrep.yml`) run in CI only. This checklist does not cover
them; their results arrive on the pull request, and the release gate
waits for all three on `main`.
