<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Container\AppScope;
use Kinetis\Http\Middleware\IdempotencyMiddleware;
use Kinetis\SimpleCache\NullSimpleCache;
use Kinetis\Testing\TestApplication;
use Kinetis\Testing\TestResponse;
use Kinetis\Vector\Http\Idempotency;
use Psr\SimpleCache\CacheInterface;

/**
 * VECTOR_IDEMPOTENCY=true, over the demo's Redis cache: a create retried
 * with its key and body answers what the first attempt answered and
 * writes one row; the key sent with another body is refused; a request
 * without a key runs its handler; and the action, batch and import
 * routes answer a malformed key the way the framework's middleware does.
 * Every key is new to the cache, so nothing a previous run stored is
 * replayed.
 */
final class IdempotencyTest extends VectorTestCase
{
    /** @var list<string> the tag names this test created, removed in tearDown() */
    private array $names = [];

    /** @return array<string, string> */
    protected function configOverrides(): array
    {
        return [...parent::configOverrides(), 'VECTOR_IDEMPOTENCY' => 'true'];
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
        self::assertTrue($idempotency->enabled());
    }

    public function testARetriedCreateAnswersTheStoredResponseAndCreatesOneRow(): void
    {
        $key = self::key();
        $body = $this->tag();

        $first = $this->create($body, $key)->assertCreated();
        self::assertFalse($first->hasHeader(IdempotencyMiddleware::REPLAYED_HEADER));

        $retry = $this->create($body, $key)->assertCreated()->assertHeader(IdempotencyMiddleware::REPLAYED_HEADER, 'true');

        self::assertSame($first->json(), $retry->json());
        self::assertSame(1, $this->rows($body['name']));
    }

    public function testTheSameKeyWithAnotherBodyIsRefused(): void
    {
        $key = self::key();
        $body = $this->tag();
        $this->create($body, $key)->assertCreated();

        $other = $this->tag();
        $refused = $this->create($other, $key)->assertStatus(422)->assertJsonPath('type', IdempotencyMiddleware::KEY_REUSED_TYPE);

        self::assertSame('application/problem+json', $refused->getHeaderLine('Content-Type'));
        self::assertSame(1, $this->rows($body['name']));
        self::assertSame(0, $this->rows($other['name']));
    }

    public function testARequestWithoutAKeyRunsTheHandler(): void
    {
        $body = $this->tag();

        $created = $this->client->post('/vector/r/tags', body: $body, headers: $this->adminHeaders())->assertCreated();
        self::assertFalse($created->hasHeader(IdempotencyMiddleware::REPLAYED_HEADER));

        // the same body again runs the handler again, which refuses the duplicate name
        $this->client->post('/vector/r/tags', body: $body, headers: $this->adminHeaders())->assertValidationError('name');
        self::assertSame(1, $this->rows($body['name']));
    }

    public function testEveryRouteARetryMustNotRepeatRunsTheMiddleware(): void
    {
        $headers = [...$this->adminHeaders(), IdempotencyMiddleware::HEADER => 'unquoted'];

        foreach (['/vector/r/tags', '/vector/r/products/actions/publish-products', '/vector/r/tags/batch', '/vector/r/tags/import'] as $path) {
            $this->client->post($path, body: [], headers: $headers)->assertStatus(400)
                ->assertJsonPath('detail', 'The Idempotency-Key header must be one Structured Field string of 1 to 255 characters.');
        }

        // the routes a retry may repeat are left alone
        $this->client->post('/vector/r/tags/changes', body: ['changes' => []], headers: $headers)->assertStatus(422);
    }

    public function testACacheThatCannotClaimAKeyAtomicallyStopsTheBoot(): void
    {
        try {
            TestApplication::boot($this->projectRoot(), $this->configOverrides(), static function (AppScope $app): void {
                $app->instance(CacheInterface::class, new NullSimpleCache());
            })->dispose();
            self::fail('The boot did not refuse a cache without an atomic add.');
        } catch (\LogicException $e) {
            self::assertStringStartsWith('VECTOR_IDEMPOTENCY is on, but the application\'s cache (' . NullSimpleCache::class . ') cannot claim a key atomically', $e->getMessage());
        }
    }

    public function testASettingBelowOneStopsTheBoot(): void
    {
        foreach (['IDEMPOTENCY_TTL_SECONDS', 'IDEMPOTENCY_LOCK_SECONDS', 'IDEMPOTENCY_MAX_RESPONSE_BYTES'] as $key) {
            try {
                TestApplication::boot($this->projectRoot(), [...$this->configOverrides(), $key => '0'])->dispose();
                self::fail("The boot did not refuse {$key}=0.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame("VECTOR_IDEMPOTENCY is on, but {$key} must be a positive integer, got 0.", $e->getMessage());
            }
        }
    }

    /** @param array<string, string> $body */
    private function create(array $body, string $key): TestResponse
    {
        return $this->client->post('/vector/r/tags', body: $body, headers: [...$this->adminHeaders(), IdempotencyMiddleware::HEADER => "\"{$key}\""]);
    }

    /** @return array{name: string, color: string} a tag no other test or run uses */
    private function tag(): array
    {
        $name = 'idem-' . bin2hex(random_bytes(5));
        $this->names[] = $name;

        return ['name' => $name, 'color' => '#336699'];
    }

    private function rows(string $name): int
    {
        return $this->shop()->table('tags')->where('name', '=', $name)->count();
    }

    private static function key(): string
    {
        return bin2hex(random_bytes(16));
    }
}
