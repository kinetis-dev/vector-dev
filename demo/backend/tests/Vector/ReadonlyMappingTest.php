<?php

declare(strict_types=1);

namespace App\Tests\Vector;

/**
 * What the ORM writes only once, Vector never offers to change: a tax
 * rate (a readonly class) is created and deleted but has no update path
 * at all, and an order's number (a readonly property) is written by the
 * create form alone. Every way of changing them is refused before it
 * reaches the entity, never with a server error.
 */
final class ReadonlyMappingTest extends VectorTestCase
{
    private string $code = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->code = 'T-' . strtoupper(bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        $this->shop()->table('tax_rates')->where('code', '=', $this->code)->delete();
        parent::tearDown();
    }

    public function testATaxRateIsCreatedShownAndDeletedButNeverChanged(): void
    {
        $this->client->get('/vector/schema/tax-rates', headers: $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('permissions.create', true)
            ->assertJsonPath('permissions.update', false);

        $this->client->post('/vector/r/tax-rates', body: ['code' => $this->code, 'name' => 'Test rate', 'rateBasisPoints' => 1500], headers: $this->adminHeaders())
            ->assertCreated()
            ->assertJsonPath('data.code', $this->code)
            ->assertJsonPath('data.rateBasisPoints', 1500)
            ->assertJsonPath('permissions.update', false);

        $this->client->get("/vector/r/tax-rates/{$this->code}", headers: $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('permissions.update', false);

        $this->client->request('PATCH', "/vector/r/tax-rates/{$this->code}", body: ['name' => 'Changed'], headers: $this->adminHeaders())->assertStatus(403);
        // a record that does not exist is not found, before anything about changing it is said
        $this->client->request('PATCH', "/vector/r/tax-rates/{$this->code}-NONE", body: ['name' => 'Changed'], headers: $this->adminHeaders())->assertNotFound();
        $this->client->post('/vector/r/tax-rates/batch', body: ['action' => 'update', 'ids' => [$this->code], 'fields' => ['name' => 'Changed']], headers: $this->adminHeaders())->assertStatus(403);
        $this->client->post('/vector/r/tax-rates/changes', body: ['changes' => [['id' => $this->code, 'values' => ['name' => 'Changed']]]], headers: $this->adminHeaders())->assertStatus(403);

        $update = $this->mcpCall('vector_update', ['resource' => 'tax-rates', 'id' => $this->code, 'values' => ['name' => 'Changed']]);
        self::assertTrue($update['isError']);
        self::assertStringContainsString('cannot be changed once created', $update['content'][0]['text']);

        $described = $this->mcpTool('vector_describe', ['resource' => 'tax-rates']);
        self::assertFalse($described['permissions']['update']);
        self::assertSame([['create']], array_values(array_unique(array_column($described['fields'], 'writable'), SORT_REGULAR)));

        self::assertSame('Test rate', $this->shop()->table('tax_rates')->where('code', '=', $this->code)->value('name'));

        $this->client->delete("/vector/r/tax-rates/{$this->code}", headers: $this->adminHeaders())->assertStatus(204);
        self::assertSame(0, $this->shop()->table('tax_rates')->where('code', '=', $this->code)->count());
    }

    public function testAnOrderNumberIsWrittenOnCreateOnly(): void
    {
        $schema = $this->client->get('/vector/schema/orders', headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($schema);
        $number = array_values(array_filter($schema['fields'], static fn (array $field): bool => $field['name'] === 'number'))[0];
        self::assertSame(['index', 'show', 'create'], $number['views'], 'the update form leaves it out');
        self::assertTrue($schema['permissions']['update'], 'the rest of an order stays editable');

        $orderId = (int) $this->shop()->table('orders')->min('id');
        $before = $this->shop()->table('orders')->where('id', '=', $orderId)->value('number');

        $this->client->request('PATCH', "/vector/r/orders/{$orderId}", body: ['number' => 'ORD-CHANGED'], headers: $this->adminHeaders())
            ->assertValidationError('number');
        $this->client->post('/vector/r/orders/batch', body: ['action' => 'update', 'ids' => [$orderId], 'fields' => ['number' => 'ORD-CHANGED']], headers: $this->adminHeaders())
            ->assertStatus(422);

        self::assertSame($before, $this->shop()->table('orders')->where('id', '=', $orderId)->value('number'));
    }
}
