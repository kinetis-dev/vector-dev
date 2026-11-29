<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Vector\Auth\ActorContext;

/**
 * Who may browse the audit across resources (GET /vector/audit and the
 * `vector_audit` MCP tool). Asked only for a request Vector's own
 * `vector` middleware group, or the tool's access check, already
 * admitted. A false view() hides the whole page: `capabilities.audit` is
 * false, the endpoint answers 403 and the tool refuses. It decides
 * nothing about a single record's audit, which follows that record's own
 * `view` policy.
 *
 * Vector binds ClosedAuditPolicy on AppScope, so nobody may browse until
 * the application binds its own implementation in bootstrap.php, which
 * runs later and wins. One instance answers for every request a worker
 * handles, so an implementation holds no request state.
 */
interface AuditPolicyInterface
{
    public function view(ActorContext $actor): bool;
}
