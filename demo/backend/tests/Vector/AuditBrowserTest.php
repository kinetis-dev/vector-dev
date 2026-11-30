<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Audit\AuditBrowser;
use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Auth\AllowAllPolicy;
use Kinetis\Vector\Auth\ResourcePolicy;
use Kinetis\Vector\Queues\Auth\QueueDashboardPolicyInterface;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Testing\VectorResponse;
use Kinetis\Vector\VectorResource;
use Kinetis\VectorAi\Auth\AiAccessInterface;
use Kinetis\VectorAi\Feature;

/**
 * GET /vector/audit, the demo granting it to admins (DemoAuditPolicy):
 * cursor paging, every filter, the record filter's rule, and what a
 * viewer is never shown: a resource they may not list, a record out of
 * their sight, a field they may not see, a password; the actor's name;
 * the rows of no resource behind their feature's own gate.
 */
final class AuditBrowserTest extends AuditTestCase
{
    private AuditPolicyDouble $policy;

    private ScopedTags $scoped;

    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        // tags, customers and the other resources without a policy of their own
        $this->policy = new AuditPolicyDouble();
        $app->instance(AllowAllPolicy::class, $this->policy);
        $this->scoped = new ScopedTags();
        $app->instance(ScopedTags::class, $this->scoped);

        $registry = $app->get(VectorRegistry::class);
        self::assertInstanceOf(VectorRegistry::class, $registry);
        $data = $registry->toArray();
        $data['resources']['tags']['class'] = ScopedTags::class;
        $app->instance(VectorRegistry::class, VectorRegistry::fromArray($data));

