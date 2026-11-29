<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install` for a PostgreSQL connection. The
// indexes the audit browser (GET /vector/audit) and `vector:audit:prune`
// read through: by time, and by resource and event, newest first.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('CREATE INDEX vector_audit_created_index ON vector_audit (created_at)');
        $db->execute('CREATE INDEX vector_audit_event_index ON vector_audit (resource, event, id)');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX vector_audit_event_index');
        $db->execute('DROP INDEX vector_audit_created_index');
    }
};
