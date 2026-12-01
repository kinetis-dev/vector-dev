<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Tests\Fixtures\CommandOutput;
use Kinetis\Console\CommandArguments;
use Kinetis\Vector\Console\PruneAuditCommand;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Store\AuditStore;

/**
 * vector:audit:prune deletes the entries older than --days, BATCH at a
 * time, and nothing newer; --days is required. The rows a test writes
 * are a century old, so --days=36500 removes nothing of the demo's own.
 */
final class AuditPruneCommandTest extends AuditTestCase
{
    private const string OLD = '1920-01-01 00:00:00.000000';

    public function testItDeletesOnlyTheEntriesOlderThanTheDaysInBatches(): void
    {
        $this->rows(PruneAuditCommand::BATCH + 1, ['created_at' => self::OLD]);
        $kept = [$this->row(['created_at' => '1999-06-01 00:00:00.000000']), $this->row()];

        [$status, $stdout, $stderr] = $this->prune(['--days=36500']);

        self::assertSame(0, $status);
        self::assertSame('', $stderr);
        self::assertMatchesRegularExpression('/^Deleted \d+ audit entr(y|ies) older than 36500 day\(s\)\.\n$/', $stdout);
        self::assertGreaterThanOrEqual(PruneAuditCommand::BATCH + 1, (int) substr($stdout, 8), 'more than one batch went');
        self::assertSame(array_reverse($kept), $this->mine());
    }

    public function testABatchDeletesAtMostItsSizeOldestFirst(): void
    {
        $ids = $this->rows(5, ['created_at' => self::OLD]);
        $store = new AuditStore($this->database());

        self::assertSame(2, $store->pruneBatch('1920-01-02 00:00:00.000000', 2));
        self::assertSame(array_slice($ids, 0, 3), $this->mine(), 'the two oldest went');
        self::assertSame(0, $store->pruneBatch('1919-12-31 00:00:00.000000', 2));
    }

    /**
     * Entries recorded at the same moment go lowest id first, whatever
     * order the database holds them in: rewriting their time newest
     * first stores PostgreSQL's new row versions in the opposite order
     * of their ids.
     */
    public function testEntriesRecordedAtTheSameMomentGoLowestIdFirst(): void
    {
        $ids = $this->rows(5, ['created_at' => '1921-01-01 00:00:00.000000']);

        foreach ($ids as $id) {
            $this->vectorQuery()->table('vector_audit')->where('id', '=', $id)->update(['created_at' => self::OLD]);
        }

        self::assertSame(2, new AuditStore($this->database())->pruneBatch('1920-01-02 00:00:00.000000', 2));
        self::assertSame(array_slice($ids, 0, 3), $this->mine(), 'the two lowest ids went');
    }

    public function testDaysIsRequiredAndAWholeNumber(): void
    {
        $this->row(['created_at' => self::OLD]);

        foreach ([[], ['--days'], ['--days=0'], ['--days=1.5'], ['--days=36501']] as $argv) {
            [$status, $stdout, $stderr] = $this->prune($argv);
            self::assertSame(1, $status);
            self::assertSame('', $stdout);
            self::assertStringContainsString('--days needs a whole number', $stderr);
        }

        self::assertCount(1, $this->mine());
    }

    /**
     * @param list<string> $argv
     * @return array{int, string, string}
     */
    private function prune(array $argv): array
    {
        $capture = new CommandOutput();
        $status = new PruneAuditCommand(new AuditStore($this->database()), $capture->output)->run(CommandArguments::parse($argv));

        return [$status, $capture->stdout(), $capture->stderr()];
    }

    /** @return list<int> this test's rows, newest first */
    private function mine(): array
    {
        return array_map('intval', array_column($this->vectorQuery()->table('vector_audit')->select('id')->where('actor_id', '=', $this->actor)->orderBy('id', 'DESC')->get(), 'id'));
    }

    private function database(): VectorDatabase
    {
        $database = $this->app->get(VectorDatabase::class);
        self::assertInstanceOf(VectorDatabase::class, $database);

        return $database;
    }
}
