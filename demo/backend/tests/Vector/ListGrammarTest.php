<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;

/** Filters, search, grouping, summaries, cursor pagination and export against the seeded products. */
final class ListGrammarTest extends VectorTestCase
{
    /**
     * The operators ResourceServiceTest does not cover, each checked against
     * the count the database gives for the same predicate, on rows that
     * exist: an enum's equality and exclusion, a money lower bound, a null
     * check, a day as the upper bound of a timestamp, a relation's id list
     * and a boolean.
     */
    public function testFiltersCompileToTypedPredicates(): void
    {
        $live = fn (): Query => $this->shop()->table('products')->where('deleted_at', '=', null);
        $day = substr((string) $live()->whereRaw('released_at IS NOT NULL')->orderBy('released_at', 'ASC')->value('released_at'), 0, 10);
        $categories = array_map('intval', array_column($this->shop()->table('categories')->select('id')->whereIn('slug', ['headphones', 'speakers'])->get(), 'id'));
        self::assertCount(2, $categories, 'the seed has the Headphones and Speakers categories');

        $cases = [
            [['status' => 'active'], $live()->where('status', '=', 'active')],
            [['status' => ['nin' => 'active,archived']], $live()->whereRaw("status NOT IN ('active', 'archived')")],
            [['priceCents' => ['gte' => '50000']], $live()->where('price_cents', '>=', 50000)],
            [['releasedAt' => ['null' => '']], $live()->whereRaw('released_at IS NULL')],
            [['releasedAt' => ['lte' => $day]], $live()->whereRaw('released_at <= ?', ["{$day} 23:59:59.999999"])],
            [['category' => ['in' => implode(',', $categories)]], $live()->whereIn('category_id', $categories)],
            [['isFeatured' => 'true'], $live()->where('is_featured', '=', 1)],
        ];

        foreach ($cases as [$filter, $query]) {
            $name = json_encode($filter, JSON_THROW_ON_ERROR);
            $expected = $query->count();
            self::assertGreaterThan(0, $expected, $name);
            $listed = $this->client->get('/vector/r/products', query: ['filter' => $filter, 'perPage' => 1], headers: $this->adminHeaders())->assertOk()->json();
            self::assertIsArray($listed);
            self::assertSame($expected, $listed['total'], $name);
        }
    }

    public function testFilterRefusalsAre422(): void
    {
        $this->client->get('/vector/r/products', query: ['filter' => ['description' => 'x']], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['filter' => ['status' => ['like' => 'x']]], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['filter' => ['priceCents' => ['gt' => 'abc']]], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['filter' => ['status' => 'nope']], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['filter' => ['stock' => ['between' => '1']]], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['filter' => ['tags' => '1']], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/categories', query: ['filter' => ['trashed' => 'only']], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['group' => 'description'], headers: $this->adminHeaders())->assertStatus(422);
        $this->client->get('/vector/r/products', query: ['cursor' => '', 'sort' => 'name'], headers: $this->adminHeaders())->assertStatus(422);
    }

    public function testSearchGroupingSummariesAndCursor(): void
    {
        $search = $this->client->get('/vector/r/products', query: ['q' => 'SKU-0001', 'perPage' => 50], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($search);
        self::assertSame(10, $search['total'], 'SKU-00010 to SKU-00019');

        $grouped = $this->client->get('/vector/r/products', query: ['group' => 'status', 'sort' => '-priceCents', 'perPage' => 200, 'summaries' => '1'], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($grouped);
        $statuses = array_column($grouped['data'], 'status');
        $sorted = $statuses;
        sort($sorted);
        self::assertSame($sorted, $statuses, 'grouped rows arrive in group order');
        self::assertArrayHasKey('summaries', $grouped);
        self::assertIsFloat($grouped['summaries']['priceCents']);
        self::assertIsInt($grouped['summaries']['stock']);
        self::assertSame(array_sum(array_column($grouped['data'], 'stock')), $grouped['summaries']['stock'], 'the summary covers the same rows');

        $statements = $this->countStatements(function (): void {
            $this->client->get('/vector/r/products', query: ['perPage' => 50, 'summaries' => '1', 'q' => 'a', 'filter' => ['status' => 'active']], headers: $this->adminHeaders())->assertOk();
        });
        self::assertLessThanOrEqual(5, $statements, 'COUNT, page, labels, counts, summaries');

        $first = $this->client->get('/vector/r/products', query: ['cursor' => '', 'perPage' => 3], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($first);
        self::assertCount(3, $first['data']);
        self::assertTrue($first['hasMore']);
        self::assertArrayNotHasKey('total', $first);
        $second = $this->client->get('/vector/r/products', query: ['cursor' => $first['nextCursor'], 'perPage' => 3], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($second);
        self::assertGreaterThan($first['data'][2]['id'], $second['data'][0]['id']);
    }

    public function testGlobalSearchSpansResources(): void
    {
        $results = $this->client->get('/vector/search', query: ['q' => 'Ada'], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($results);
        self::assertNotEmpty($results['results']);
        self::assertContains('customers', array_column($results['results'], 'resource'));
        self::assertSame(['resource', 'resourceLabel', 'id', 'title', 'subtitle', 'image'], array_keys($results['results'][0]));
        $this->client->get('/vector/search', query: ['q' => ''], headers: $this->adminHeaders())->assertOk()->assertJsonPath('results', []);
    }

    public function testColumnsAlwaysKeepTheRowsIdentity(): void
    {
        // the list shows SKU and name only, but still links each row to its record
        $page = $this->client->get('/vector/r/products', query: ['columns' => 'sku,name', 'q' => 'SKU-00042'], headers: $this->adminHeaders())
            ->assertOk()->json();
        self::assertIsArray($page);
        self::assertSame(1, $page['total']);
        self::assertSame(['id', 'sku', 'name', '_trashed', '_version'], array_keys($page['data'][0]));
        self::assertIsInt($page['data'][0]['id']);

        // asked for, the key is not repeated and stays where it was asked
        $withId = $this->client->get('/vector/r/products', query: ['columns' => 'sku,id', 'q' => 'SKU-00042'], headers: $this->adminHeaders())
            ->assertOk()->json();
        self::assertIsArray($withId);
        self::assertSame(['sku', 'id', '_trashed', '_version'], array_keys($withId['data'][0]));
    }

    public function testExportIsCsvUnderTheSameGrammar(): void
    {
        $response = $this->client->get('/vector/r/products/export', query: ['filter' => ['status' => 'archived'], 'columns' => 'sku,name,category,priceCents'], headers: $this->adminHeaders())
            ->assertOk();
        self::assertStringStartsWith('text/csv', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('attachment; filename="products-', $response->getHeaderLine('Content-Disposition'));
        $lines = explode("\r\n", trim($response->body()));
        self::assertSame("\xEF\xBB\xBF" . 'SKU,Name,Category,Price', $lines[0]);
        self::assertGreaterThan(1, count($lines));
        self::assertMatchesRegularExpression('/^SKU-\d{5},/', $lines[1]);

        $this->client->get('/vector/r/products/export', query: ['format' => 'ods'], headers: $this->adminHeaders())->assertValidationError('format');
    }

    private function shop(): Query
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return new Query($link);
    }
}
