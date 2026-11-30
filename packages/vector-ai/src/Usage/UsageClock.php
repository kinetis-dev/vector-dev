<?php

declare(strict_types=1);

namespace Kinetis\VectorAi\Usage;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The current time in UTC, for the time a usage row is stamped with and
 * the midnight UsageLedger counts today's spend from.
 * {@see \Kinetis\VectorAi\PackageBootstrap::register()} binds the system
 * clock; a test binds one of its own.
 */
final readonly class UsageClock
{
    /** @var Closure(): DateTimeImmutable */
    private Closure $now;

    /** @param (Closure(): DateTimeImmutable)|null $now */
    public function __construct(?Closure $now = null)
    {
        $this->now = $now ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return ($this->now)()->setTimezone(new DateTimeZone('UTC'));
    }
}
