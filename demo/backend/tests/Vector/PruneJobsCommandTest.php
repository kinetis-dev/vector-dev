<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Tests\Fixtures\CommandOutput;
use Kinetis\Console\CommandArguments;
use Kinetis\Vector\Console\PruneJobsCommand;
use Kinetis\Vector\Store\JobStore;

/**
 * vector:jobs:prune deletes the finished jobs (done or failed) last
 * updated before --days ago, and nothing queued, running or newer;
 * --days is required. The rows a test writes are a century old, so
 * --days=36500 removes nothing of the demo's own.
 */
final class PruneJobsCommandTest extends VectorTestCase
{
    private const string OLD = '1920-01-01 00:00:00.000000';

    private string $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = 'qa-prune-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->vectorQuery()->table('vector_jobs')->where('actor_id', '=', $this->actor)->delete();
        parent::tearDown();
    }

    public function testItDeletesOnlyFinishedJobsOlderThanTheDays(): void
    {
        $this->job(JobStore::DONE, self::OLD);
        $this->job(JobStore::FAILED, self::OLD);
        $kept = [
            $this->job(JobStore::QUEUED, self::OLD),
            $this->job(JobStore::RUNNING, self::OLD),
            $this->job(JobStore::DONE, '1999-06-01 00:00:00.000000'),
            $this->job(JobStore::FAILED, JobStore::now()),
        ];

        [$status, $stdout, $stderr] = $this->prune(['--days=36500']);

        self::assertSame(0, $status);
        self::assertSame('', $stderr);
        self::assertMatchesRegularExpression('/^Deleted \d+ finished jobs? older than 36500 day\(s\)\.\n$/', $stdout);
        self::assertSame($kept, $this->mine());
    }

    public function testABatchDeletesAtMostItsSizeOldestFirst(): void
    {
        $oldest = $this->job(JobStore::DONE, '1910-01-01 00:00:00.000000');
        $older = $this->job(JobStore::FAILED, '1911-01-01 00:00:00.000000');
        $old = $this->job(JobStore::DONE, self::OLD);
        $store = $this->store();

        self::assertSame(2, $store->pruneBatch(new \DateTimeImmutable('1920-01-02 00:00:00', new \DateTimeZone('UTC')), 2));
        self::assertSame([$old], $this->mine(), 'the two oldest went');
        self::assertSame(0, $store->pruneBatch(new \DateTimeImmutable('1919-12-31 00:00:00', new \DateTimeZone('UTC')), 2));
        self::assertNotContains($oldest, $this->mine());
        self::assertNotContains($older, $this->mine());
    }

    public function testDaysIsRequiredAndAWholeNumber(): void
    {
        $this->job(JobStore::DONE, self::OLD);

        foreach ([[], ['--days'], ['--days=0'], ['--days=1.5'], ['--days=36501']] as $argv) {
            [$status, $stdout, $stderr] = $this->prune($argv);
            self::assertSame(1, $status);
            self::assertSame('', $stdout);
            self::assertStringContainsString('--days needs a whole number', $stderr);
        }

        self::assertCount(1, $this->mine());
    }

    /** A job row of this test's actor, in $status, last updated at $updatedAt. */
    private function job(string $status, string $updatedAt): int
    {
        $id = $this->store()->create('export', 'products', 'export', $this->actor);
        $this->vectorQuery()->table('vector_jobs')->where('id', '=', $id)->update(['status' => $status, 'updated_at' => $updatedAt]);

        return $id;
    }

    /**
     * @param list<string> $argv
     * @return array{int, string, string}
     */
    private function prune(array $argv): array
    {
        $capture = new CommandOutput();
        $status = new PruneJobsCommand($this->store(), $capture->output)->run(CommandArguments::parse($argv));

        return [$status, $capture->stdout(), $capture->stderr()];
    }

    /** @return list<int> this test's rows, oldest id first */
    private function mine(): array
    {
        return array_map('intval', array_column($this->vectorQuery()->table('vector_jobs')->select('id')->where('actor_id', '=', $this->actor)->orderBy('id', 'ASC')->get(), 'id'));
    }

    private function store(): JobStore
    {
        $store = $this->app->get(JobStore::class);
        self::assertInstanceOf(JobStore::class, $store);

        return $store;
    }
}
