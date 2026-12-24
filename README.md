<p align="center">
  <img src="logo.svg" alt="Kinetis" width="420">
</p>

<p align="center">
  <strong>kinetis/vector</strong>
  <br>
  <strong>A schema-driven admin platform for Kinetis applications</strong>
</p>

---

Part of [Kinetis](https://kinetis.dev/), a non-blocking PHP framework for
API-first applications.

Declare resources over your `kinetis/orm` entities, and Vector serves an
admin API, a complete admin UI and MCP tools from the same definition,
enforcing your policies on every request.

This repository is the Vector monorepo: the packages Vector is
delivered as, the demo application they are developed against, and the
user manual.

| Path | What it is |
|---|---|
| [`packages/vector`](packages/vector) | `kinetis/vector`, the PHP package: the compiled resource registry, the REST admin API, background jobs, the queue dashboard ([Queue dashboard](docs/queues.md)) and MCP tools. |
| [`packages/vector-ui`](packages/vector-ui) | `@kinetis/vector-ui`, the admin UI as a Nuxt 4 layer on Vuetify 4, the AI UI included. |
| [`packages/vector-ai`](packages/vector-ai) | `kinetis/vector-ai`, AI for Vector on `kinetis/neuron`: plain-language filters on its lists, an in-admin assistant that reads and proposes changes a person approves, and writing help, over its configuration, sealed provider keys, settings, model boundary and usage ledger ([AI](docs/ai.md)). |
| [`demo/`](demo) | A Kinetis application administered by Vector (a shop on MySQL and a support desk on PostgreSQL) with the Docker stack that runs it and the end-to-end suite, published as the Composer project `kinetis/vector-demo`. |
| [`docs/`](docs) | The user manual. |

## Try it

Docker is the only requirement. To run the demo as a project of your
own, create it from Packagist with
`composer create-project --no-install kinetis/vector-demo vector` and
follow its [README](demo/README.md). To run it from this repository, on
the packages under `packages/`, go to `demo/` and name the monorepo's
overlay ([Working on Vector](docs/contributing.md)):

```sh
export COMPOSE_FILE=docker-compose.yml:docker-compose.monorepo.yml
cp backend/.env.example backend/.env
```

Set `JWT_SECRET` in `backend/.env` to at least 32 bytes, for example the
output of `openssl rand -hex 32`. Then:

```sh
docker compose up --build -d
docker compose exec app vendor/bin/kinetis migrate
docker compose exec --user kinetis app vendor/bin/kinetis demo:seed
```

Open [http://localhost:3000](http://localhost:3000) and sign in as
`admin@vector.local` with the password `password`.

The queue dashboard is at `/vector/ui/queues` in the hosted admin. Run
`docker compose exec app vendor/bin/kinetis demo:queue-flaky` to give it
failed jobs and metrics to show.

The API answers on `:8080`, served by `kinetis-serve`, the Kinetis HTTP
server, on the `kinetis_eventloop` extension through
`kinetis/eventloop-revolt-bridge`, with `ext-eio` for file I/O. It
serves the static files under `public/` itself. Each of its four server
processes keeps the code it booted with, so run
`docker compose restart app` after editing PHP. `bin/benchmark` measures
the list endpoints. The database pools are sized against MySQL's and
PostgreSQL's connection limits;
[The demo application](docs/demo.md) has the arithmetic.

## Documentation

The user manual is in [`docs/`](docs). Start with
[Getting started](docs/getting-started.md). To work on Vector itself,
read [The demo application](docs/demo.md),
[Working on Vector](docs/contributing.md) and
[AI coding agents](docs/coding-agents.md).

Build the manual with Docker:

```sh
docker run --rm -v "$PWD/docs":/docs -w /docs python:3.12-slim \
    sh -c 'pip install -q -r requirements.txt && sphinx-build -W -b html . _build/html'
```

`-W` fails the build on any Sphinx warning. Open
`docs/_build/html/index.html`.

## License

MIT. See [LICENSE](LICENSE).
