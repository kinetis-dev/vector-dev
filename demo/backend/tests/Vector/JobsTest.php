<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Authorization\AuthorizationResponse;
use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Auth\AllowAllPolicy;
use Kinetis\Vector\Auth\ResourcePolicy;
use Kinetis\Vector\Exception\VectorException;
use Kinetis\Vector\Jobs\RunActionJob;
use Kinetis\Vector\Store\JobStore;
use Kinetis\Queue\QueueInterface;

/** Queued actions, queued exports and imports, run inline through the sync queue, and what they leave behind. */
final class JobsTest extends VectorTestCase
{
    private FrozenArchivedPolicy $policy;

    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $this->policy = new FrozenArchivedPolicy();
        $app->instance(AllowAllPolicy::class, $this->policy);
    }

    /**
     * A job whose resource or action is gone by the time it runs (a deploy
     * renamed or removed it), or whose actor no longer resolves, ends
     * failed with the reason, not queued forever.
     */
    public function testAJobThatCannotResolveWhatItRunsEndsFailed(): void
    {
        $jobs = $this->app->get(JobStore::class);
        self::assertInstanceOf(JobStore::class, $jobs);
        $queue = $this->app->get(QueueInterface::class);
        self::assertInstanceOf(QueueInterface::class, $queue);
        $admin = (string) (new Query($this->link()))->table('users')->select('id')->where('email', '=', 'admin@vector.local')->value('id');
        $created = [];

        try {
            foreach ([
                ['products', 'no-such-action', $admin, 'Unknown action no-such-action.'],
                ['no-such-resource', 'reprice-products', $admin, 'No resource is registered as "no-such-resource".'],
                ['products', 'reprice-products', '990999', 'Actor 990999 cannot run this job: unknown, or no longer admitted to the admin.'],
            ] as [$resource, $action, $actor, $reason]) {
                $jobId = $created[] = $jobs->create('action', $resource, $action, $actor);

                try {
                    $queue->push(new RunActionJob($jobId, $resource, $action, ['ids' => [1]], '{}', $actor));
                    self::fail("{$resource}/{$action} ran.");
                } catch (VectorException) {
                    // the sync queue rethrows the job's failure, as a worker logs it
                }

                $job = $jobs->find($jobId);
                self::assertSame(JobStore::FAILED, $job['status'] ?? null, "{$resource}/{$action} as {$actor}");
                self::assertSame($reason, $job['failure'] ?? null);
            }

            $inbox = $this->vectorQuery()->table('vector_notifications')->where('owner_id', '=', $admin)->where('link', '=', "/jobs/{$created[0]}")->first();
            self::assertIsArray($inbox, 'the admin was told');
            self::assertSame("Job {$created[0]} failed", $inbox['title']);
        } finally {
            if ($created !== []) {
                $this->vectorQuery()->table('vector_notifications')->whereIn('link', array_map(static fn (int $id): string => "/jobs/{$id}", $created))->delete();
                $this->vectorQuery()->table('vector_jobs')->whereIn('id', $created)->delete();
            }
        }
    }

    /** A create-only import reports its progress every hundred rows, as an update does. */
    public function testACreateImportReportsItsProgressEveryHundredRows(): void
    {
        $link = $this->link();
        $categoryId = (int) (new Query($link))->table('categories')->select('id')->orderBy('id', 'ASC')->value('id');
        $stamp = bin2hex(random_bytes(3));
        $headers = 'sku,name,slug,status,category,priceCents,currency,stock,weightKg,isFeatured';
        $csv = "{$headers}\r\n";

        for ($i = 1; $i <= 250; $i++) {
            $csv .= "BULK-{$stamp}-{$i},Bulk {$i},bulk-{$stamp}-{$i},draft,{$categoryId},1500,EUR,3,0.4,false\r\n";
        }

        $seen = [];
        // what the job's row says each time a row is about to be created
        $this->policy->onCreate = function () use (&$seen): void {
            $seen[] = (int) $this->vectorQuery()->table('vector_jobs')->where('kind', '=', 'import')->orderBy('id', 'DESC')->value('processed');
        };

        try {
            $job = $this->import($csv, array_combine($fields = explode(',', $headers), $fields), 'create', '');
            $this->assertResult(['created' => 250, 'updated' => 0, 'failed' => 0], $job);
            $job->assertJsonPath('data.processed', 250)->assertJsonPath('data.total', 250);
            self::assertContains(100, $seen, 'the 101st row saw the progress of the first hundred');
            self::assertContains(200, $seen);
        } finally {
            $this->policy->onCreate = null;
            (new Query($link))->table('products')->where('sku', 'LIKE', "BULK-{$stamp}-%")->delete();
        }
    }

    /**
     * A CSV export of a belongsTo and a many-to-many column imports back
     * unchanged: the export writes the keys the import reads.
     */
    public function testAnExportOfRelationColumnsImportsBackUnchanged(): void
    {
        $link = $this->link();
        $products = (new Query($link))->table('products')->select('id', 'sku', 'category_id')->where('status', '!=', 'archived')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->limit(3)->get();
        $tags = array_map('intval', array_column((new Query($link))->table('tags')->select('id')->orderBy('id', 'ASC')->limit(2)->get(), 'id'));
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $products);
        $before = (new Query($link))->table('product_tag')->whereIn('product_id', $ids)->get();
        // two tags, none, one
        $members = [$ids[0] => $tags, $ids[1] => [], $ids[2] => [$tags[1]]];

        try {
            $this->setTags($members);
            $export = $this->client->get('/vector/r/products/export', query: ['columns' => 'sku,category,tags', 'sort' => 'sku', 'filter' => ['sku' => ['in' => implode(',', array_column($products, 'sku'))]]], headers: $this->realAdminHeaders())
                ->assertOk()->body();
            $csv = substr($export, 3);
            $lines = explode("\r\n", trim($csv));
            self::assertSame('SKU,Category,Tags', $lines[0]);
            self::assertSame("{$products[0]['sku']},{$products[0]['category_id']},{$tags[0]}|{$tags[1]}", $lines[1]);
            self::assertSame("{$products[1]['sku']},{$products[1]['category_id']},", $lines[2]);

            $preview = $this->upload('/vector/r/products/import/preview', $csv)->assertOk()->json();
            self::assertIsArray($preview);
            self::assertSame(['SKU' => 'sku', 'Category' => 'category', 'Tags' => 'tags'], $preview['mapping']);
            $this->assertResult(['created' => 0, 'updated' => 3, 'failed' => 0], $this->import($csv, $preview['mapping'], 'update', 'sku'));

            foreach ($products as $product) {
                self::assertSame((int) $product['category_id'], (int) (new Query($link))->table('products')->where('id', '=', (int) $product['id'])->value('category_id'));
            }

            self::assertSame($members, $this->tagsOf($ids));
        } finally {
            (new Query($link))->table('product_tag')->whereIn('product_id', $ids)->delete();

            if ($before !== []) {
                (new Query($link))->table('product_tag')->insert($before);
            }
        }
    }

    /** An empty many-to-many cell on an update is not given: the record keeps its members. */
    public function testAnEmptyManyToManyCellKeepsTheMembersOnUpdate(): void
    {
        $link = $this->link();
        $product = (new Query($link))->table('products')->select('id', 'sku', 'name')->where('status', '!=', 'archived')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->first();
        self::assertIsArray($product);
        $id = (int) $product['id'];
        $tag = (int) (new Query($link))->table('tags')->select('id')->orderBy('id', 'ASC')->value('id');
        $before = (new Query($link))->table('product_tag')->where('product_id', '=', $id)->get();

        try {
            $this->setTags([$id => [$tag]]);
            $this->assertResult(['created' => 0, 'updated' => 1, 'failed' => 0], $this->import("sku,name,tags\r\n{$product['sku']},Kept tags,\r\n", ['sku' => 'sku', 'name' => 'name', 'tags' => 'tags'], 'update', 'sku'));
            self::assertSame('Kept tags', (new Query($link))->table('products')->where('id', '=', $id)->value('name'));
            self::assertSame([$id => [$tag]], $this->tagsOf([$id]));
        } finally {
            (new Query($link))->table('products')->where('id', '=', $id)->update(['name' => $product['name']]);
            (new Query($link))->table('product_tag')->where('product_id', '=', $id)->delete();

            if ($before !== []) {
                (new Query($link))->table('product_tag')->insert($before);
            }
        }
    }

    public function testAnExportFollowsTheListsSort(): void
    {
        $skus = ['SKU-00010', 'SKU-00011', 'SKU-00012'];

        foreach (['-sku' => array_reverse($skus), 'sku' => $skus] as $sort => $expected) {
            $export = $this->client->get('/vector/r/products/export', query: ['columns' => 'sku', 'sort' => $sort, 'filter' => ['sku' => ['in' => implode(',', $skus)]]], headers: $this->realAdminHeaders())
                ->assertOk()->body();
            self::assertSame(['SKU', ...$expected], explode("\r\n", trim(substr($export, 3))), "sort={$sort}");
        }
    }
    public function testAQueuedActionRunsInChunksAndReportsIntoItsJobRow(): void
    {
        $link = $this->link();
        // the columns repricing changes, as stored, put back whatever the test does
        $before = (new Query($link))->table('products')->select('id', 'price_cents', 'updated_at', 'version')->where('status', '=', 'draft')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->limit(3)->get();
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $before);
        // read-all below marks the admin's whole inbox read: what a person had not read yet becomes unread again after
        $admin = (string) (new Query($link))->table('users')->select('id')->where('email', '=', 'admin@vector.local')->value('id');
        $unread = array_map(static fn (array $r): int => (int) $r['id'], $this->vectorQuery()->table('vector_notifications')->select('id')->where('owner_id', '=', $admin)->where('read_at', '=', null)->get());

        try {
            $queued = $this->client->post('/vector/r/products/actions/reprice-products', body: ['ids' => $ids, 'fields' => ['percent' => 10]], headers: $this->realAdminHeaders())
                ->assertStatus(202)
                ->assertJsonPath('type', 'job')
                ->json();
            self::assertIsArray($queued);
            $jobId = $queued['jobId'];

            // the sync queue already ran it
            $job = $this->client->get("/vector/jobs/{$jobId}", headers: $this->realAdminHeaders())
                ->assertOk()
                ->assertJsonPath('data.status', 'done')
                ->assertJsonPath('data.kind', 'action')
                ->assertJsonPath('data.processed', 3)
                ->assertJsonPath('data.total', 3)
                ->json();
            self::assertIsArray($job);
            self::assertSame(3, $job['data']['result']['affected']);

            foreach ($before as $row) {
                $now = (int) (new Query($link))->table('products')->where('id', '=', (int) $row['id'])->value('price_cents');
                self::assertSame((int) round((int) $row['price_cents'] * 1.1), $now);
            }

            // this job's notification landed, the job lists for its actor only, and the dialog is validated before queueing
            $inbox = $this->client->get('/vector/notifications', headers: $this->realAdminHeaders())->assertOk()->json();
            self::assertIsArray($inbox);
            self::assertGreaterThanOrEqual(1, $inbox['unread']);
            self::assertStringContainsString('Reprice', $this->notificationOf($inbox, $jobId)['title']);
            $this->client->get("/vector/jobs/{$jobId}", headers: ['Authorization' => 'Bearer ' . $this->tokenFor('42')])->assertNotFound();
            $this->client->post('/vector/r/products/actions/reprice-products', body: ['ids' => $ids, 'fields' => ['percent' => 'x']], headers: $this->realAdminHeaders())->assertValidationError('percent');
            $this->client->post('/vector/notifications/read-all', headers: $this->realAdminHeaders())->assertOk();
            $this->client->get('/vector/me', headers: $this->realAdminHeaders())->assertOk()->assertJsonPath('unreadNotifications', 0);
        } finally {
            foreach ($before as $row) {
                (new Query($link))->table('products')->where('id', '=', (int) $row['id'])->update(array_diff_key($row, ['id' => true]));
            }

            if ($unread !== []) {
                $this->vectorQuery()->table('vector_notifications')->whereIn('id', $unread)->update(['read_at' => null]);
            }
        }
    }

    /**
     * The inbox entry of one job, wherever it lists: a person using the
     * demo meanwhile may have newer ones.
     *
     * @param array<string, mixed> $inbox
     * @return array<string, mixed>
     */
    private function notificationOf(array $inbox, int $jobId): array
    {
        self::assertIsArray($inbox['data']);

        foreach ($inbox['data'] as $entry) {
            if (is_array($entry) && ($entry['link'] ?? null) === "/jobs/{$jobId}") {
                return $entry;
            }
        }

        self::fail("No notification for job {$jobId}.");
    }

    public function testAnExportAboveTheInlineLimitBecomesAJobWithADownload(): void
    {
        $queued = $this->client->get('/vector/r/products/export', query: ['columns' => 'sku,name'], headers: $this->realAdminHeaders())
            ->assertStatus(202)
            ->assertJsonPath('type', 'job')
            ->json();
        self::assertIsArray($queued);
        $jobId = $queued['jobId'];

        $this->client->get("/vector/jobs/{$jobId}", headers: $this->realAdminHeaders())
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.hasFile', true);
        $download = $this->client->get("/vector/jobs/{$jobId}/download", headers: $this->realAdminHeaders())->assertOk();
        self::assertStringStartsWith('text/csv', $download->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $download->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString('sandbox', $download->getHeaderLine('Content-Security-Policy'));
        self::assertGreaterThan(100, substr_count($download->body(), "\r\n"));

        // under the limit the export stays inline
        $this->client->get('/vector/r/products/export', query: ['filter' => ['status' => 'archived']], headers: $this->realAdminHeaders())->assertOk();
        $jobs = $this->client->get('/vector/jobs', headers: $this->realAdminHeaders())->assertOk()->json();
        self::assertIsArray($jobs);
        self::assertSame($jobId, $jobs['data'][0]['id']);
    }

    public function testAnImportPreviewsMapsCreatesAndReportsFailedRows(): void
    {
        $link = $this->link();
        $categoryId = (int) (new Query($link))->table('categories')->select('id')->orderBy('id', 'ASC')->value('id');
        $tagId = (int) (new Query($link))->table('tags')->select('id')->orderBy('id', 'ASC')->value('id');
        $stamp = bin2hex(random_bytes(3));
        // an active product needs its release date (the demo's requiredWhen)
        $csv = "SKU,Name,slug,status,category,priceCents,currency,stock,weightKg,isFeatured,tags,releasedAt,ignored\r\n"
            . "IMP-{$stamp}-1,Imported one,imported-one-{$stamp},draft,{$categoryId},1999,EUR,5,0.5,false,{$tagId},,x\r\n"
            . "IMP-{$stamp}-2,Imported two,imported-two-{$stamp},active,{$categoryId},2999,EUR,1,1,true,,2026-01-15T09:00:00Z,x\r\n"
            . "IMP-{$stamp}-3,Broken,imported-three-{$stamp},nope,{$categoryId},abc,EUR,1,1,false,,,x\r\n";

        $preview = $this->upload('/vector/r/products/import/preview', $csv)->assertOk()->json();
        self::assertIsArray($preview);
        self::assertSame(3, $preview['rows']);
        self::assertSame('sku', $preview['mapping']['SKU']);
        self::assertSame('name', $preview['mapping']['Name']);
        self::assertArrayNotHasKey('ignored', $preview['mapping']);
        self::assertCount(3, $preview['sample']);

        $mapping = $preview['mapping'];
        $this->upload('/vector/r/products/import', $csv, ['mapping' => json_encode(['SKU' => 'bogus'], JSON_THROW_ON_ERROR)])->assertStatus(422);

        try {
            $queued = $this->upload('/vector/r/products/import', $csv, ['mapping' => json_encode($mapping, JSON_THROW_ON_ERROR)])
                ->assertStatus(202)
                ->assertJsonPath('rows', 3)
                ->json();
            self::assertIsArray($queued);
            $jobId = $queued['jobId'];

            $job = $this->client->get("/vector/jobs/{$jobId}", headers: $this->realAdminHeaders())
                ->assertOk()
                ->assertJsonPath('data.status', 'done')
                ->assertJsonPath('data.result.created', 2)
                ->assertJsonPath('data.result.failed', 1)
                ->assertJsonPath('data.hasFile', true)
                ->json();
            self::assertIsArray($job);
            $failed = $this->client->get("/vector/jobs/{$jobId}/download", headers: $this->realAdminHeaders())->assertOk()->body();
            self::assertStringContainsString("IMP-{$stamp}-3", $failed);
            self::assertStringContainsString('status', $failed);

            $created = (new Query($link))->table('products')->where('sku', 'LIKE', "IMP-{$stamp}-%")->orderBy('sku', 'ASC')->get();
            self::assertCount(2, $created);
            self::assertSame('active', $created[1]['status']);
            self::assertSame(1, (new Query($link))->table('product_tag')->where('product_id', '=', (int) $created[0]['id'])->count(), 'the manyToMany column attached a tag');
            self::assertGreaterThanOrEqual(2, $this->vectorQuery()->table('vector_audit')->where('resource', '=', 'products')->where('event', '=', 'create')->whereIn('record_id', array_map(static fn (array $r): string => (string) $r['id'], $created))->count());
        } finally {
            (new Query($link))->table('products')->where('sku', 'LIKE', "IMP-{$stamp}-%")->delete();
        }
    }

    /**
     * A failed flush keeps its insert pending in the manager: a row the
     * database refused once went out again with the next row's flush,
     * failing that row too, with the first row's reason.
     */
    public function testARowTheDatabaseRefusesDoesNotFailTheRowsAfterIt(): void
    {
        $link = $this->link();
        $categoryId = (int) (new Query($link))->table('categories')->select('id')->orderBy('id', 'ASC')->value('id');
        $stamp = bin2hex(random_bytes(3));
        $headers = 'sku,name,slug,status,category,priceCents,currency,stock,weightKg,isFeatured';
        // SKU-00020 is seeded: the first row passes validation and fails on the unique index
        $csv = "{$headers}\r\n"
            . "SKU-00020,Duplicate,dup-{$stamp},draft,{$categoryId},1500,EUR,3,0.4,false\r\n"
            . "NEW-{$stamp},After the duplicate,new-{$stamp},draft,{$categoryId},1500,EUR,3,0.4,false\r\n";
        $mapping = array_combine($fields = explode(',', $headers), $fields);

        try {
            $queued = $this->upload('/vector/r/products/import', $csv, ['mapping' => json_encode($mapping, JSON_THROW_ON_ERROR)])->assertStatus(202)->json();
            self::assertIsArray($queued);
            $job = $this->client->get("/vector/jobs/{$queued['jobId']}", headers: $this->realAdminHeaders())->assertOk()->assertJsonPath('data.status', 'done');
            $this->assertResult(['created' => 1, 'failed' => 1, 'updated' => 0], $job);

            $failed = $this->client->get("/vector/jobs/{$queued['jobId']}/download", headers: $this->realAdminHeaders())->assertOk()->body();
            self::assertStringContainsString('sku is already taken.', $failed);
            self::assertStringNotContainsString("NEW-{$stamp}", $failed, 'the row after the refused one was written');
            self::assertSame(1, (new Query($link))->table('products')->where('sku', '=', "NEW-{$stamp}")->count());
            self::assertSame(0, (new Query($link))->table('products')->where('slug', '=', "dup-{$stamp}")->count());
        } finally {
            (new Query($link))->table('products')->where('sku', '=', "NEW-{$stamp}")->delete();
        }
    }

    public function testReImportingAnExportWithUpsertByKeyUpdatesWithoutCreating(): void
    {
        $link = $this->link();
        $skus = ['SKU-00010', 'SKU-00011', 'SKU-00012'];
        $before = $this->products($skus);
        $export = $this->client->get('/vector/r/products/export', query: ['columns' => 'sku,name,priceCents,stock', 'filter' => ['sku' => ['in' => implode(',', $skus)]]], headers: $this->realAdminHeaders())
            ->assertOk()->body();

        // the admin corrects the prices in a spreadsheet and imports the file back
        $lines = explode("\r\n", trim(substr($export, 3)));
        self::assertSame('SKU,Name,Price,Stock', $lines[0]);
        $csv = $lines[0] . "\r\n" . implode("\r\n", array_map(static function (string $line): string {
            $cells = str_getcsv($line, escape: '');

            return "{$cells[0]},\"{$cells[1]}\"," . ((int) $cells[2] + 100) . ",{$cells[3]}";
        }, array_slice($lines, 1))) . "\r\n";
        $preview = $this->upload('/vector/r/products/import/preview', $csv)->assertOk()->json();
        self::assertIsArray($preview);
        self::assertSame(['SKU' => 'sku', 'Name' => 'name', 'Price' => 'priceCents', 'Stock' => 'stock'], $preview['mapping']);
        $count = (new Query($link))->table('products')->count();
        $auditBefore = $this->updateAudits($before);

        try {
            $job = $this->assertResult(['created' => 0, 'updated' => 3, 'failed' => 0], $this->import($csv, $preview['mapping'], 'upsert', 'sku'))
                ->assertJsonPath('data.hasFile', false)
                ->json();
            self::assertIsArray($job);
            $inbox = $this->client->get('/vector/notifications', headers: $this->realAdminHeaders())->assertOk()->json();
            self::assertIsArray($inbox);
            self::assertStringContainsString('0 created, 3 updated, 0 failed.', json_encode($this->notificationOf($inbox, (int) $job['data']['id']), JSON_THROW_ON_ERROR));

            self::assertSame($count, (new Query($link))->table('products')->count(), 'no row was created');
            foreach ($this->products($skus) as $sku => $row) {
                self::assertSame((int) $before[$sku]['price_cents'] + 100, (int) $row['price_cents']);
            }
            self::assertSame($auditBefore + 3, $this->updateAudits($before), 'one audit entry per updated row');
        } finally {
            foreach ($before as $row) {
                (new Query($link))->table('products')->where('id', '=', (int) $row['id'])->update(array_diff_key($row, ['id' => true, 'sku' => true]));
            }
        }
    }

    public function testUpdateByKeySendsAnUnknownKeyToTheFailedRowsAndUpsertCreatesIt(): void
    {
        $link = $this->link();
        $known = $this->products(['SKU-00020'])['SKU-00020'];
        $stamp = bin2hex(random_bytes(3));
        $categoryId = (int) (new Query($link))->table('categories')->select('id')->orderBy('id', 'ASC')->value('id');
        // an update row gives only what changes; a created row everything a create requires
        $csv = "sku,name,slug,status,category,priceCents,currency,stock,weightKg,isFeatured\r\n"
            . "SKU-00020,Renamed by import,,,,,,,,\r\n"
            . "NEW-{$stamp},Created by upsert,new-{$stamp},draft,{$categoryId},1500,EUR,3,0.4,false\r\n"
            . ",No key,,,,,,,,\r\n";
        $mapping = array_combine($headers = explode(',', 'sku,name,slug,status,category,priceCents,currency,stock,weightKg,isFeatured'), $headers);

        try {
            $update = $this->assertResult(['created' => 0, 'updated' => 1, 'failed' => 2], $this->import($csv, $mapping, 'update', 'sku'))
                ->json();
            self::assertIsArray($update);
            $failed = $this->client->get("/vector/jobs/{$update['data']['id']}/download", headers: $this->realAdminHeaders())->assertOk()->body();
            self::assertStringContainsString("NEW-{$stamp}", $failed);
            self::assertStringContainsString('No product has this sku.', $failed);
            self::assertStringContainsString('sku matches the row to a record and cannot be empty.', $failed);
            self::assertSame('Renamed by import', (new Query($link))->table('products')->where('id', '=', (int) $known['id'])->value('name'));
            self::assertSame(0, (new Query($link))->table('products')->where('sku', '=', "NEW-{$stamp}")->count());

            $this->assertResult(['created' => 1, 'updated' => 1, 'failed' => 1], $this->import($csv, $mapping, 'upsert', 'sku'));
            self::assertSame(1, (new Query($link))->table('products')->where('sku', '=', "NEW-{$stamp}")->count());
        } finally {
            (new Query($link))->table('products')->where('id', '=', (int) $known['id'])->update(['name' => $known['name']]);
            (new Query($link))->table('products')->where('sku', '=', "NEW-{$stamp}")->delete();
        }
    }

    public function testTheKeyAndTheModeAreValidatedBeforeAnythingIsQueued(): void
    {
        $csv = "id,sku,name\r\n1,SKU-00001,x\r\n";

        foreach ([
            [['sku' => 'sku', 'name' => 'name'], 'replace', 'sku', 'mode'],
            [['sku' => 'sku', 'name' => 'name'], 'update', '', 'key'],
            [['sku' => 'sku', 'name' => 'name'], 'update', 'name', 'key'], // not unique
            [['name' => 'name'], 'update', 'sku', 'key'], // not mapped
            [['sku' => 'sku', 'name' => 'name'], 'create', 'sku', 'key'], // a create matches nothing
            [['id' => 'id', 'name' => 'name'], 'create', '', 'mapping'], // the id is only ever a key
        ] as [$mapping, $mode, $key, $path]) {
            $errors = $this->upload('/vector/r/products/import', $csv, ['mapping' => json_encode($mapping, JSON_THROW_ON_ERROR), 'mode' => $mode, 'key' => $key])
                ->assertStatus(422)->json()['errors'];
            self::assertSame($path, $errors[0]['path'][0], "{$mode} by '{$key}'");
        }

        // the resource's own key matches rows too, and is not written
        $this->upload('/vector/r/products/import/preview', $csv)->assertOk()->assertJsonPath('mapping.id', 'id');
        $id = (int) $this->products(['SKU-00001'])['SKU-00001']['id'];
        $name = (string) $this->products(['SKU-00001'])['SKU-00001']['name'];

        try {
            $this->import("id,name\r\n{$id},By id\r\n", ['id' => 'id', 'name' => 'name'], 'update', 'id')->assertJsonPath('data.result.updated', 1);
            self::assertSame('By id', $this->products(['SKU-00001'])['SKU-00001']['name']);
        } finally {
            (new Query($this->link()))->table('products')->where('id', '=', $id)->update(['name' => $name]);
        }
    }

    public function testEachUpdatedRowIsAuthorizedByTheUpdatePolicy(): void
    {
        $link = $this->link();
        $archived = (new Query($link))->table('products')->select('id', 'sku', 'name')->where('status', '=', 'archived')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->first();
        $draft = $this->products(['SKU-00030'])['SKU-00030'];
        self::assertIsArray($archived);
        $csv = "sku,name\r\n{$archived['sku']},Thawed\r\nSKU-00030,Edited\r\n";

        try {
            $job = $this->assertResult(['created' => 0, 'updated' => 1, 'failed' => 1], $this->import($csv, ['sku' => 'sku', 'name' => 'name'], 'update', 'sku'))
                ->json();
            self::assertIsArray($job);
            $failed = $this->client->get("/vector/jobs/{$job['data']['id']}/download", headers: $this->realAdminHeaders())->assertOk()->body();
            self::assertStringContainsString('Archived products are frozen.', $failed);
            self::assertSame($archived['name'], (new Query($link))->table('products')->where('id', '=', (int) $archived['id'])->value('name'));
        } finally {
            (new Query($link))->table('products')->where('id', '=', (int) $draft['id'])->update(['name' => $draft['name']]);
        }
    }

    public function testAnImportThatCannotWriteIsForbiddenBeforeItIsQueued(): void
    {
        // users are never created from the admin, but they are updated: by email, which is unique
        $csv = "email,name\r\nnobody@vector.invalid,Nobody\r\n";
        $this->upload('/vector/r/users/import', $csv, ['mapping' => json_encode(['name' => 'name'], JSON_THROW_ON_ERROR)])->assertStatus(403);
        $this->upload('/vector/r/users/import', $csv, ['mapping' => json_encode(['email' => 'email', 'name' => 'name'], JSON_THROW_ON_ERROR), 'mode' => 'upsert', 'key' => 'email'])->assertStatus(202);
        $queued = $this->upload('/vector/r/users/import', $csv, ['mapping' => json_encode(['email' => 'email', 'name' => 'name'], JSON_THROW_ON_ERROR), 'mode' => 'update', 'key' => 'email'])->assertStatus(202)->json();
        self::assertIsArray($queued);
        $this->assertResult(['created' => 0, 'updated' => 0, 'failed' => 1], $this->client->get("/vector/jobs/{$queued['jobId']}", headers: $this->realAdminHeaders())->assertOk());
        self::assertSame(0, (new Query($this->link()))->table('users')->where('email', '=', 'nobody@vector.invalid')->count(), 'an upsert row is still authorized as the create it would be');
    }

    /**
     * Sets each product's tags to exactly the ones given.
     *
     * @param array<int, list<int>> $members product id => tag ids
     */
    private function setTags(array $members): void
    {
        (new Query($this->link()))->table('product_tag')->whereIn('product_id', array_keys($members))->delete();

        foreach ($members as $product => $tags) {
            foreach ($tags as $tag) {
                (new Query($this->link()))->table('product_tag')->insert(['product_id' => $product, 'tag_id' => $tag]);
            }
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<int>> product id => tag ids, ascending
     */
    private function tagsOf(array $ids): array
    {
        $tags = array_fill_keys($ids, []);

        foreach ((new Query($this->link()))->table('product_tag')->whereIn('product_id', $ids)->orderBy('tag_id', 'ASC')->get() as $row) {
            $tags[(int) $row['product_id']][] = (int) $row['tag_id'];
        }

        return $tags;
    }

    /**
     * Queues an import (the sync queue runs it) and returns its job.
     *
     * @param array<string, string> $mapping
     */
    private function import(string $csv, array $mapping, string $mode, string $key): \Kinetis\Testing\TestResponse
    {
        $queued = $this->upload('/vector/r/products/import', $csv, ['mapping' => json_encode($mapping, JSON_THROW_ON_ERROR), 'mode' => $mode, 'key' => $key])
            ->assertStatus(202)->json();
        self::assertIsArray($queued);

        return $this->client->get("/vector/jobs/{$queued['jobId']}", headers: $this->realAdminHeaders())->assertOk()->assertJsonPath('data.status', 'done');
    }

    /**
     * The job's counts, whatever order the JSON column keeps them in.
     *
     * @param array<string, int> $expected
     */
    private function assertResult(array $expected, \Kinetis\Testing\TestResponse $job): \Kinetis\Testing\TestResponse
    {
        $result = $job->json()['data']['result'] ?? null;
        self::assertIsArray($result);
        ksort($result);
        ksort($expected);
        self::assertSame($expected, $result);

        return $job;
    }

    /**
     * @param list<string> $skus
     * @return array<string, array<string, mixed>> sku => row
     */
    private function products(array $skus): array
    {
        $rows = (new Query($this->link()))->table('products')->select('id', 'sku', 'name', 'price_cents', 'updated_at', 'version')->whereIn('sku', $skus)->get();

        return array_column($rows, null, 'sku');
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function updateAudits(array $rows): int
    {
        return $this->vectorQuery()->table('vector_audit')->where('resource', '=', 'products')->where('event', '=', 'update')
            ->whereIn('record_id', array_map(static fn (array $r): string => (string) $r['id'], array_values($rows)))->count();
    }

    /**
     * A real multipart body: the framework parses the stream itself.
     *
     * @param array<string, string> $fields
     */
    private function upload(string $uri, string $csv, array $fields = []): \Kinetis\Testing\TestResponse
    {
        $body = '';

        foreach ($fields as $name => $value) {
            $body .= "--vector\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
        }

        $body .= "--vector\r\nContent-Disposition: form-data; name=\"file\"; filename=\"products.csv\"\r\nContent-Type: text/csv\r\n\r\n{$csv}\r\n--vector--\r\n";

        return $this->client->raw('POST', $uri, $body, ['Content-Type' => 'multipart/form-data; boundary=vector', ...$this->realAdminHeaders()]);
    }

    private function link(): MysqlLink
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return $link;
    }
}

/** The default policy, except that an archived product is not updated (nothing else in these tests updates one). */
final class FrozenArchivedPolicy extends ResourcePolicy
{
    /** @var (\Closure(): void)|null called on every create the policy is asked about */
    public ?\Closure $onCreate = null;

    public function create(CurrentUserInterface $user): bool|AuthorizationResponse
    {
        if ($this->onCreate !== null) {
            ($this->onCreate)();
        }

        return true;
    }

    public function update(CurrentUserInterface $user, array $record): bool|AuthorizationResponse
    {
        return ($record['status'] ?? null) === 'archived' && array_key_exists('sku', $record) ? AuthorizationResponse::deny('Archived products are frozen.') : true;
    }
}
