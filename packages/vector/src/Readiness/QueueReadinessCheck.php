<?php

declare(strict_types=1);

namespace Kinetis\Vector\Readiness;

use Kinetis\Container\AppScope;
use Kinetis\Http\Readiness\ReadinessCheck;
use Kinetis\Vector\Jobs\VectorQueue;

/**
 * `vector.queue` on `GET /__kinetis/ready`: asks the backend Vector's
 * background jobs go to how many jobs wait on `VECTOR_QUEUE`, and fails
 * with the backend's own reason when it cannot answer. A deployment
 * whose configuration leaves Vector without a queue has nothing to reach,
 * so the check passes there; the admin names that reason wherever a job
 * would start.
 *
 * The backend suspends the probe's Fiber while it waits, and the
 * framework's probe deadline bounds the wait.
 */
final readonly class QueueReadinessCheck implements ReadinessCheck
{
    public const string NAME = 'vector.queue';

    public function __construct(private AppScope $app) {}

    #[\Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[\Override]
    public function check(): void
    {
        $queue = $this->app->get(VectorQueue::class);

        if (!$queue instanceof VectorQueue) {
            throw new \LogicException(VectorQueue::class . ' is bound to ' . get_debug_type($queue) . '.');
        }

        if (!$queue->available()) {
            return;
        }

        $queue->waiting();
    }
}
