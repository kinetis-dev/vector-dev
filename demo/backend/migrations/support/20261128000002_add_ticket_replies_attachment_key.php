<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// ticket_replies.attachment_key, a file field: the storage key of a file
// attached to the reply. A plain VARCHAR on either database.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('ALTER TABLE ticket_replies ADD COLUMN attachment_key VARCHAR(255) NULL');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('ALTER TABLE ticket_replies DROP COLUMN attachment_key');
    }
};
