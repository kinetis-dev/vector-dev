# The demo application

The Vector repository ships a complete Kinetis application administered
by Vector, the one the packages are developed and tested against. It
has two business domains on two databases, so every field type and
relation shape Vector administers is exercised:

- a shop on MySQL: customers, orders, products, categories and tags;
- a support desk on PostgreSQL: teams, agents, tickets, replies and
  labels.

It runs both admin modes, background jobs on a real queue, the queue
dashboard ({doc}`queues`), a seeded catalog, and `kinetis/vector-ai`
({doc}`ai`) on a `fake` provider that needs no model: `backend/.env.example`
configures it (`VECTOR_AI_PROVIDERS=demo` and `VECTOR_AI_DEMO_TYPE=fake`),
and `App\Vector\Ai\DemoAiReplies` scripts what it answers. Type
*paid orders over 500* on the Orders list to try plain-language
filters. Empty `VECTOR_AI_PROVIDERS` to run the demo without AI: its
*AI assistant* settings group is still there, and no AI feature is
offered. The demo's profiles opt out of AI, and the users' e-mail field
does.

The demo is published on its own, as the Composer project
`kinetis/vector-demo` ({doc}`releasing`): the same application, which
installs `kinetis/vector` and `kinetis/vector-ai` from Packagist and
the hosted admin from npm, at exactly the versions released beside it.

Then try the assistant, in the hosted admin at
`localhost:8080/vector/ui`, the published demo's default, or in the
standalone admin (`localhost:3000`):

1. Open the Products list and click the sparkle button in the app bar.
   The drawer opens beside the page; its context line reads *Products
   list*.
2. Ask *Which products are low on stock?* The scripted run calls
   `vector_query` for the active products with 10 or fewer in stock (the
   drawer shows the tool it read with) and the answer streams in,
   naming `products#1`.
3. Click `products#1`: the record opens, and the drawer and its
   conversation stay, now about *Product #1*.
4. Press ⌘J (Ctrl+J) to close the drawer, and again to open it: the
   conversation is still there. *New conversation* starts afresh.

