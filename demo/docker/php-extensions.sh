#!/bin/sh
# The PHP extensions of the demo's one PHP image, which app (kinetis-serve),
# worker, scheduler and the CI jobs all run. The Dockerfile runs this once,
# with PIE's binary bind-mounted and the optional github_token secret
# mounted, so neither ends up in a layer.
set -eu

# unzip is needed by Composer to extract downloaded packages, and here
# to unpack the kinetis_eventloop release asset. libzip backs ext-zip,
# which openspout/openspout writes XLSX exports through; icu-libs backs
# ext-intl, whose Unicode collation the test suite holds Vector's
# language list to. icu-libs alone carries English data only, so every
# other locale's plural rules, number and date formats fell back to
# English; icu-data-full adds the data of every locale kinetis/i18n
# formats messages in. su-exec drops from root to the kinetis user after
# the entrypoint's setup; curl is the compose healthcheck's client.
apk add --no-cache unzip su-exec curl libpq libzip icu-libs icu-data-full

# pdo_mysql and pdo_pgsql serve the migrations, which always use PDO;
# mysqli, and pgsql with sockets, are the non-blocking native drivers
# DB_DRIVER=auto selects under kinetis-serve. pcntl, posix (built into
# the base) and sockets are what kinetis/process-supervisor forks,
# signals and hands connections with; pcntl also lets the queue worker
# stop gracefully on SIGTERM.
apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev linux-headers libzip-dev icu-dev
docker-php-ext-install pdo_mysql mysqli pdo_pgsql pgsql sockets pcntl zip intl

# The PHP 8.6 bases no longer build mbstring in, as the 8.5 ones do, and
# Vector, PHPUnit and Psalm need it; it is compiled here from the
# image's own source when the base lacks it, with oniguruma for mb_ereg,
# as on 8.5.
if ! php -m | grep -qx mbstring; then
    apk add --no-cache oniguruma
    apk add --no-cache --virtual .mbstring-deps oniguruma-dev
    docker-php-ext-install mbstring
    apk del .mbstring-deps
fi

# kinetis_eventloop, the event loop kinetis/eventloop-revolt-bridge runs
# Revolt and amphp on, is installed from its release's prebuilt binary,
# never built here. The asset is chosen by PHP minor, architecture and
# thread safety, as PIE names them, and checked against the checksum
# below before anything is unpacked. The checksums are the musl lines of
# the release's SHA256SUMS, pinned here so that a replaced asset fails
# the build instead of being installed (PIE downloads the same assets
# but checks nothing beyond HTTPS). Raise the version and the table
# together.
eventloop_version=1.0.0
php_minor=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
case "$(uname -m)" in
    x86_64) eventloop_arch=x86_64 ;;
    aarch64 | arm64) eventloop_arch=arm64 ;;
    *) echo "php-extensions.sh: no kinetis_eventloop binary for $(uname -m)" >&2; exit 1 ;;
esac
eventloop_zts=$(php -r 'echo PHP_ZTS ? "-zts" : "";')
eventloop_asset="php_kinetis_eventloop-v${eventloop_version}_php${php_minor}-${eventloop_arch}-linux-musl${eventloop_zts}.zip"
eventloop_sha256=$(awk -v asset="$eventloop_asset" '$2 == asset { print $1 }' <<'SUMS'
14f0dcd53343c125db8d3a8e954df6305aeba264e0f35178d577a676fba278b7  php_kinetis_eventloop-v1.0.0_php8.4-arm64-linux-musl-zts.zip
f19ce1a5ebd517fafc4aaf4eec0a9a480f52f8095ea0f3b3dbb231b245e8db51  php_kinetis_eventloop-v1.0.0_php8.4-arm64-linux-musl.zip
b0892e6747262498a4ec3f26be4709acf92d860d519f615493659c4c2b6cec90  php_kinetis_eventloop-v1.0.0_php8.4-x86_64-linux-musl-zts.zip
db467c558bdb0fe9f44ebfbae77c4e8db081bb1603309c26b17e336f1726bb97  php_kinetis_eventloop-v1.0.0_php8.4-x86_64-linux-musl.zip
e22f29dfcffce6c240277a744cbdffa021bc0f1788bb881d20053fdb1e94239c  php_kinetis_eventloop-v1.0.0_php8.5-arm64-linux-musl-zts.zip
1a862a01888ca280ba6ac6db1cb1ea2ac57e0b62762e98c6ab0a01e78af97524  php_kinetis_eventloop-v1.0.0_php8.5-arm64-linux-musl.zip
1dd48f090d4a56b1d40ca4574f70682d70b0ee643c9157edd1922fee99f0fccf  php_kinetis_eventloop-v1.0.0_php8.5-x86_64-linux-musl-zts.zip
a3134de28d838ea431fea631a726d98204cd5fac735d0c1877f0d05623cd32b2  php_kinetis_eventloop-v1.0.0_php8.5-x86_64-linux-musl.zip
8d5c3902454b8d746370b3ca84a791eaa5baf28bd3fb0f2c506e4e2f1f561767  php_kinetis_eventloop-v1.0.0_php8.6-arm64-linux-musl-zts.zip
1e2f7e2de77c05469b4ad0e0dea9a866ccfd1646fa6dc226261c6dc46d6cf8b0  php_kinetis_eventloop-v1.0.0_php8.6-arm64-linux-musl.zip
5fff3ceaa650cf4735357d087b5b70a0e2c2fb16db13c31834efc408b622bb65  php_kinetis_eventloop-v1.0.0_php8.6-x86_64-linux-musl-zts.zip
6e2860eaabbf19517018b076d4f7259b8369a957bd328cbf9e73fa2b0a65859b  php_kinetis_eventloop-v1.0.0_php8.6-x86_64-linux-musl.zip
SUMS
)
if [ -z "$eventloop_sha256" ]; then
    echo "php-extensions.sh: no checksum pinned for $eventloop_asset" >&2
    exit 1
