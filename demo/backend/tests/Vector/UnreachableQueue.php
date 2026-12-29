<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Queue\Job;
use Kinetis\Queue\QueuedJob;
use Kinetis\Queue\QueueInterface;

/** A queue backend whose server is down: every read fails the way a refused connection does. */
final class UnreachableQueue implements QueueInterface
{
    public function push(Job $job, int $delaySeconds = 0, string $queue = 'default', ?int $maxAttempts = null): void
    {
        throw new \RuntimeException('Redis refused the connection.');
    }

    public function pop(int $timeoutSeconds = 0, array $queues = ['default']): ?QueuedJob
    {
        throw new \RuntimeException('Redis refused the connection.');
    }

    public function ack(QueuedJob $job): void {}

    public function release(QueuedJob $job, int $delaySeconds = 0): void {}

    public function fail(QueuedJob $job): void {}

    public function size(string $queue = 'default'): int
    {
        throw new \RuntimeException('Redis refused the connection.');
    }
}
