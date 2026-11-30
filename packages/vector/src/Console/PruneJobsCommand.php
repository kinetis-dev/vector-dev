<?php

declare(strict_types=1);

namespace Kinetis\Vector\Console;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Console\Attributes\Command;
use Kinetis\Console\CommandArguments;
use Kinetis\Console\Output;
use Kinetis\Vector\Store\JobStore;

/**
 * Deletes every finished `vector_jobs` row (done or failed, with the file
 * an export left in it) last updated more than `--days=<n>` days ago,
 * BATCH rows a statement, so no statement holds its locks for long, and
 * prints how many it deleted. A queued or running row is never deleted:
 * `vector:jobs:reap` closes a stalled one first. The retention is the
 * application's to choose, so `--days` has no default: run this from a
 * scheduler. The count goes to stdout, a refused --days to stderr.
 */
final readonly class PruneJobsCommand
{
    public const int BATCH = 1000;

    /** A hundred years, as the other prune commands cap their age. */
    private const int MAX_DAYS = 36_500;

    public function __construct(
        private JobStore $store,
        private Output $output,
    ) {}

    #[Command('vector:jobs:prune', description: 'Deletes finished jobs older than --days=<n>, in batches.')]
    public function run(CommandArguments $arguments): int
    {
        $days = $arguments->option('days') ?? '';

        if (preg_match('/^[1-9]\d{0,4}$/D', $days) !== 1 || (int) $days > self::MAX_DAYS) {
            $this->output->error('--days needs a whole number of days from 1 to ' . self::MAX_DAYS . ', e.g. --days=30.');

            return 1;
        }

        $before = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify("-{$days} days");
        $deleted = 0;

        do {
            $batch = $this->store->pruneBatch($before, self::BATCH);
            $deleted += $batch;
        } while ($batch === self::BATCH);

        $this->output->line("Deleted {$deleted} finished job" . ($deleted === 1 ? '' : 's') . " older than {$days} day(s).");

        return 0;
    }
}
