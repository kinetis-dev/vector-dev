<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// support_teams.help_center_url, a URL field: the team's page in the help
// centre. A plain VARCHAR on either database.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('ALTER TABLE support_teams ADD COLUMN help_center_url VARCHAR(255) NULL');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('ALTER TABLE support_teams DROP COLUMN help_center_url');
    }
};
