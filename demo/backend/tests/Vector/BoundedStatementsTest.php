<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Store\JobStore;

/**
 * Requests whose statement count must not grow with the records they
 * handle, counted on MySQL's own counter: the shop's tables are there,
 * and Vector's own only with VECTOR_TEST_DB_CONNECTION=default.
 */
final class BoundedStatementsTest extends VectorTestCase
{
    /** The stall threshold is one settings read per list, not one per running job. */
    public function testTheJobsListReadsTheStallThresholdOnce(): void
    {
        $vector = $this->app->get(VectorDatabase::class);
        self::assertInstanceOf(VectorDatabase::class, $vector);

        if ($vector->isPostgres()) {
            self::markTestSkipped('Vector\'s tables are counted on MySQL: run with VECTOR_TEST_DB_CONNECTION=default.');
        }

        $jobs = $this->app->get(JobStore::class);
        self::assertInstanceOf(JobStore::class, $jobs);
        $actor = (string) (new Query($this->link()))->table('users')->select('id')->where('email', '=', 'admin@vector.local')->value('id');
        $headers = $this->realAdminHeaders();
        $created = [];

        try {
            $count = function (int $running) use ($jobs, $actor, $headers, &$created): int {
                while (count($created) < $running) {
                    $jobs->start($created[] = $jobs->create('action', 'products', 'bounded', $actor));
                }

                return $this->countStatements(fn () => $this->client->get('/vector/jobs', headers: $headers)->assertOk());
            };

            self::assertSame($count(2), $count(10));
        } finally {
            $this->vectorQuery()->table('vector_jobs')->whereIn('id', $created === [] ? [0] : $created)->delete();
        }
    }

    /** A synchronous action reads and loads its selection in a bounded number of statements, not per record. */
    public function testAnActionReadsItsSelectionAtOnce(): void
    {
        $ids = $this->productIds();
        $headers = $this->adminHeaders();
        // a change no product can take: the action declines (422), and nothing is written
        $count = fn (array $selection): int => $this->countStatements(fn () => $this->client->post('/vector/r/products/actions/adjust-stock', body: ['ids' => $selection, 'fields' => ['delta' => -100000]], headers: $headers)->assertStatus(422));

        self::assertSame($count(array_slice($ids, 0, 2)), $count($ids));
    }

    /**
     * A changeset and a batch read their records and load their entities
     * at once, then decide per record: a changeset every change of which
     * is refused, and a restore of records none of which is in the trash,
     * write nothing, so what is left to count is the reading.
     */
    public function testAChangesetAndABatchReadTheirRecordsAtOnce(): void
    {
        $ids = $this->productIds();
        $headers = $this->adminHeaders();
        $changes = fn (array $selection): int => $this->countStatements(fn () => $this->client->post('/vector/r/products/changes', body: [
            'changes' => array_map(static fn (int $id): array => ['id' => $id, 'values' => ['stock' => 'many']], $selection),
        ], headers: $headers)->assertStatus(422));
        $restore = fn (array $selection): int => $this->countStatements(fn () => $this->client->post('/vector/r/products/batch', body: ['action' => 'restore', 'ids' => $selection], headers: $headers)->assertOk());

        self::assertSame($changes(array_slice($ids, 0, 2)), $changes($ids));
        self::assertSame($restore(array_slice($ids, 0, 2)), $restore($ids));
    }

    /** @return list<int> ten products in the shop */
    private function productIds(): array
    {
        $ids = array_map('intval', array_column((new Query($this->link()))->table('products')->select('id')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->limit(10)->get(), 'id'));
        self::assertCount(10, $ids);

        return $ids;
    }

    private function link(): \Kinetis\Persistence\Contract\MysqlLink
    {
        $link = $this->app->get(\Kinetis\Persistence\Contract\MysqlLink::class);
        self::assertInstanceOf(\Kinetis\Persistence\Contract\MysqlLink::class, $link);

        return $link;
    }
}
