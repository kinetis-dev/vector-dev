<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install`. The jobs list and the inbox read
// one admin's newest rows first, by id; these two indexes serve that
// order without a sort. Nothing reads vector_jobs by actor and creation
// time, so that index goes. The notifications index on owner, read time
// and id stays: the unread count and marking read go through it.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('CREATE INDEX vector_jobs_actor_id_index ON vector_jobs (actor_id, id)');
        $db->execute('DROP INDEX vector_jobs_actor_index ON vector_jobs');
        $db->execute('CREATE INDEX vector_notifications_owner_id_index ON vector_notifications (owner_id, id)');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX vector_notifications_owner_id_index ON vector_notifications');
        $db->execute('CREATE INDEX vector_jobs_actor_index ON vector_jobs (actor_id, created_at)');
        $db->execute('DROP INDEX vector_jobs_actor_id_index ON vector_jobs');
    }
};