And the assistant proposing changes: turn *Assistant may propose
changes* on in the AI settings, open *Product #9* and ask *Set the stock
of products#9 to 42.* The scripted run reads the product with
`vector_get` and proposes the new stock with `vector_update`; nothing
changes yet. The drawer shows a card with the stock now and the stock
proposed: *Approve* writes it as you (the product's Audit shows the update *via
assistant*) and the assistant acknowledges your decision; *Reject*
(try *Set the stock of products#9 to 7.*) changes nothing. The
`scheduler` service sweeps stale proposals every hour
(`vector-ai:approvals:prune`, {doc}`ai/operations`).

And writing help: edit an order, type *Please make sure to call the
customer before the delivery, because the customer has asked us to call
ahead before the parcel is delivered.* in its notes, and choose *Writing
help* → *Shorten* under them: the shorter text shows beside yours, and
*Replace* puts it in the input for you to save.

And bulk proposals: select orders on the Orders list and run *Propose AI
rewrites of Notes* (`App\Vector\Actions\TidyOrderNotes`, a
`ProposeRewrites` the orders list in their `actions()`). The queue
worker sends each selected order's notes, one call per order, and the
job leaves a CSV of `id,notes` proposals on the **Jobs** page; orders
without notes are left out and counted. Nothing changes until you import
that CSV on the Orders list in *Update existing records* mode keyed by
ID; then each order's Audit shows the change as your own update. With the demo's
scripted provider every proposal is its fallback reply, below; with a
real provider it is the corrected text ({doc}`ai/writing-help`).

Any other question or text gets the scripted provider's fallback
(`DemoAiReplies::FALLBACK`): *No reply is scripted for this message.*,
followed by the sentences above that it does answer; with a real provider configured instead
(VECTOR_AI_PROVIDERS, {doc}`ai/setup`) the assistant answers what is asked,
and writing help works on any text, but not on an identifier such as a
product's SKU, a unique string, which it leaves alone.

## Run it

Docker is the only requirement. As a project of your own, from
Packagist:

```console
docker run --rm -v "$PWD":/app -w /app composer:2.11 \
    create-project --no-install kinetis/vector-demo vector
cd vector
cp backend/.env.example backend/.env    # then set JWT_SECRET, as the file explains
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user www-data app vendor/bin/kinetis demo:seed
docker compose exec app vendor/bin/kinetis vector:install-ui
docker compose restart app frankenphp
```

Open `http://localhost:8080/vector/ui` and sign in as
`admin@vector.local` with the password `password`. The project's
`README.md` covers the decoupled admin, which runs under the `ui`
profile there (`docker compose --profile ui up -d node`).

In the Vector repository, run it from `demo/` with the monorepo's
overlay ({doc}`contributing`), which installs the packages from
`packages/` and starts the decoupled admin with the rest:

```console
export COMPOSE_FILE=docker-compose.yml:docker-compose.monorepo.yml
cp backend/.env.example backend/.env    # then set JWT_SECRET, as the file explains
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user www-data app vendor/bin/kinetis demo:seed
```

Open `http://localhost:3000` and sign in as `admin@vector.local` with the
password `password`. Every `docker compose` command on this page runs
from `demo/`, the published project's root.

## What runs

| Service | Address | What it is |
|---|---|---|
| `nginx`, `app` | `localhost:8080` | The API: nginx and PHP-FPM. `/openapi` in development. Set `NGINX_HOST_PORT` to publish it on another host port when 8080 is taken. |
| `frankenphp` | `localhost:8081` | The same application under FrankenPHP worker mode, Kinetis's primary runtime: 12 worker threads on the native database drivers. |
| `node` | `localhost:3000` | The standalone admin: `nuxt dev` for `demo/frontend`, which extends `@kinetis/vector-ui`; in the published project, only under the `ui` profile. |
| `worker` | none | `queue:work --queue=default,vector`: the application's jobs first, then Vector's. |
| `scheduler` | none | Every hour, `vector:jobs:reap` (jobs whose worker died are marked failed), then `vector-ai:approvals:prune` (stale assistant proposals, and the rewrite proposal rows of ended jobs), then `vector:jobs:prune --days=30` (jobs finished more than 30 days ago), in the order {ref}`ai-bulk-retention` gives. In production your scheduler runs these ({ref}`scheduling <scheduling>`). |
| `mysql` | `localhost:3306` | The shop, and the SQL queue table the test suite uses. `vector` / `vector`. Set `MYSQL_HOST_PORT` to publish it on another host port when 3306 is taken. |
| `postgres` | `localhost:5432` | `vector_support`, the support desk (connection `support`), and `vector_admin`, Vector's own tables (connection `admin`). `vector` / `vector`. |
| `redis` | `localhost:6379` | The job queue (connection `jobs`) and, in database 1, the cache holding sign-in throttling and refresh tokens. |

The demo is mounted at `/workspace/demo`, and in the Vector repository
the overlay mounts the whole repository at `/workspace`.
`demo/backend/vendor/` and the `node_modules/` directories are named
volumes. Uploaded files live
on the private `storage` volume, shared by `app`, `worker`,
`scheduler` and `frankenphp` and never served by nginx or Caddy. The file sessions are a
volume too, so one browser session holds on both ports. Request bodies
may be up to 12 MB (`MAX_BODY_SIZE` and nginx's `client_max_body_size`).

The databases are PostgreSQL 18, MySQL 9.7 and Redis 8, each on its own
named volume. A stack created on PostgreSQL 17 or MySQL 8.4 holds data
the new servers cannot take over: PostgreSQL 18 does not open a 17 data
directory and keeps its data under `/var/lib/postgresql` rather than
`/var/lib/postgresql/data`, and once MySQL 9.7 has upgraded a data
directory in place, 8.4 cannot open it again. Redis 8 reads Redis 7's
data as it is. The demo's data is seeded, so recreate the two database
volumes and seed again:

```console
docker compose rm --stop --force postgres mysql
docker volume rm vector-demo_postgres vector-demo_mysql
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user www-data app vendor/bin/kinetis demo:seed
```

`migrate` refuses to run when an applied migration's file differs from
the checksum recorded when it ran: a demo database created before a
committed migration was edited.
Recreate the demo's databases (`down -v` deletes them) and seed again:

```console
docker compose down -v
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user www-data app vendor/bin/kinetis demo:seed
```

An application that published Vector's stubs keeps its own copies, which
no package update changes, so it has nothing to do.

A PHP change applies on the next request on `:8080`, and the admin UI
hot-reloads. `:8081` keeps the code each worker thread booted with, so
restart it after editing PHP, and after `vector:install-ui`:

```console
docker compose restart frankenphp
```

PHP errors go to the log, not into responses:

```console
docker compose logs -f app          # PHP-FPM
docker compose logs -f frankenphp   # FrankenPHP
```

## FrankenPHP worker mode

`frankenphp` runs the same `public/index.php` as PHP-FPM, from the same
mounts and `backend/.env`, but each of its worker threads boots the
application once and then serves request after request. `DB_DRIVER=auto`
selects the native non-blocking MySQL and PostgreSQL clients there, and
PDO under PHP-FPM, the queue worker and the CLI. Its Caddyfile is
`docker/Caddyfile`.

`app`, `worker` and `frankenphp` are built from one `docker/Dockerfile`.
PHP-FPM's PHP and FrankenPHP's are separate builds (one thread-safe, one
not), so a compiled extension cannot move between them. Both targets
run the same recipe instead, `docker/php-extensions.sh`. It builds
pcov, uv and event with [PIE](https://github.com/php/pie), pinned to
exact versions, from a binary mounted only while the recipe runs. The
PHP minor version, the FrankenPHP release and the PIE release are set
once, at the top of the Dockerfile, and one `docker compose build`
rebuilds every PHP image.

Two scripts check and measure it:

```console
bin/check-frankenphp   # the worker, the extensions, worker mode, the drivers and request isolation
bin/benchmark          # Vector's list endpoints on both runtimes
```

`bin/benchmark` prints its report as Markdown: latency, throughput and
the statements each request sends, per endpoint and runtime. Run it
alone, with nothing else using the stack.

`bin/check-frankenphp` exits nonzero when any check fails:

- **The worker script.** It must be `public/index.php`, the script
  `php_server` routes every request to. Any other worker script fails
  loudly, not by falling back to classic mode. A script that never calls
  `frankenphp_handle_request()` stops FrankenPHP from starting at all.
  One that does call it leaves `public/index.php` on FrankenPHP's
  regular threads, where Kinetis still picks its FrankenPHP adapter and
  every request is a `500` (`frankenphp_handle_request() called while
  not in worker mode`). The check reads the worker file from Caddy's own
  configuration and names that cause.
- **The extensions.** `app` and `frankenphp` load the same extensions,
  Zend extensions such as OPcache included, at the same versions, on the
  same PHP version.
- **OPcache.** PHP-FPM behind nginx and the FrankenPHP worker run with
  the same OPcache setting, as each one reports it through
  `GET /_demo/runtime` (the CLI has a setting of its own).
- **(a) Worker mode.** It sends many requests to `GET /_demo/runtime`.
  That endpoint reports the boot that answered and how many requests
  that boot has served. Fewer boots than requests, with climbing counts,
  is a persistent worker. Classic mode boots once per request.
- **(b) The native drivers.** The same document names the database
  clients `DB_DRIVER=auto` built and the event-loop driver.
- **(c) Request isolation.** Four principals (two admins, the editor
  and an anonymous caller) are interleaved at random, many requests in
  flight at once, for 25 rounds on the same threads. Every response must
  be its own principal's: the identity, the admin access, and the
  per-record `delete` permission, which differs between the two admins
  because nobody may delete their own account. `--wrong-expectation`
  inverts one expected value, to show that this check can fail.

`GET /_demo/runtime` lives in the demo application
(`src/Http/Diagnostics/`) and answers only under `APP_ENV=development`.
Under any other value, a request to that path with any HTTP method gets
the Kernel's own `404` for an unmatched path: the same status, headers
and body. `RuntimeGate` answers it before routing runs, so no method
gets the `405` that would confirm the route exists. The OpenAPI document
never lists it.

### Threads and database connections

Each worker thread runs `bootstrap.php` and builds its own pool for each
connection it uses. The `frankenphp` service sizes them in
`docker-compose.yml`. Each named connection has its own key and no
fallback to the default's; the default width is 8.

| Connection | Database | Per thread | 12 threads |
|---|---|---:|---:|
| `default` | MySQL | `DB_MAX_CONNECTIONS=4` | 48 |
| `admin` (Vector's tables) | PostgreSQL | `DB_ADMIN_MAX_CONNECTIONS=2` | 24 |
| `support` (the support desk) | PostgreSQL | `DB_SUPPORT_MAX_CONNECTIONS=2` | 24 |

PDO holds one connection per connection used, per process: up to 5
PHP-FPM children (`pm.max_children`, the image's default) and the queue
worker.

- **MySQL**, `max_connections` = 151: 12 × 4 = 48 for FrankenPHP,
  + 5 × 1 for PHP-FPM, + 1 for the queue worker = 54. That leaves 97 for
  migrations, `demo:seed` and the test suite.
- **PostgreSQL**, `max_connections` = 100: 12 × (2 + 2) = 48 for
  FrankenPHP, + 5 × 2 for PHP-FPM, + 2 for the queue worker = 60. That
  leaves 40 for the CLI and the tests.

mysqli waits through `select()`, which cannot see a descriptor numbered
above 1024. `DB_WARM_CONNECTIONS=4` opens each thread's whole MySQL pool
at boot, before any client socket exists, so its descriptors stay low.
The 48 mysqli connections in the one FrankenPHP process sit far below
that ceiling. Raise the threads (`FRANKENPHP_WORKERS`) or a pool width,
and redo both sums.

### The event loop: ext-uv and ext-event

Without a loop extension, Revolt uses `select()` too. Under FrankenPHP
the Go server's client sockets share the process's descriptor table with
the PostgreSQL and Redis clients' watchers, and a loaded worker passes
descriptor 1024. Kinetis's runtime guide therefore requires a loop
extension in a worker image. Both images carry two:

- **ext-event 3.1.6**, the stable driver the guide requires. It is the
  one Revolt uses if uv is ever dropped.
- **ext-uv 0.3.1**, which Revolt prefers when both are loaded. It has
  only 0.x releases, so it is pinned to an exact version. The guide
  names PECL's `uv-0.3.0`; the images install through PIE, and
  `amphp/uv`, uv's PIE package, publishes 0.3.1 and nothing earlier.
  It is kept because it is also kinetis/storage's native file driver:
  amphp/file does filesystem I/O through uv only when the loop runs on
  uv, and otherwise sends every call to a pool of helper processes.

`bin/check-frankenphp` reports the driver in use, which is
`Revolt\EventLoop\Driver\UvDriver`, and fails on the `select()` driver.

## The hosted admin

The hosted admin is the same UI served by the PHP application at
`/vector/ui`, behind the session sign-in at `/login`. An application
installs the published `@kinetis/vector-ui` release with
`vector:install-ui`, as the published demo does (Run it, above). In the
Vector repository the demo builds the bundle from this checkout and
installs that build instead:

```console
docker compose exec node pnpm generate:hosted
docker compose exec app vendor/bin/kinetis vector:install-ui --from=/workspace/packages/vector-ui/dist/static
docker compose restart app frankenphp
```

`pnpm generate:hosted` builds into `packages/vector-ui/dist/static`,
labelled with `packages/vector-ui/package.json`'s version, which is the
one `kinetis/vector` pins. `vector:install-ui --check` then exits 0.
The demo runs `kinetis/vector-ai`, so the admin shows its AI features
({doc}`ai`).

The end-to-end suite's AI specs run in both modes, hosted under the
shell's strict CSP: `ai.spec.ts` against the
demo as it ships, and `ai-filters.spec.ts`, `ai-assistant.spec.ts`,
`ai-approval.spec.ts` (which turns *Assistant may propose changes* on
for itself, and back) and `ai-writing.spec.ts` with the scripted `fake`
provider configured as above and `VECTOR_E2E_FAKE_AI=1` passed to the
run (`demo/e2e/README.md`). Without that flag they skip themselves, so a
stack with a real provider never sends them to the model.

Then open `http://localhost:8080/vector/ui`, or
`http://localhost:8081/vector/ui` for the same admin under FrankenPHP.
There the restart matters: a worker that booted before the bundle was
installed keeps answering a signed-in visitor `503` until it restarts.
An anonymous visitor is redirected to the sign-in page either way. A
sign-in form left open until its session expired comes back with a notice and the e-mail typed, not an
error, and signs in from there.

The hosted admin is same-origin on either port. It signs in with the
session cookie, so it needs no CORS. `VECTOR_UI_ORIGIN` names the
standalone admin's origin (`localhost:3000`), which calls the API on
`:8080` with a bearer token. The demo's global `CorsMiddleware` covers
it.

## The queue dashboard

Vector's **Queues** page (`/queues`), in the hosted and the standalone
admin alike, watches `default` and
`vector`, the two queues the `worker` serves; the demo installs
`kinetis/queue-failed-jobs`, so it shows failed jobs too. The **Overview**
dashboard also places Vector's `QueuesWidget`, a card with the waiting and
failed totals that links to the page. Both start empty. To give it
failed jobs and metrics to show, queue the demo's flaky job:

```console
docker compose exec app vendor/bin/kinetis demo:queue-flaky --count=20 --failure=40
```

Each job goes on `default` with up to three attempts and fails
`--failure` percent of them (`--count` 1 to 1000, 20 by default;
`--failure` 0 to 100, 40 by default), so the worker records retries and
failures, and a job out of attempts lands in **Failed jobs** with its
`#[Sensitive]` API key shown as `[redacted]`. `--delay=<seconds>` (0 to
900, 0 by default) holds every job back that long first, so the page
shows them waiting before the worker takes them. Admins may retry, forget,
prune and clear there; `editor@vector.local` is refused by the admin
altogether. Nothing prunes the metrics in the demo; run
`vendor/bin/kinetis vector:queues:prune-metrics` by hand when you want
them gone.

## Seed data

`demo:seed` fills the demo tables. `--fresh` empties them first,
restarting the shop's and the support desk's identifiers at 1, deleting
the stored product images, and clearing what Vector recorded: the audit
trail, the action log, saved views, jobs and their notifications, AI
approvals, rewrites and usage, and the queue metrics. Vector's settings,
preferences and stored AI keys stay. `--scale=N` multiplies the row counts, from 1 to 100
(a larger value is refused, with exit code 1, before anything is
emptied). Product images are stored in Vector's storage as an upload
would store them, so run the seed as `www-data`, the user the
application runs as. The seed writes its rows 100 at a time and lets go
of each batch, so its memory stays flat at any scale and the CLI's
128 MiB is enough:

```console
docker compose exec --user www-data app vendor/bin/kinetis demo:seed --fresh --scale=20
```

The test suite expects the stock data set. Put it back with
`demo:seed --fresh` (scale 1) after a benchmark or a scaled seed.

| Account | Password | Signs in as |
|---|---|---|
| `admin@vector.local` | `password` | An admin. |
| `editor@vector.local` | `password` | A user without admin access: refused by the admin. |
| `e2e@vector.local` | `password` | The end-to-end suite's own admin. |

## Where to look

| To see | Look in `demo/backend/` |
|---|---|
| Resources, actions, widgets, dashboards and settings groups | `src/Vector/`; `ProductResource` declares soft deletes, summaries and five actions; `OrderResource` lists without a count (`withoutCount()`), `OrderLineResource` pages by cursor (`cursorPaging()`) ({doc}`lists`). |
| Flag groups and country fields | `CustomerProfileResource`: `country`, a `Country`, and `contact`, a `BooleanGroup` over three bool columns; `Support/TicketResource`: `flags`, a `BooleanGroup` in a `jsonb` column; `Support/TeamResource`: `countries`, a multiple `Country`. Their migrations are `migrations/20261124000002_add_customer_profiles_contact_flags.php` and `migrations/support/20261124000002_add_ticket_flags_and_team_countries.php` ({doc}`fields/boolean-group`, {doc}`fields/country`). |
| Repeaters and tags | `OrderResource`: `lines`, a relationship repeater over the order's lines, dragged into order through `order_lines.position`; `ProductResource`: `specs`, a JSON repeater of label and value rows, and `keywords`, a tag field; `Support/TicketResource`: `keywords`, a tag field in a `jsonb` column. Their migrations are `migrations/20261124000201_add_order_lines_position.php`, `migrations/20261124000202_add_products_specs_and_keywords.php` and `migrations/support/20261124000201_add_tickets_keywords.php` ({doc}`fields/repeater`, {doc}`fields/tag`). |
| Select fields and JSON columns | `ProductResource`: `status` as a badge and `channels`, a multiple select in a `JSON` column; `Support/TicketResource`: `platforms`, a searchable multiple select in a `jsonb` column, and `metadata`, a `Json` field on an `array|stdClass|null` property, which keeps `{}` an object. `ProductResource`'s `attributes` is a `KeyValue` on a `?stdClass` property. `ticket_replies.metadata`, a seeded `jsonb` column no demo resource exposes, backs the tests of a `Json` field inside a relationship repeater's rows. Their migrations are `migrations/20261124000001_add_products_channels.php`, `migrations/support/20261124000001_tickets_jsonb_columns.php` and `migrations/support/20261125000001_add_ticket_replies_metadata.php` ({doc}`fields/select`, [JSON columns](fields.md#json-columns)). |
| Placeholders, date bounds, code and date ranges | `ProductResource`: `sku` with a `placeholder()`, and `promotion`, a `DateRange` over the `DATE` columns `promotion_starts_on` and `promotion_ends_on`, seeded on every third product; `UserResource`: `email` with a placeholder; `Support/AgentResource`: `joinedOn`, a `Date` with `minDate('2010-01-01')` and `maxDate('today')`; `Support/TeamResource`: `routingRules`, a `Code` field of YAML; `Support/TicketResource`: `metadata`, a `Json` field, edited in the same code editor. Their migrations are `migrations/20261126000001_add_products_promotion.php` and `migrations/support/20261126000001_add_support_teams_routing_rules.php` ([Common modifiers](fields.md#common-modifiers), [Date bounds](fields.md#date-bounds), {doc}`fields/code`, {doc}`fields/date-range`). |
| Calendar and board | `Support/TicketResource`: `calendar()` on `dueAt`, coloured by `status`, and `board()` on `status`, ordered by `position`, a `Number` the board rewrites when a card is dropped, seeded in the order the tickets were made; `beforeCreate()` puts a new ticket left at position 0 after the last one of its status. Its migration is `migrations/support/20261126000101_add_tickets_position.php` ({doc}`lists`, {doc}`resources`). |
| URL and file fields | `Support/TeamResource`: `helpCenterUrl`, a `Url` to the team's page in the help centre, seeded for every team; `Support/TicketReplyResource`: `attachmentKey`, a `File` the seed leaves empty. Their migrations are `migrations/support/20261128000001_add_support_teams_help_center_url.php` and `migrations/support/20261128000002_add_ticket_replies_attachment_key.php` ({doc}`fields/url`, {doc}`fields/file`). |
| Both sign-ins, their throttling and impersonation | `src/Auth/`: the JWT API under `/auth/*` and the session form at `/login` ({doc}`authentication`). |
| Rich text rendered outside the admin | `GET /shop/products/{id}` (`src/Http/ProductPageController.php`) renders a product description with `Document::toHtml()`. |
| Runtime UI extensions | `public/vector-extensions/`: a stock-level cell, and a "Stock overview" page reading `GET /vector-demo/stock-overview` ({doc}`customizing-the-ui`). |
| The queue wiring | `.env.example`: the named connection `jobs` on Redis, with Vector's jobs on the queue `vector` ({doc}`jobs`). |
| The queue dashboard | Vector's own, at `/queues` in either admin: `VECTOR_QUEUES=default,vector` in `.env.example`, the queues the `worker` serves; `src/Auth/DemoQueueDashboardPolicy.php`, bound in `bootstrap.php`, which lets admins retry, forget, prune and clear; and `demo:queue-flaky` (`src/Console/DemoFlakyJobsCommand.php`), which queues `src/Jobs/SyncWarehouseStockJob.php` ({doc}`queues`). |
| The audit page | Vector's own, at `/audit` in either admin: `src/Auth/DemoAuditPolicy.php`, bound in `bootstrap.php`, which lets admins browse the audit across resources; the indexes it reads through are `migrations/20261129000001_vector_audit_browse.php` and `migrations/20261129000002_vector_audit_resource_index.php`, and their twins in `migrations/admin/` ({doc}`audit`). |
| One Content Security Policy for the whole application | `SECURITY_CSP` in `.env.example` ({doc}`deployment`). |
| Translated labels | `translations/` (`VECTOR_TRANSLATIONS_DIR`, {doc}`languages`). |

## See also

- {doc}`getting-started`: the same steps in your own application.
- {doc}`contributing`: the tests, the repository layout and building
  the manual.
- {doc}`coding-agents`: working on the demo with an AI coding agent.
