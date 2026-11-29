<?php

declare(strict_types=1);

namespace App\Auth;

use Kinetis\Vector\Audit\AuditPolicyInterface;
use Kinetis\Vector\Auth\ActorContext;

/** The demo's audit page: an admin (DemoActor::$isAdmin) may browse it. */
final readonly class DemoAuditPolicy implements AuditPolicyInterface
{
    #[\Override]
    public function view(ActorContext $actor): bool
    {
        return $actor->user instanceof DemoActor && $actor->user->isAdmin;
    }
}