        if ($this->name() === 'testRowsOfNoResourceFollowTheirFeaturesGateClosed') {
            $app->instance(QueueDashboardPolicyInterface::class, new HiddenQueueDashboardPolicy());
            $app->instance(AiAccessInterface::class, new NoAiConfiguration());
        }
    }

    /** A record's own audit answers its latest 100 entries, and says whether older ones exist. */
    public function testARecordsAuditSaysWhetherOlderEntriesExist(): void
    {
        $tag = (string) $this->tags()[2];
        $trail = fn (): array => $this->client->get("/vector/r/tags/{$tag}/audit", headers: $this->adminHeaders())->assertOk()->json();
        $stored = $this->vectorQuery()->table('vector_audit')->where('resource', '=', 'tags')->where('record_id', '=', $tag)->count();
        self::assertLessThanOrEqual(100, $stored);

        if ($stored < 100) {
            $this->rows(100 - $stored, ['record_id' => $tag]);
        }

        $full = $trail();
        self::assertCount(100, $full['data']);
        self::assertFalse($full['hasMore'], 'exactly 100: nothing older');

        $this->row(['record_id' => $tag]);
        $more = $trail();
        self::assertCount(100, $more['data']);
        self::assertTrue($more['hasMore']);
    }

    public function testPagesAreNewestFirstAndTheCursorGoesOnWhereThePageEnded(): void
    {
        $ids = $this->rows(120);

        $first = $this->page();
        self::assertSame(array_slice($ids, 0, AuditBrowser::PER_PAGE), array_column($first['data'], 'id'));
        self::assertSame($ids[AuditBrowser::PER_PAGE - 1], $first['nextCursor']);

        // a row written meanwhile is newer than the cursor: the next page neither repeats nor skips
        $this->row();
        $second = $this->page(['cursor' => (string) $first['nextCursor']]);
        self::assertSame(array_slice($ids, 50, 50), array_column($second['data'], 'id'));

        $last = $this->page(['cursor' => (string) $second['nextCursor']]);
        self::assertSame(array_slice($ids, 100), array_column($last['data'], 'id'));
        self::assertNull($last['nextCursor'], 'nothing is left');
    }

    public function testEachFilterNarrowsThePage(): void
    {
        [$tag, $other] = $this->tags();
        $plain = $this->row(['created_at' => '2026-03-10 12:00:00.000000']);
        $created = $this->row(['event' => 'create', 'changes' => ['name' => 'New'], 'created_at' => '2026-03-11 08:00:00.000000']);
        $impersonated = $this->row(['impersonator_id' => '1', 'created_at' => '2026-03-12 23:59:59.999999']);
        $assistant = $this->row(['origin' => 'assistant', 'record_id' => (string) $other, 'created_at' => '2026-03-13 00:00:00.000000']);
        $customer = $this->row(['resource' => 'customers', 'record_id' => (string) $this->customer(), 'created_at' => '2026-03-14 00:00:00.000000']);
        $someoneElse = $this->row(['actor_id' => $this->actor . '-b']);

        self::assertSame([$customer, $assistant, $impersonated, $created, $plain], $this->ids());
        self::assertSame([$customer], $this->ids(['resource' => 'customers']));
        self::assertSame([$customer, $assistant, $impersonated, $created, $plain], $this->ids(['resource' => 'customers,tags']));
        self::assertSame([$customer, $assistant, $impersonated, $created, $plain], $this->ids(['resource' => ['customers', 'tags']]));
        self::assertSame([$created], $this->ids(['event' => 'create']));
        self::assertSame([$customer, $assistant, $impersonated, $plain], $this->ids(['event' => 'update']));
        self::assertSame([$someoneElse], $this->ids(['actor' => $this->actor . '-b']));
        self::assertSame([$impersonated], $this->ids(['impersonated' => 'true']));
        self::assertSame([$assistant], $this->ids(['origin' => 'assistant']));
        self::assertSame([$assistant], $this->ids(['resource' => 'tags', 'record' => (string) $other]));
        self::assertSame([$impersonated, $created, $plain], $this->ids(['resource' => 'tags', 'record' => (string) $tag]));

        // a date is a whole UTC day, both ends included
        self::assertSame([$impersonated, $created], $this->ids(['from' => '2026-03-11', 'to' => '2026-03-12']));
        self::assertSame([$customer, $assistant], $this->ids(['from' => '2026-03-13']));
        self::assertSame([$created, $plain], $this->ids(['to' => '2026-03-11']));
        // a moment is that instant, in its own offset
        self::assertSame([$assistant, $impersonated], $this->ids(['from' => '2026-03-13T01:59:59.999999+02:00', 'to' => '2026-03-13T00:00:00Z']));
    }

    public function testARecordNeedsExactlyOneResourceAndMalformedFiltersAreRefused(): void
    {
        $h = $this->adminHeaders();
        $get = fn (array $query): VectorResponse => new VectorResponse($this->client->get('/vector/audit', query: $query, headers: $h));
        $get(['record' => '1'])->assertInvalid('record', 'requires_one_resource');
        $get(['record' => '1', 'resource' => 'tags,customers'])->assertInvalid('record', 'requires_one_resource');
        $get(['record' => '1', 'resource' => 'tags'])->assertOk();

        foreach (['cursor' => 'abc', 'from' => '2026-02-30', 'to' => 'yesterday', 'impersonated' => 'maybe', 'resource' => 'no spaces'] as $name => $value) {
            $get([$name => $value])->assertInvalid($name, 'invalid');
        }
    }

    public function testARowOfAResourceTheViewerMayNotListIsNeverReturned(): void
    {
        $tag = $this->row();
        // users have a policy of their own, which the double leaves alone
        $user = $this->row(['resource' => 'users', 'record_id' => (string) $this->adminId()]);
        $this->policy->deny = ['viewAny' => 'yes'];

        self::assertSame([$user], $this->ids());
        // asking for it finds nothing, as asking for a resource that does not exist does
        self::assertSame([], $this->page(['resource' => 'tags'])['data']);
        self::assertSame([], $this->page(['resource' => 'tags', 'record' => (string) $this->tags()[0]])['data']);
        self::assertSame([], $this->page(['resource' => 'nonexistent'])['data']);

        $this->policy->deny = [];
        self::assertSame([$user, $tag], $this->ids());
    }

    public function testAnEntryShowsOnlyTheFieldsTheViewerSeesAndNeverAPassword(): void
    {
        $this->policy->hidden = ['color'];
        $tag = $this->row(['changes' => ['name' => ['from' => 'a', 'to' => 'b'], 'color' => ['from' => '#000000', 'to' => '#ffffff']]]);
        $admin = $this->adminId();
        $this->row(['resource' => 'users', 'record_id' => (string) $admin, 'changes' => ['name' => ['from' => 'A', 'to' => 'B'], 'passwordHash' => ['from' => 'old-hash', 'to' => 'new-hash']]]);

        [$users, $tags] = $this->page()['data'];
        self::assertSame($tag, $tags['id']);
        self::assertSame(['name'], array_keys($tags['changes']));
        self::assertSame(['name'], array_keys($users['changes']));

        // the record's own audit follows the same rule
        $trail = $this->client->get("/vector/r/users/{$admin}/audit", headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($trail);
        $own = array_values(array_filter($trail['data'], fn (array $entry): bool => $entry['actorId'] === $this->actor));
        self::assertSame(['name'], array_keys($own[0]['changes']));
        self::assertStringNotContainsString('hash', json_encode($trail, JSON_THROW_ON_ERROR));
    }

    public function testARecordOutOfSightIsDroppedAndOneThatIsGoneIsShownUnlinked(): void
    {
        [$visible, $outOfScope, $refused] = $this->tags();
        $gone = $this->row(['record_id' => '2000000001']);
        $notAKey = $this->row(['record_id' => 'not-a-number']);
        $refusedRow = $this->row(['record_id' => (string) $refused]);
        $outRow = $this->row(['record_id' => (string) $outOfScope]);
        $shown = $this->row(['record_id' => (string) $visible]);
        $this->scoped->hidden = $outOfScope;
        $this->policy->deny = ['view' => (string) $refused];

        $page = $this->page()['data'];
        self::assertSame([$shown, $notAKey, $gone], array_column($page, 'id'));
        self::assertSame([true, false, false], array_column($page, 'linked'));
        // tags override scope(): a gone record's values stay out, the rest of the entry is shown
        // assertEquals: MySQL's JSON type reorders an object's keys
        self::assertEquals([['name' => ['from' => 'Old', 'to' => 'New']], [], []], array_column($page, 'changes'));
        self::assertSame(['tags', '2000000001', 'update', $this->actor], [$page[2]['resource'], $page[2]['recordId'], $page[2]['event'], $page[2]['actorId']]);

        $this->scoped->hidden = null;
        $this->policy->deny = [];
        self::assertSame([$shown, $outRow, $refusedRow, $notAKey, $gone], $this->ids());
    }

    public function testAGoneRecordKeepsItsValuesOnlyWhereItsResourceHasNoScope(): void
    {
        $changes = ['name' => ['from' => 'Old', 'to' => 'New']];
        $scopedGone = $this->row(['record_id' => '2000000003', 'changes' => $changes]);
        $plainGone = $this->row(['resource' => 'customers', 'record_id' => '2000000004', 'changes' => $changes]);

        $entries = array_column($this->page()['data'], null, 'id');
        self::assertSame([], $entries[$scopedGone]['changes'], 'tags override scope(): the gone record may have been out of it');
        self::assertFalse($entries[$scopedGone]['linked']);
        self::assertNotNull($entries[$scopedGone]['createdAt']);
        self::assertEquals($changes, $entries[$plainGone]['changes'], 'customers have no scope(): nothing could have hidden it');
        self::assertFalse($entries[$plainGone]['linked']);

        // the MCP tool reads the same page
        $headers = [...$this->adminHeaders(), 'MCP-Protocol-Version' => '2025-06-18', 'Content-Type' => 'application/json'];
        $result = $this->call($headers, 'vector_audit', ['resource' => 'tags', 'record' => '2000000003']);
        $page = json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        self::assertSame([[]], array_column($page['data'], 'changes'));
    }

    public function testDroppedRowsAreMadeUpByFurtherReadsAndAShortPageGoesOn(): void
    {
        [$visible, $hidden] = $this->tags();
        $this->scoped->hidden = $hidden;

        // ten in sight, then fifty out of it: the second read fills the page
        $kept = $this->rows(10, ['record_id' => (string) $visible]);
        $older = $this->rows(50, ['record_id' => (string) $hidden]);
        $page = $this->page();
        self::assertSame($kept, array_column($page['data'], 'id'));
        self::assertNull($page['nextCursor']);

        // more out of sight than the extra reads cover: a short page, and the cursor goes on past what was read
        $this->rows(AuditBrowser::PER_PAGE * (AuditBrowser::EXTRA_FETCHES + 1) - 50, ['record_id' => (string) $hidden]);
        $short = $this->page();
        self::assertSame([], $short['data']);
        self::assertSame($older[49], $short['nextCursor'], 'the last row the four reads went through');
        self::assertSame($kept, array_column($this->page(['cursor' => (string) $short['nextCursor']])['data'], 'id'));
    }

    public function testTheActorAndTheImpersonatorAreNamed(): void
    {
        $admin = $this->adminId();
        $name = (string) $this->shop()->table('users')->select('name')->where('id', '=', $admin)->value('name');
        $named = $this->row(['actor_id' => (string) $admin, 'impersonator_id' => (string) $admin, 'origin' => $this->origin]);
        $unknown = $this->row(['impersonator_id' => '2000000002']);

        $entries = array_column($this->page(['actor' => (string) $admin, 'origin' => $this->origin])['data'], null, 'id');
        self::assertSame([$name, $name], [$entries[$named]['actorName'], $entries[$named]['impersonatorName']]);

        // no such user: no name, and the id is still there to show
        $entry = $this->page()['data'][0];
        self::assertSame($unknown, $entry['id']);
        self::assertSame([$this->actor, null, '2000000002', null], [$entry['actorId'], $entry['actorName'], $entry['impersonatorId'], $entry['impersonatorName']]);
    }

    public function testRowsOfNoResourceFollowTheirFeaturesGate(): void
    {
        $queues = $this->row(['resource' => 'vector-queues', 'record_id' => 'qa-mail', 'event' => 'clear', 'changes' => ['count' => 3]]);
        $keys = $this->row(['resource' => 'vector-ai:credentials', 'record_id' => 'openai', 'event' => 'set', 'changes' => []]);
        $this->row(['resource' => 'something-else', 'record_id' => 'x']);

        $page = $this->page()['data'];
        self::assertSame([$keys, $queues], array_column($page, 'id'));
        self::assertSame([false, false], array_column($page, 'linked'));
        self::assertSame(['count' => 3], $page[1]['changes']);
        self::assertSame([$queues], $this->ids(['resource' => 'vector-queues']));
        self::assertSame([], $this->page(['resource' => 'something-else'])['data']);
    }

    public function testRowsOfNoResourceFollowTheirFeaturesGateClosed(): void
    {
        $this->row(['resource' => 'vector-queues', 'record_id' => 'qa-mail', 'event' => 'clear']);
        $this->row(['resource' => 'vector-ai:credentials', 'record_id' => 'openai', 'event' => 'set', 'changes' => []]);
        $tag = $this->row();

        self::assertSame([$tag], $this->ids());
        self::assertSame([], $this->page(['resource' => 'vector-queues,vector-ai:credentials'])['data']);
    }

    public function testTheSchemaOffersTheAuditAndTheMcpToolAnswersTheSamePage(): void
    {
        $this->client->get('/vector/schema', headers: $this->adminHeaders())->assertOk()->assertJsonPath('capabilities.audit', true);

        $this->policy->hidden = ['color'];
        [$visible, $hidden] = $this->tags();
        $this->scoped->hidden = $hidden;
        $this->row(['record_id' => (string) $hidden]);
        $shown = $this->row(['record_id' => (string) $visible, 'changes' => ['name' => ['from' => 'a', 'to' => 'b'], 'color' => ['from' => '#000000', 'to' => '#ffffff']]]);

        $headers = [...$this->adminHeaders(), 'MCP-Protocol-Version' => '2025-06-18', 'Content-Type' => 'application/json'];
        $result = $this->call($headers, 'vector_audit', ['actor' => $this->actor, 'resource' => 'tags', 'limit' => 10]);
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');
        $page = json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        self::assertSame($this->page(['resource' => 'tags']), $page);
        self::assertSame([$shown], array_column($page['data'], 'id'));
        self::assertSame(['name'], array_keys($page['data'][0]['changes']));

        $invalid = $this->call($headers, 'vector_audit', ['record' => '1']);
        self::assertTrue($invalid['isError']);
        self::assertStringContainsString('requires_one_resource', $invalid['content'][0]['text']);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(array $headers, string $tool, array $arguments): array
    {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]], JSON_THROW_ON_ERROR);
        $response = $this->client->raw('POST', '/mcp', $body, $headers)->assertOk()->json();
        self::assertIsArray($response);
        self::assertArrayHasKey('result', $response, json_encode($response, JSON_THROW_ON_ERROR));

        return $response['result'];
    }

    private function customer(): int
    {
        return (int) $this->shop()->table('customers')->select('id')->orderBy('id', 'ASC')->value('id');
    }

    private function adminId(): int
    {
        return (int) $this->shop()->table('users')->select('id')->where('email', '=', 'admin@vector.local')->value('id');
    }
}

