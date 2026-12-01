# End-to-end tests

Playwright, driving the demo admin in a real browser against the running
stack, in both of its deployment modes:

| Project | What it drives | How it signs in |
|---|---|---|
| `standalone` | the Nuxt dev server, `http://localhost:3000` | a bearer token from `POST /auth/login` |
| `hosted` | the bundle the PHP application serves, `http://localhost:8080/vector/ui` | the application's own `/login` form (session cookie) |

A spec named `*.standalone.spec.ts` or `*.hosted.spec.ts` runs in that
project only; every other spec runs in both.

## Running it

The suite is the Vector repository's own: the published demo
(`kinetis/vector-demo`) leaves it out, and its `e2e` service is in the
monorepo's overlay. From `demo/`, with
`COMPOSE_FILE=docker-compose.yml:docker-compose.monorepo.yml` exported
(docs/contributing.md), the stack up, migrated and seeded (see the root
README), and the hosted bundle built and installed once:

```sh
docker compose exec node pnpm generate:hosted
docker compose exec app vendor/bin/kinetis vector:install-ui --from=/workspace/packages/vector-ui/dist/static
docker compose restart app
```

then:

```sh
docker compose run --rm e2e                                # everything, both projects
docker compose run --rm e2e test --project hosted          # one project
docker compose run --rm e2e test tests/tags.spec.ts        # one file
docker compose run --rm e2e test -g "searches by SKU"      # by title
```

The hosted project runs every spec except the `*.standalone.spec.ts`
files against that bundle. The AI specs run there too and assert that
the page reports no CSP violation (`support/csp.ts`).

The `e2e` service is the Playwright image, with Chromium, and is not
started by `docker compose up`. Everything after the service name goes
to `playwright`. Its packages come from the workspace, installed by
the `node` service, so `node` must have finished its `pnpm install`.

The browser runs inside that container, while the admin calls the API
at `localhost:8080`. `E2E_FORWARD` has the global setup forward the
container's own `localhost:3000` and `localhost:8080` to `node` and
`nginx`, so origins, CORS and cookies are exactly what a browser on the
host sees. The global setup also waits for the stack and loads the
standalone admin once, so the dev server's first compile is not charged
to the first test.

## AI specs

`ai.spec.ts` checks the demo as it ships, with no AI provider. The
other `ai-*.spec.ts` files drive the AI features against the demo's
scripted `fake` provider and are skipped unless the run says that is
the provider, with `VECTOR_E2E_FAKE_AI=1`. The descriptor reports only
that some provider is configured, and against a real one these specs
would call the model, fail on its answers and cost money. Configure the
fake provider in `backend/.env` (`VECTOR_AI_PROVIDERS=demo` and
`VECTOR_AI_DEMO_TYPE=fake`), recreate `app`, then:

```sh
docker compose run --rm -e VECTOR_E2E_FAKE_AI=1 e2e
```

With the flag set, a stack that reports no AI feature fails these specs
instead of skipping them.

A failure keeps its trace and screenshot in `test-results/`. The HTML
report is in `playwright-report/`, served with:

```sh
docker compose run --rm -p 9323:9323 e2e show-report --host 0.0.0.0
```

The hosted project tests the bundle last installed, not the layer's
current source: build and install it again after changing the UI.

## Documentation screenshots

`tests/screenshots.standalone.spec.ts` is not a test. It captures the
documentation's screenshots into `docs/_static/screenshots/`, as
`<name>-light.png` and `<name>-dark.png`, and is skipped unless
`VECTOR_SCREENSHOTS=1`. Its AI captures need the fake provider and
`VECTOR_E2E_FAKE_AI=1`, as the AI specs do:

```sh
docker compose run --rm -e VECTOR_SCREENSHOTS=1 -e VECTOR_E2E_FAKE_AI=1 e2e test tests/screenshots.standalone.spec.ts
```

Run it on the stock data set (`demo:seed --fresh`) with the flaky
queue jobs (`demo:queue-flaky --count=20 --failure=40`) failed.

First, in a `beforeAll`, `support/screenshot-data.ts` makes through the
API what the seed does not: SKU-00014's audit, the saved views *Low
stock* (shared) and *Drafts*, and a finished export and import with
their notifications. It writes only what is missing, so a second run
adds nothing. None of the views is a default, which would open the
products list filtered for every other spec.

Then each pair is one prepared page captured twice. The admin follows
`prefers-color-scheme` while **Settings → Branding → Default theme** is
*System*, so the spec switches the emulated scheme in place. The
`admin` fixture keeps the UI in English. The capture only reads: it
submits nothing, cancels every dialog, and aborts any request from the
page that is not a read, failing the capture if there was one. See
"Documentation screenshots" in `docs/contributing.md`.

## What it assumes

- The seed: `e2e@vector.local`, the suite's own admin, and
  `editor@vector.local` (no admin access), both with the password
  `password`, and 150 products, `SKU-00001` to `SKU-00150`. No test
  leaves a product behind: the one product a test creates, the copy of
  `SKU-00042` that `duplicate.spec.ts` saves under a unique SKU, is
  deleted for good afterwards, even when the test fails, and no test
  deletes a seeded one. A database seeded before the suite had
  its own account gets it from `demo:seed` without `--fresh`, which adds
  just that account and changes nothing else.
- One run at a time, one test at a time (`workers: 1`). The suite
  writes to the demo databases: what a test creates it names uniquely
  (`unique()`) and removes afterwards, even when it fails (`cleanup`).
- The suite's admin's saved UI preferences (list columns, language and
  the like) are cleared before each test, so every list starts from its
  defaults, and some tests change them. That is why the suite has an
  account of its own: a person using the demo as `admin@vector.local` at
  the same time neither loses their preferences nor changes the suite's
  (a language picked in the browser used to reach the tests' pages).

## Known bugs

A test that pins a known bug is marked `test.fail`, with a comment above
it saying what is wrong. It describes what the admin should do. It
passes while the bug is there, and fails once the bug is fixed, as the
reminder to turn it back into a plain `test`. The layer's Vitest suite
uses `it.fails` the same way.

## Layout

```text
playwright.config.ts    the two projects, timeouts, reporters
support/global-setup.ts forwards the ports, waits for the stack, warms up the dev server
support/fixtures.ts     accounts, signIn(), the admin/api/cleanup fixtures, unique()
support/csp.ts          watchCsp(): the CSP violations a page reports
support/screenshot-data.ts  the data the docs screenshots show, made through the API
tests/                  the specs
tests/screenshots.standalone.spec.ts  the docs screenshots, only with VECTOR_SCREENSHOTS=1
```
