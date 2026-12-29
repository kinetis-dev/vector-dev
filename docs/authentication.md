# Authentication

Vector has no users, passwords or sessions of its own. Your application
authenticates; Vector asks whether the result may enter the admin.

## The `vector` middleware group

Every Vector route is in the `vector` middleware group. Your
authentication middleware joins it and registers a
`Kinetis\Http\CurrentUserInterface` on the request scope; Vector's own
`VectorAccessMiddleware`, the group's innermost member, then asks your
`VectorAccessInterface`:

| Request | Answer |
|---|---|
| No identity registered | `401` |
| Identity the access policy refuses | `403`, `This account has no access to the admin.` |
| Admitted | The route runs, under the resource policies |

Just outside it, at priority 1 in `vector` and `vector-shell`,
`VectorLocaleMiddleware` chooses the request's language with
`kinetis/i18n` ({doc}`languages`), reading the user your middleware
registered. Join both groups above 1 (the examples use 50), so your
middleware runs first; the `403` above is in the user's language.

```php
#[AsMiddlewareGroup('vector', priority: 50)]
#[AsMiddlewareGroup('vector-shell', priority: 50)] // hosted mode's shell page
#[AsMiddlewareGroup('mcp', priority: 50)]          // the MCP tools over HTTP
final readonly class AdminAuthMiddleware implements MiddlewareInterface { /* … */ }
```

Register nothing when no credential is present: the API then answers
`401`, and the hosted shell redirects to your login page.

## The `mcp` middleware group

