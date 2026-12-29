<?php

declare(strict_types=1);

namespace Kinetis\Vector\Readiness;

use Kinetis\Container\AppScope;
use Kinetis\Http\Readiness\ReadinessCheck;
use Kinetis\Vector\Database\VectorDatabase;

/**
 * `vector.database` on `GET /__kinetis/ready`: runs `SELECT 1` on the
 * link Vector's own tables live on, outside any transaction, when
 * `VECTOR_DB_CONNECTION` names a connection of their own. kinetis/
 * database-bridge checks the default connection and every connection an
 * entity names; a connection only Vector uses is lazy there and has no
 * check of its own, so the first probe opens it.
 *
 * The query borrows a pooled connection and suspends the probe's Fiber
 * while it waits; the framework's probe deadline bounds the wait.
 */
final readonly class DatabaseReadinessCheck implements ReadinessCheck
{
    public const string NAME = 'vector.database';

    public function __construct(private AppScope $app) {}

    #[\Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[\Override]
    public function check(): void
    {
        $database = $this->app->get(VectorDatabase::class);

        if (!$database instanceof VectorDatabase) {
            throw new \LogicException(VectorDatabase::class . ' is bound to ' . get_debug_type($database) . '.');
        }

        $database->link()->query('SELECT 1');
    }
}