/** Tags, with one of them out of the scope when a test names it. */
final class ScopedTags extends VectorResource
{
    public ?int $hidden = null;

    public function fields(): array
    {
        return [];
    }

    public function scope(Query $query, CurrentUserInterface $user): Query
    {
        return $this->hidden === null ? $query : $query->where('id', '!=', $this->hidden);
    }
}

/** The default policy, refusing what a test names: `viewAny`, `view` of a record id, and the fields it hides. */
final class AuditPolicyDouble extends ResourcePolicy
{
    /** @var array<string, string> */
    public array $deny = [];

    /** @var list<string> */
    public array $hidden = [];

    public function viewAny(CurrentUserInterface $user): bool
    {
        return !isset($this->deny['viewAny']);
    }

    public function view(CurrentUserInterface $user, array $record): bool
    {
        return !isset($this->deny['view']) || (string) ($record['id'] ?? '') !== $this->deny['view'];
    }

    public function viewField(CurrentUserInterface $user, string $field): bool
    {
        return !in_array($field, $this->hidden, true);
    }
}

/** A queue dashboard nobody may see. */
final readonly class HiddenQueueDashboardPolicy implements QueueDashboardPolicyInterface
{
    public function view(ActorContext $actor): bool
    {
        return false;
    }

    public function retry(ActorContext $actor): bool
    {
        return false;
    }

    public function forget(ActorContext $actor): bool
    {
        return false;
    }

    public function prune(ActorContext $actor): bool
    {
        return false;
    }

    public function clear(ActorContext $actor, string $queue): bool
    {
        return false;
    }
}

/** AI nobody may configure. */
final readonly class NoAiConfiguration implements AiAccessInterface
{
    public function canUse(CurrentUserInterface $user, Feature $feature): bool
    {
        return true;
    }

    public function canConfigure(CurrentUserInterface $user): bool
    {
        return false;
    }
}