The MCP tools over HTTP, `POST /mcp`, are served by `kinetis/mcp` in its
own `mcp` middleware group, which the `vector` group's members do not
join on their own. Its last member, `McpIdentityGuardMiddleware` at
priority 0, answers `401` unless a middleware earlier in the group
registered a `CurrentUserInterface`. With your authentication middleware
in `vector` only, every caller of `POST /mcp` (admins included) gets
`401`. Add it to the `mcp` group as well, as the example under
[The `vector` middleware group](#the-vector-middleware-group) and the
demo's `VectorAuthMiddleware` do.

Its priority in `mcp` must be above the guard's 0, so it runs before
the guard; at 0 or below it is not ordered before the guard, and
requests still get `401`. 50 sits between the guard and `kinetis/mcp`'s
`McpOriginMiddleware`, at 100, which checks the `Origin` header first.
Do not set `MCP_HTTP_PUBLIC` as a workaround: that opens the endpoint to
callers without an identity. See {doc}`mcp`.

## The `vector-shell` middleware group

Hosted mode's shell page, `GET /vector/ui` and every deep link under it,
is in the `vector-shell` group. Your session and authentication
middleware join it as they join `vector`, as above. Vector's own
`VectorShellAccessMiddleware` is the group's innermost member: a request
that reaches it with no identity registered is redirected to
`VECTOR_LOGIN_URL` (`302`, `Cache-Control: no-store`); any other reaches
the page. The group always exists, so the route table is valid before
your middleware joins it.

## Standalone: bearer tokens

The standalone UI signs in with `POST {apiBase}/auth/login`, sending
`{"email", "password"}`, and expects:

```json
{ "accessToken": "…", "tokenType": "Bearer", "expiresIn": 900,
  "refreshToken": "…", "refreshExpiresIn": 43200,
  "user": { "id": 1, "name": "Vector Admin", "email": "admin@example.com" } }
```

It then sends `Authorization: Bearer <token>` on every request and keeps
the tokens for the browser tab only: in memory, mirrored to
`sessionStorage` for reloads, never in `localStorage`. Any script on the
admin's origin can read `sessionStorage`, so serve the UI under a strict
CSP ([security checklist](deployment.md#security-checklist)).

`refreshToken` is optional. When your login answers one, the UI renews
the session itself, one renewal at a time: with under two minutes left
on the access token, and once when the API answers `401` (the
request is then repeated), it calls `POST {apiBase}/auth/refresh` with
`{"refreshToken"}` and expects the same answer as the login; **Sign
out** calls `POST {apiBase}/auth/logout` with `{"refreshToken"}` to revoke
it. When the renewal is refused, or there is no refresh token, the UI
signs out when the access token expires, and a `401` goes to `/login`.
A renewal that fails without a refusal (no answer, a server error, or a
`429` asking to try later) keeps the session, and the next request that
needs it tries again.
An impersonation token is never renewed. When the API refuses it, the
UI renews the signed-in user's own session with their refresh token and
returns them to the dashboard; the refused request is not repeated as
them. When that renewal is not possible, the login page says the
impersonation ran out. `kinetis/auth-jwt` issues and verifies access
tokens, and its `RefreshTokenStore` keeps single-use refresh tokens in a
cache.

The demo also detects a replayed refresh token. Each sign-in starts a
token family, and every refresh token rotated from it belongs to that
family. When a token that was already redeemed is presented again, the
whole family is revoked: neither the owner nor whoever replayed it can
renew any more, and both have to sign in again. The replay gets the same
`401` as any invalid token. **Sign out** revokes the family too.
Revocation stops renewals only: an access token already issued stays
valid until it expires, fifteen minutes at most. There is no grace
period, so two tabs sharing one refresh token, as a duplicated tab does,
both end up signed out.

## Protecting the sign-in

Throttling failed sign-ins is your application's job: Vector never sees
a password. The demo shows the shape with the framework's
`AttemptThrottle` on a Redis cache: five failures in fifteen minutes lock
one e-mail from one client address, twenty lock the address, a success
clears both, and a locked attempt answers `429` with `Retry-After` (the
HTML form shows a message).

```{warning}
Never lock an account by its e-mail alone: anyone who knows the address
could then keep its owner out by typing wrong passwords. Count failures
per e-mail *and* client address, so an attacker locks only themselves,
plus per address, so one address cannot work through many accounts.
```

The demo's access tokens last fifteen minutes and its refresh tokens
twelve hours, reloading the user at each renewal so a changed role
applies. Without a cache it refuses to sign anyone in (`503`) rather than
run unthrottled.

The UI lives on another origin, so register `CorsMiddleware` for its
exact origin (scheme, host and port; the demo reads it from
`VECTOR_UI_ORIGIN`), allowing the `Authorization`, `Content-Type`, `X-CSRF-Token`,
`If-Match` and `Idempotency-Key` headers and exposing `Content-Disposition`
and `ETag`.

## Hosted: the session cookie

The hosted UI rides your application's session. The layer knows it is
hosted from the `window.__VECTOR__` configuration the shell page
injects, and is then in *cookie mode*: a same-origin API with
`credentials: same-origin`, the session cookie on every request, and the
`X-CSRF-Token` it was given on every unsafe method; your middleware
verifies it. A `401` sends the browser to `VECTOR_LOGIN_URL`, as an
anonymous visitor to `/vector/ui` is redirected there; **Sign out**
posts to `VECTOR_LOGOUT_URL` with the CSRF token. Impersonation reloads
the page in this mode.

Your session middleware (a thin subclass of `SessionMiddleware`) and an
authentication middleware that reads the session, verifies the CSRF
token on unsafe methods and registers the user join both the `vector`
and `vector-shell` groups. In production keep `SESSION_SECURE=true`
(see the [security checklist](deployment.md#security-checklist) for
the `__Host-` cookie prefix), and refuse cross-origin requests before
they reach the session ({ref}`cross-origin-protection`). A monolith on a
view adapter keeps its own login page; Vector adds none.

A user object may implement `VectorShellUserInterface` to give the shell
a display name, and `ImpersonatedUserInterface` to say who is
impersonating it, which Vector writes to every log and audit row
({doc}`audit`).

## How long a session lasts

A session does not end on its own: the UI renews the token before it
runs out and polls badges and the inbox, so an open tab stays signed in.
The layer's `app.config`
`vector.idleMinutes` (30 by default; 0 turns it off) ends it, in both
modes, when nobody has used the admin (no pointer, key, touch or
scroll) for that long. Bearer mode revokes the refresh token and opens
the login page with a notice and the way back to the page that was
open; cookie mode posts the application's logout form. A tab that comes
back into view after sleeping is checked at that moment too.

How long a session may last in all is your application's rule. The
demo's refresh endpoint keeps the end the sign-in set, twelve hours
later, however often the tab renewed, so a tab still signs in again by
then.

## One API, both modes

One middleware can accept both: a bearer token when one is sent, the
session otherwise, requiring the CSRF token only for a session. The demo
application does exactly that.

(cross-origin-protection)=
## Cross-origin protection

The framework's `CrossOriginProtectionMiddleware` refuses a
state-changing request that a browser sends on behalf of another origin,
from the `Sec-Fetch-Site` and `Origin` headers browsers attach
([Cross-origin protection](inv:kinetis:std:doc#middleware)). `GET`,
`HEAD` and `OPTIONS` pass. A `POST`, `PUT`, `PATCH` or `DELETE` passes
when `Sec-Fetch-Site` is `same-origin` or `none`, when it sends no
`Sec-Fetch-Site` and either no `Origin` or one with the request's own
host and port, or when its `Origin` is trusted; anything else answers
`403` with `{"error": "Cross-origin request rejected."}` before a route
runs.

Register it globally in `bootstrap.php`, trusting the standalone UI's
origin, the same one `CorsMiddleware` allows:

```php
use Kinetis\Http\Middleware\CrossOriginProtectionMiddleware;

$app->bind(CrossOriginProtectionMiddleware::class, static fn (): CrossOriginProtectionMiddleware => new CrossOriginProtectionMiddleware(
    trustedOrigins: [$config->required('VECTOR_UI_ORIGIN')],
));
$app->middleware(CrossOriginProtectionMiddleware::class);
```

What each mode sends:

- **Hosted.** The admin at `/vector/ui` calls its own origin, so every
  request it sends is `same-origin`. A page elsewhere that makes the
  browser post with the session cookie is refused, whatever CSRF token
  it carries, so the check sits in front of your CSRF verification
  rather than in place of it: a request from a browser that sends
  neither header meets the token check. kinetis/session sets the cookie `SameSite=Lax` by
  default (`SESSION_SAMESITE`), which keeps it off a cross-site `POST`
  but not off one from another port or subdomain of the same site; this
  check covers those.
- **Standalone.** The UI's origin is trusted, so its requests pass with
  `Sec-Fetch-Site: same-site` (another port of the same host, as in
  development) or `cross-site` (another domain). An API client that is
  not a browser sends neither header and passes; its bearer token is
  what admits it.

The demo registers it this way, next to its `CorsMiddleware`, with
`VECTOR_UI_ORIGIN` as its one trusted origin.

## Background jobs

A queued job runs in a worker, with no request. Bind
`ActorResolverInterface` so Vector can rebuild the admin who started it
from their id:

```php
$app->bind(ActorResolverInterface::class, AdminResolver::class);
```

```php
final readonly class AdminResolver implements ActorResolverInterface
{
    public function resolve(string $actorId): ?CurrentUserInterface { /* load the user */ }
}
```

Without it, Vector queues nothing: queued actions and imports answer
`403` naming what is missing, an export above the resource's export
limit is refused, and XLSX is not offered
([Requirements](jobs.md#requirements)).

(idempotency-keys)=
## Idempotency keys

A create, an action, a batch operation and an import each change data
once per request, so a request repeated after a dropped connection
would change it twice. With `VECTOR_IDEMPOTENCY=true`, those four
routes (`POST /vector/r/{resource}`,
`POST /vector/r/{resource}/actions/{action}`,
`POST /vector/r/{resource}/batch` and
`POST /vector/r/{resource}/import`) run through the framework's
[`IdempotencyMiddleware`](inv:kinetis:std:doc#middleware)
inside the `vector` group, after your authentication middleware:

- A request carrying `Idempotency-Key: "<key>"`, a quoted string of 1 to
  255 characters, claims the key for the signed-in user. A repeat with
  the same key and the same method, path, query string, `Content-Type`
  and body bytes receives the first answer, with `Idempotent-Replayed:
  true`, instead of running again.
- The same key with another request answers `422` (`type`
  `https://kinetis.dev/docs/middleware.html#idempotency-key-reused`);
  a repeat while the first request runs answers `409`.
- An answer below `500` is kept for `IDEMPOTENCY_TTL_SECONDS` (a day).
  A validation failure or any other refusal Vector throws frees the key,
  so the corrected request runs.
- A request without the header runs as any other request does.

Off, which is the default, the routes run no idempotency handling. The
keys live in the application's cache, which must claim a key in one
atomic step: `RedisSimpleCache` from kinetis/cache-redis, bound once
`REDIS_HOST` or `REDIS_URL` is set. With `VECTOR_IDEMPOTENCY=true` and
any other cache, the application refuses to boot and names the cache.
It refuses the same way when `IDEMPOTENCY_TTL_SECONDS`,
`IDEMPOTENCY_LOCK_SECONDS` or `IDEMPOTENCY_MAX_RESPONSE_BYTES` is below
`1`, naming the setting.

The admin UI sends a new key, a random UUID, for each create from the
record form and each submission of the action dialog, the bulk edit
dialog, a list's delete or restore and the import dialog, and sends the
same key again when the same submission is sent again with nothing
edited; an import is sent as a form whose boundary the key draws, so
its bytes repeat too. In standalone mode, allow the `Idempotency-Key`
header in `CorsMiddleware`.

The demo turns it on in `backend/.env.example` (`VECTOR_IDEMPOTENCY=true`)
over its Redis cache (`REDIS_HOST`, `REDIS_DATABASE`,
`REDIS_CACHE_NAMESPACE`), and allows the header for `VECTOR_UI_ORIGIN`.

## See also

- {doc}`authorization`: what an admitted user may do.
- {doc}`deployment`: choosing a mode.
- {doc}`audit`: impersonation.
