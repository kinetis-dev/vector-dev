# The demo's one PHP image. app serves HTTP with kinetis-serve
# (kinetis/http-server), worker runs `kinetis queue:work`, scheduler the
# periodic commands, and CI's PHP jobs run in it too, so every PHP
# process of the demo runs on the same extensions: php-extensions.sh,
# kinetis.ini and the entrypoint.
#
# The PHP base image and the PIE release are set here and nowhere else.
# The base is pinned to a patch release of an official image, never a
# floating minor tag, so a build cannot fall back to an older patch, and
# it is a non-thread-safe (NTS) build on both PHP versions: kinetis-serve
# forks its server processes and runs no threads, so thread safety would
# only cost. Composer requires PHP >=8.5 <8.7, so 8.5 and 8.6 are
# supported: at least 8.5.14 on 8.5 and 8.6.1 on 8.6 (the CI matrix
# builds both, and coverage runs on 8.5, where pcov builds). On 8.6 the
# NTS image is `-nts-alpine` (its `-cli-alpine` image is thread-safe);
# on 8.5 it is `-cli-alpine`, which has no `-nts` tag:
#
#     docker build --build-arg PHP_IMAGE=php:8.5.14-cli-alpine ...
ARG PHP_IMAGE=php:8.6.1-nts-alpine
ARG PIE_VERSION=1.5.9

# PIE's binary-only image (ghcr.io/php/pie:<version>-bin), pinned rather
# than the floating `bin` tag. php-extensions.sh runs with it bind-mounted
# and with the optional github_token secret mounted, so neither PIE nor
# the token ends up in a layer.
FROM ghcr.io/php/pie:${PIE_VERSION}-bin AS pie

FROM ${PHP_IMAGE} AS runtime

COPY docker/php-extensions.sh /usr/local/bin/php-extensions.sh
RUN --mount=type=bind,from=pie,source=/pie,target=/usr/local/bin/pie \
    --mount=type=secret,id=github_token,required=false \
    php-extensions.sh

# Composer is pinned to its 2.11 line; the image only supplies the binary.
COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer
COPY docker/kinetis.ini /usr/local/etc/php/conf.d/zz-kinetis.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# The unprivileged user every long-running process of the stack runs as:
# the entrypoint prepares the session and storage directories as root,
# then drops to it. A fixed id keeps the ownership of the volumes stable
# across rebuilds.
RUN addgroup -S -g 1000 kinetis \
 && adduser -S -D -H -u 1000 -G kinetis -h /nonexistent -s /sbin/nologin kinetis

WORKDIR /workspace/demo/backend
EXPOSE 8080
STOPSIGNAL SIGTERM
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php", "vendor/bin/kinetis-serve"]
