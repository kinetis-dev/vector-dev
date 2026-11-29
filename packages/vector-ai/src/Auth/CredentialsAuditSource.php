<?php

declare(strict_types=1);

namespace Kinetis\VectorAi\Auth;

use Kinetis\Vector\Audit\AuditSourceInterface;
use Kinetis\Vector\Auth\ActorContext;

/** The provider-key rows (`vector-ai:credentials`) in the audit: shown to whoever may configure AI. */
final readonly class CredentialsAuditSource implements AuditSourceInterface
{
    public function __construct(private AiAccessInterface $access) {}

    #[\Override]
    public function visible(ActorContext $actor): bool
    {
        return $this->access->canConfigure($actor->user);
    }
}
