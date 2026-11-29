<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;

/**
 * Audit rows a test writes straight into `vector_audit`, under an actor
 * id of its own (never a seeded user's), so the demo's own trail, which
 * a person may be adding to meanwhile, is neither read nor removed.
 */
abstract class AuditTestCase extends VectorTestCase
{
    /** The actor every row of this test is recorded as, unless it says otherwise. */
    protected string $actor = '';

    /** The origin a row recorded as a real user carries, so tearDown() finds it. */
    protected string $origin = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = 'qa-' . bin2hex(random_bytes(5));
        $this->origin = 'qa-' . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        $this->vectorQuery()->table('vector_audit')->where('actor_id', 'LIKE', $this->actor . '%')->delete();
        $this->vectorQuery()->table('vector_audit')->where('origin', '=', $this->origin)->delete();
        parent::tearDown();
    }

    /**
     * Writes one row and answers its id; the columns not given are an
     * update of tag $record by this test's actor, now.
     *
     * @param array<string, mixed> $columns
     */
    protected function row(array $columns = []): int
    {
        return (int) $this->vectorQuery()->table('vector_audit')->insertGetId($this->columns($columns));
    }

    /**
     * Writes $count rows in one statement, oldest first, and answers their
     * ids newest first.
     *
     * @param array<string, mixed> $columns
     * @return list<int>
     */
    protected function rows(int $count, array $columns = []): array
    {
        $actor = (string) ($columns['actor_id'] ?? $this->actor);
        $this->vectorQuery()->table('vector_audit')->insert(array_fill(0, $count, $this->columns($columns)));

        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->vectorQuery()->table('vector_audit')->select('id')->where('actor_id', '=', $actor)->orderBy('id', 'DESC')->limit($count)->get(),
        );
    }

    /**
     * @param array<string, mixed> $columns
     * @return array<string, mixed>
     */
    private function columns(array $columns): array
    {
        $columns += [
            'resource' => 'tags',
            'record_id' => (string) $this->tags()[0],
            'actor_id' => $this->actor,
            'impersonator_id' => null,
            'event' => 'update',
            'changes' => ['name' => ['from' => 'Old', 'to' => 'New']],
            'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ];

        if (is_array($columns['changes'])) {
            $columns['changes'] = json_encode($columns['changes'], JSON_THROW_ON_ERROR);
        }

        return $columns;
    }

    /**
     * The first three tags by id.
     *
     * @return list<int>
     */
    protected function tags(): array
    {
        $ids = array_map('intval', array_column($this->shop()->table('tags')->select('id')->orderBy('id', 'ASC')->limit(3)->get(), 'id'));
        self::assertCount(3, $ids, 'the demo seeds tags');

        return $ids;
    }

    /**
     * One page of GET /vector/audit for this test's actor, unless the query names another.
     *
     * @param array<string, mixed> $query
     * @return array{data: list<array<string, mixed>>, nextCursor: int|null}
     */
    protected function page(array $query = []): array
    {
        $page = $this->client->get('/vector/audit', query: $query + ['actor' => $this->actor], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($page);
        self::assertSame(['data', 'nextCursor'], array_keys($page));

        /** @var array{data: list<array<string, mixed>>, nextCursor: int|null} $page */
        return $page;
    }

    /**
     * The ids of one page.
     *
     * @param array<string, mixed> $query
     * @return list<int>
     */
    protected function ids(array $query = []): array
    {
        return array_map('intval', array_column($this->page($query)['data'], 'id'));
    }

    protected function shop(): Query
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return new Query($link);
    }
}
