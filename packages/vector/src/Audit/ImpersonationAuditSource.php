<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Vector\Auth\ActorContext;

/**
 * The impersonation rows (`vector-impersonation`): who started or
 * stopped acting as whom. Shown to everyone the audit policy lets
 * browse the audit, which the browser asks before any source.
 */
final readonly class ImpersonationAuditSource implements AuditSourceInterface
{
    #[\Override]
    public function visible(ActorContext $actor): bool
    {
        return true;
    }
}
