<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector:install`. A user has at most one default
// view per resource, and a resource at most one shared default: two
// unique keys hold that, over generated columns that are null where the
// flag is off (MySQL has no partial index). A duplicate default left by
// two earlier concurrent saves keeps only its newest view.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('UPDATE vector_views v JOIN vector_views newer ON newer.resource = v.resource AND newer.owner_id = v.owner_id AND newer.is_default = 1 AND newer.id > v.id SET v.is_default = 0 WHERE v.is_default = 1');
        $db->execute('UPDATE vector_views v JOIN vector_views newer ON newer.resource = v.resource AND newer.resource_default = 1 AND newer.id > v.id SET v.resource_default = 0 WHERE v.resource_default = 1');
        $db->execute(<<<'SQL'
            ALTER TABLE vector_views
                ADD COLUMN default_owner VARCHAR(191) GENERATED ALWAYS AS (IF(is_default = 1, owner_id, NULL)) STORED,
                ADD COLUMN default_resource VARCHAR(120) GENERATED ALWAYS AS (IF(resource_default = 1, resource, NULL)) STORED,
                ADD UNIQUE KEY vector_views_owner_default_unique (resource, default_owner),
                ADD UNIQUE KEY vector_views_resource_default_unique (default_resource)
            SQL);
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute(<<<'SQL'
            ALTER TABLE vector_views
                DROP INDEX vector_views_resource_default_unique,
                DROP INDEX vector_views_owner_default_unique,
                DROP COLUMN default_resource,
                DROP COLUMN default_owner
            SQL);
    }
};
