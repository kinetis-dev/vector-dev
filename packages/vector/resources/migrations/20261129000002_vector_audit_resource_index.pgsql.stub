<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install` for a PostgreSQL connection. The
// index the audit browser (GET /vector/audit) reads a resource's entries
// through, newest first.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('CREATE INDEX vector_audit_resource_index ON vector_audit (resource, id)');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX vector_audit_resource_index');
    }
};
