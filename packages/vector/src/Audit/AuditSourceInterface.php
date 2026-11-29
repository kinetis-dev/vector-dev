<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Vector\Auth\ActorContext;

/**
 * The gate of audit rows that belong to no resource: what a feature of
 * Vector or of a package records under a name of its own (the queue
 * dashboard's `vector-queues`, say). Registered by name in AuditSources
 * and resolved from the request scope, so it may depend on request
 * services. A row under a name no source is registered for, and no
 * resource has, is never shown.
 */
interface AuditSourceInterface
{
    /** Whether $actor, who may already browse the audit, may also see this feature's rows. */
    public function visible(ActorContext $actor): bool;
}
