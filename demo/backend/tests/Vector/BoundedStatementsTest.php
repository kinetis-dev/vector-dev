<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Store\JobStore;

/**
 * Requests whose statement count must not grow with the rows they
 * handle. Counted on MySQL's own counter, so only where Vector's tables
 * are on MySQL too: run with VECTOR_TEST_DB_CONNECTION=default.
 */
final class BoundedStatementsTest extends VectorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $vector = $this->app->get(VectorDatabase::class);
        self::assertInstanceOf(VectorDatabase::class, $vector);

        if ($vector->isPostgres()) {
            self::markTestSkipped('Statements are counted on MySQL: run with VECTOR_TEST_DB_CONNECTION=default.');
        }
    }

    /** The stall threshold is one settings read per list, not one per running job. */
    public function testTheJobsListReadsTheStallThresholdOnce(): void
    {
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

    private function link(): \Kinetis\Persistence\Contract\MysqlLink
    {
        $link = $this->app->get(\Kinetis\Persistence\Contract\MysqlLink::class);
        self::assertInstanceOf(\Kinetis\Persistence\Contract\MysqlLink::class, $link);

        return $link;
    }
}
