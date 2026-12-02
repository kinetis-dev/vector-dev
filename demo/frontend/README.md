# The decoupled admin

The Vector admin as an app of its own: it extends the
[`@kinetis/vector-ui`](https://www.npmjs.com/package/@kinetis/vector-ui)
layer and adds nothing but where the API is and the demo's runtime
extensions (`nuxt.config.ts`). It runs on its own origin,
`localhost:3000`, and calls the application on `localhost:8080` with a
bearer token; `VECTOR_UI_ORIGIN` in `backend/.env` allows that origin
through CORS.

`package.json` requires exactly the `@kinetis/vector-ui` release
`kinetis/vector` pins, the one the hosted admin installs, so both admins
are the same release.

## Running it

`docker compose up` starts it with the rest of the stack, as the `node`
service (`README.md`, "Running it"). The service installs the
dependencies into its own volume with npm, then starts the development
server. To watch it until the dev server listens on :3000, from the
project's root:

```sh
docker compose logs -f node
```

Open
[http://localhost:3000](http://localhost:3000) and sign in as
`admin@vector.local` with the password `password`.

Without Docker, Node 26 and npm run it the same way:

```sh
cd frontend
npm install
npm run dev
```

`NUXT_PUBLIC_VECTOR_API_BASE` points it at another API than
`http://localhost:8080`.

## Building it

`npm run generate` writes a static build to `.output/public`, which any
static host serves. The hosted admin needs no build: it is the bundle
`vector:install-ui` installs.

See the [Vector documentation](https://kinetis.dev/vector/docs/) for
customizing the layer.
