<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// Published by `kinetis vector-ai:install`. Every lookup of one approval
// goes by its primary key; the sweeps `vector-ai:approvals:prune` makes
// filter on the status and the expiry or the decision time, so those are
// the two indexes. The actor index served neither and goes, and so do
// conversation_id and arguments_hash, which nothing read.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute('CREATE INDEX vector_ai_approvals_expiry_index ON vector_ai_approvals (status, expires_at)');
        $db->execute('CREATE INDEX vector_ai_approvals_decided_index ON vector_ai_approvals (status, decided_at)');
        $db->execute('DROP INDEX vector_ai_approvals_actor_index ON vector_ai_approvals');
        $db->execute('ALTER TABLE vector_ai_approvals DROP COLUMN conversation_id, DROP COLUMN arguments_hash');
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute("ALTER TABLE vector_ai_approvals ADD COLUMN conversation_id VARCHAR(64) NOT NULL DEFAULT '', ADD COLUMN arguments_hash CHAR(64) NOT NULL DEFAULT ''");
        $db->execute('CREATE INDEX vector_ai_approvals_actor_index ON vector_ai_approvals (actor_id, status, expires_at)');
        $db->execute('DROP INDEX vector_ai_approvals_decided_index ON vector_ai_approvals');
        $db->execute('DROP INDEX vector_ai_approvals_expiry_index ON vector_ai_approvals');
    }
};
