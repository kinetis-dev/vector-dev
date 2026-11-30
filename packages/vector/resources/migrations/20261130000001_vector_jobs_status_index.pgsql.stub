<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install` for a PostgreSQL connection. The
// index `vector:jobs:reap` finds stalled running jobs through, and
// `vector:jobs:prune` finished ones older than its cutoff.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('CREATE INDEX vector_jobs_status_index ON vector_jobs (status, updated_at)');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX vector_jobs_status_index');
    }
};
