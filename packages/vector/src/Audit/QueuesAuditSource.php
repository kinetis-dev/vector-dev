<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Queues\Auth\QueueDashboardPolicyInterface;
use Kinetis\Vector\Queues\QueueDashboard;

/** The queue dashboard's rows (`vector-queues`): shown to whoever the dashboard itself is there for. */
final readonly class QueuesAuditSource implements AuditSourceInterface
{
    public function __construct(
        private QueueDashboard $dashboard,
        private QueueDashboardPolicyInterface $policy,
    ) {}

    #[\Override]
    public function visible(ActorContext $actor): bool
    {
        return $this->dashboard->available($this->policy, $actor);
    }
}
