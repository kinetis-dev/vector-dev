<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Http\Middleware\IdempotencyMiddleware;
use Kinetis\Vector\Http\Idempotency;

/**
 * VECTOR_IDEMPOTENCY=false: the create, action, batch and import routes
 * run no idempotency handling. A key, well formed or not, reaches the
 * controller as any other header does, and a create retried with its key
 * runs again.
 */
final class IdempotencyDisabledTest extends VectorTestCase
{
    /** @var list<string> */
    private array $names = [];

    /** @return array<string, string> */
    protected function configOverrides(): array
    {
        return [...parent::configOverrides(), 'VECTOR_IDEMPOTENCY' => 'false'];
    }

    protected function tearDown(): void
    {
        if ($this->names !== []) {
            $this->shop()->table('tags')->whereIn('name', $this->names)->delete();
        }

        parent::tearDown();
    }

    public function testTheFlagIsReadAtBoot(): void
    {
        $idempotency = $this->app->get(Idempotency::class);
        self::assertInstanceOf(Idempotency::class, $idempotency);
        self::assertFalse($idempotency->enabled());
    }

    public function testARetriedCreateRunsAgain(): void
    {
        $name = 'idem-off-' . bin2hex(random_bytes(5));
        $this->names[] = $name;
        $headers = [...$this->adminHeaders(), IdempotencyMiddleware::HEADER => '"' . bin2hex(random_bytes(16)) . '"'];

        $created = $this->client->post('/vector/r/tags', body: ['name' => $name, 'color' => '#336699'], headers: $headers)->assertCreated();
        self::assertFalse($created->hasHeader(IdempotencyMiddleware::REPLAYED_HEADER));

        $this->client->post('/vector/r/tags', body: ['name' => $name, 'color' => '#336699'], headers: $headers)->assertValidationError('name');
        self::assertSame(1, $this->shop()->table('tags')->where('name', '=', $name)->count());
    }

    public function testAMalformedKeyReachesTheController(): void
    {
        $headers = [...$this->adminHeaders(), IdempotencyMiddleware::HEADER => 'unquoted'];

        // each route answers the empty body as its controller does, never the middleware's 400
        $this->client->post('/vector/r/tags', body: [], headers: $headers)->assertValidationError('name');
        $this->client->post('/vector/r/products/actions/publish-products', body: [], headers: $headers)->assertStatus(422);
        $this->client->post('/vector/r/tags/batch', body: [], headers: $headers)->assertStatus(422);
        $this->client->post('/vector/r/tags/import', body: [], headers: $headers)->assertStatus(422);
    }
}
