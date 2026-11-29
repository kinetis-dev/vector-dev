<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Vector\Auth\ActorContext;

/** Vector's default: nobody browses the audit until the application binds a policy that says who may. */
final readonly class ClosedAuditPolicy implements AuditPolicyInterface
{
    #[\Override]
    public function view(ActorContext $actor): bool
    {
        return false;
    }
}