fi
eventloop_dir=$(mktemp -d)
curl -fsSL --retry 3 -o "$eventloop_dir/$eventloop_asset" \
    "https://github.com/kinetis-dev/ext-eventloop/releases/download/v${eventloop_version}/${eventloop_asset}"
echo "$eventloop_sha256  $eventloop_dir/$eventloop_asset" | sha256sum -c -
unzip -q "$eventloop_dir/$eventloop_asset" kinetis_eventloop.so -d "$eventloop_dir"
install -m 0755 "$eventloop_dir/kinetis_eventloop.so" "$(php -r 'echo ini_get("extension_dir");')/kinetis_eventloop.so"
docker-php-ext-enable kinetis_eventloop
rm -rf "$eventloop_dir"

# The extensions outside PHP's source tree that have no prebuilt binary
# are built with PIE (php/pie, the PHP Foundation's successor to PECL),
# each pinned to the Packagist php-ext package and version below.
#
# PIE downloads each release through the GitHub API, which allows an
# anonymous client 60 requests an hour per IP, little on a shared CI
# runner. The Dockerfile mounts an optional BuildKit secret, github_token,
# that CI fills from the workflow's GITHUB_TOKEN; it is exported for PIE
# only when present and non-empty, so a local `docker compose up --build`
# runs anonymously. A secret mount never reaches a layer.
token_file=/run/secrets/github_token
if [ -s "$token_file" ]; then
    GITHUB_TOKEN=$(cat "$token_file")
    export GITHUB_TOKEN
fi

# eio is the non-blocking file I/O amphp/file runs on (its
# EioFilesystemDriver, which kinetis/storage and the static files of
# APP_STATIC_ROOT read and write through); kinetis-serve refuses to start
# with APP_STATIC_ROOT set and no eio. It has no prebuilt binary, so PIE
# builds it from source, with the build dependencies above. eio is built
# against ext-sockets and needs it loaded first, but PIE would enable it
# as docker-php-ext-eio.ini, which loads before docker-php-ext-sockets.ini
# (conf.d loads in name order), so it is enabled by a file that sorts
# after it.
pie install --no-interaction --no-cache --skip-enable-extension osmanov/pecl-eio:4.0.2
echo 'extension=eio' > "$PHP_INI_DIR/conf.d/docker-php-ext-zz-eio.ini"

# pcov 1.0.12, its newest release, does not compile on PHP 8.6, so the
# 8.6 images go without it: coverage, and so mutation testing, runs on
# the 8.5 images only. Install it there too once a release supports 8.6.
# pcov replaces zend_execute_ex(), which the JIT cannot run beside: PHP
# would turn the JIT that kinetis.ini enables off again in every process,
# with a startup warning on standard error each time. The image that
# carries pcov therefore runs with the JIT off, from a file that sorts
# after zz-kinetis.ini.
if php -r 'exit(PHP_VERSION_ID < 80600 ? 0 : 1);'; then
    pie install --no-interaction --no-cache pecl/pcov:1.0.12
    printf '%s\n' '; pcov and the JIT exclude each other (php-extensions.sh)' 'opcache.jit=disable' \
        > "$PHP_INI_DIR/conf.d/zzz-pcov-no-jit.ini"
fi

apk del .build-deps
rm -rf /root/.pie /root/.cache /root/.composer /root/.config/composer

# Fail the build, not the first request, when an extension did not load.
for extension in kinetis_eventloop eio pcntl posix sockets mysqli pgsql pdo_mysql pdo_pgsql intl zip mbstring; do
    php -m | grep -qx "$extension" || { echo "php-extensions.sh: $extension is not loaded" >&2; exit 1; }
done
