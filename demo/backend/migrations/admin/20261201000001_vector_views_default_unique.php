<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install` for a PostgreSQL connection.
// A user has at most one default view per resource, and a resource at
// most one shared default: two partial unique indexes hold that. A
// duplicate default left by two earlier concurrent saves keeps only its
// newest view.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('UPDATE vector_views v SET is_default = 0 WHERE v.is_default = 1 AND EXISTS (SELECT 1 FROM vector_views newer WHERE newer.resource = v.resource AND newer.owner_id = v.owner_id AND newer.is_default = 1 AND newer.id > v.id)');
        $db->execute('UPDATE vector_views v SET resource_default = 0 WHERE v.resource_default = 1 AND EXISTS (SELECT 1 FROM vector_views newer WHERE newer.resource = v.resource AND newer.resource_default = 1 AND newer.id > v.id)');
        $db->execute('CREATE UNIQUE INDEX vector_views_owner_default_unique ON vector_views (resource, owner_id) WHERE is_default = 1');
        $db->execute('CREATE UNIQUE INDEX vector_views_resource_default_unique ON vector_views (resource) WHERE resource_default = 1');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX vector_views_resource_default_unique');
        $db->execute('DROP INDEX vector_views_owner_default_unique');
    }
};
