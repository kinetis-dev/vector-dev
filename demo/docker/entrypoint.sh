#!/bin/sh
set -e

# app, worker and scheduler start together on one vendor volume; the
# lock makes each later install wait for the first instead of writing
# the same tree.
mkdir -p vendor
flock vendor/.install.lock composer install --no-interaction --no-progress

# Started as anyone but root (`docker compose run --user ...`), there is
# nothing to prepare and nobody to drop to.
if [ "$(id -u)" != 0 ]; then
    exec "$@"
fi

# Every long-running process of the stack (kinetis-serve, the queue
# worker, the scheduler) runs as the unprivileged kinetis user. The
# directories it writes are volumes, so they are prepared here, as root,
# before anything running as root (the CLI, the test suite) can create
# them first. Anything in them that kinetis does not own is handed to
# it: a file a root command wrote, or one an earlier image's user did.
#
# The file session store keeps its directory at 0700.
mkdir -p /tmp/kinetis-sessions
find /tmp/kinetis-sessions ! -user kinetis -exec chown kinetis:kinetis {} +
chmod 700 /tmp/kinetis-sessions

# Uploaded files (FILESYSTEM_ROOT): a private volume the server writes
# and the worker reads, never served as a static file.
mkdir -p /var/lib/vector-storage
find /var/lib/vector-storage ! -user kinetis -exec chown kinetis:kinetis {} +
chmod 750 /var/lib/vector-storage

exec su-exec kinetis "$@"
