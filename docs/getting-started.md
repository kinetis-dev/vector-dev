# Getting started

Vector adds an admin to an existing Kinetis application that uses
`kinetis/orm`. This page goes from install to a working admin: the package, its
tables, the three things your application provides, a first resource
and the UI.

## Install

```console
composer require kinetis/vector
vendor/bin/kinetis vector:install
vendor/bin/kinetis migrate
vendor/bin/kinetis vector:install-ui    # the hosted UI, if you serve it
```

`vector:install` publishes Vector's migrations (settings, preferences,
saved views, the action log, the audit trail, jobs, notifications and
the queue dashboard's job metrics) for MySQL or PostgreSQL, as your
connection's `DB_CONNECTION` says (`mysql` or `pgsql`). There is one
migration per table, each under its own timestamp: `vector_settings`,
`vector_preferences`, `vector_views`, `vector_action_events`,
`vector_audit`, `vector_jobs`, `vector_notifications` and
`vector_queue_metrics`. It is idempotent. A later change to Vector's
tables ships as a new migration with a later timestamp:
`vector_write_origin` adds the `origin` column to the action log and the
audit trail; `vector_audit_browse` and `vector_audit_resource_index` add
the indexes the audit page reads through ({doc}`audit`);
`vector_jobs_status_index` indexes jobs by status and last update;
`vector_listing_indexes` indexes the jobs and notifications lists; and `vector_views_default_unique` keeps one
default view per user and resource, and one shared default per
resource. After an upgrade, follow
[Upgrading](deployment.md#upgrading).

`vector:install-ui` installs the hosted admin UI into `public/vector/ui`:
the `@kinetis/vector-ui` release this `kinetis/vector` pins, downloaded
from the npm registry and checked against its published integrity.
Restart the workers afterwards. After `composer update`, run it again;
`vector:install` says when the served UI is not the pinned release.
{doc}`deployment` covers its options, `--check` for CI, private
registries and installs without network access.

To keep Vector's tables on a database of their own, see
{doc}`databases`.

## Wire authentication

Authentication stays your application's. Vector needs three things
from it:

1. **Middleware in the `vector` group that registers the user.** It
   authenticates the request your way (a JWT, a session) and puts a
   `Kinetis\Http\CurrentUserInterface` on the request scope. Add the
   `vector-shell` group for the hosted UI, and the `mcp` group if agents
   will use the {doc}`mcp`.

   ```php
   #[AsMiddlewareGroup('vector', priority: 50)]
   #[AsMiddlewareGroup('vector-shell', priority: 50)]
   #[AsMiddlewareGroup('mcp', priority: 50)]
   final readonly class AdminAuthMiddleware implements MiddlewareInterface
   {
       // authenticate, then register CurrentUserInterface on the RequestScope
   }
   ```

2. **An access policy.** `VectorAccessInterface` decides who may enter
   the admin at all. Bind it in `bootstrap.php`:

   ```php
   use Kinetis\Vector\Auth\VectorAccessInterface;

   $app->instance(VectorAccessInterface::class, new AdminsOnly());
   ```

   ```php
   final readonly class AdminsOnly implements VectorAccessInterface
   {
       public function canAccessVector(CurrentUserInterface $user): bool
       {
           return $user instanceof Staff && $user->isAdmin;
       }
   }
   ```

3. **An actor resolver, for background jobs.** Jobs run as the admin
   who started them. `ActorResolverInterface::resolve(string $actorId)`
   rebuilds that user in the worker. Without it, Vector queues nothing
   ({doc}`jobs`).

Impersonation is optional and needs one more binding; see {doc}`audit`.
{doc}`authentication` covers both UI modes in detail.

## Declare a resource

A resource is a class extending `VectorResource` with a `#[Resource]`
attribute naming the entity. Anywhere under your application namespace
is fine; it is discovered.

```php
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\VectorResource;

#[Resource(entity: Product::class, group: 'Catalog', icon: 'mdi-package-variant', title: 'name')]
final class ProductResource extends VectorResource
{
}
```

An empty class derives every field from the entity's ORM mapping. Once
you want control, declare `fields()`; see {doc}`resources` and
{doc}`fields`.

Vector compiles every resource into one descriptor at `kinetis build`,
and on each boot in development. A mistake (a field that maps no
property, a sort on a field without a column) fails the build with the
class and field named.

## Open the admin

Pick one of the two deployment modes; {doc}`deployment` compares them.

**Hosted.** Your application serves the UI at `/vector/ui` behind its
own session login. With the UI installed by `vector:install-ui`, set
where your login page is and open `/vector/ui`:

```text
VECTOR_LOGIN_URL=/login
VECTOR_LOGOUT_URL=/logout
```

**Standalone.** The UI is a Nuxt application of its own that extends
the `@kinetis/vector-ui` layer and calls your API with a bearer token:

```console
pnpm add @kinetis/vector-ui nuxt vuetify vuetify-nuxt-module
```

```ts
// nuxt.config.ts
export default defineNuxtConfig({
    extends: ['@kinetis/vector-ui'],
    runtimeConfig: { public: { vector: { apiBase: 'https://api.example.com' } } },
})
```

Your API must then allow the UI's origin through `CorsMiddleware`, and
offer the `POST /auth/login` endpoint the sign-in page calls. Keep
`@kinetis/vector-ui` at the release your `kinetis/vector` pins: the
admin shows a banner when they differ.

## Try the demo

Vector's complete demo is a project of its own, `kinetis/vector-demo`:
a shop on MySQL and a support desk on PostgreSQL, both admin modes,
background jobs, a seeded catalog and the AI features on a scripted
provider. Docker is the only requirement:

```console
docker run --rm -v "$PWD":/app -w /app composer:2.11 \
    create-project --no-install kinetis/vector-demo vector
cd vector
cp backend/.env.example backend/.env    # then set JWT_SECRET
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user www-data app vendor/bin/kinetis demo:seed
docker compose exec app vendor/bin/kinetis vector:install-ui
docker compose restart app frankenphp
```

Open `http://localhost:8080/vector/ui` and sign in as
`admin@vector.local` with the password `password`. {doc}`demo` covers the services, the hosted
admin and the seed data.

## See also

- {doc}`core-concepts`: how the pieces fit together.
- {doc}`resources`: everything a resource declares.
- {doc}`using-the-admin`: the admin from a user's side.
- {doc}`demo`: the demo application in full.
