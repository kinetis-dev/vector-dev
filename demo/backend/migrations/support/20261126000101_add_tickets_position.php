<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// tickets.position, the order of a ticket among the others of its status
// on the tickets board, which a card dropped into a column rewrites.
// Existing tickets keep the order they were created in.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('ALTER TABLE tickets ADD COLUMN position INT NOT NULL DEFAULT 0');
        $db->execute('UPDATE tickets SET position = id');
        $db->execute('CREATE INDEX tickets_status_position_index ON tickets (status, position)');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP INDEX tickets_status_position_index');
        $db->execute('ALTER TABLE tickets DROP COLUMN position');
    }
};
