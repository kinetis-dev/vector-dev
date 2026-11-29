<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use App\Auth\DemoActor;
use Kinetis\Container\RequestScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\QueryBuilder\Query;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Vector\Audit\AuditBrowser;
use Kinetis\Vector\Audit\AuditFilter;
use Kinetis\Vector\Store\AuditStore;
use Kinetis\Neuron\McpTools;
use Kinetis\VectorAi\Assistant\Assistant;
use Kinetis\VectorAi\Assistant\GovernedTool;
use Kinetis\VectorAi\Assistant\ProposingTool;
use Kinetis\VectorAi\Assistant\ToolBudget;
use Kinetis\VectorAi\Governance\ModelBoundary;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolOutput;

/**
 * `vector_audit` as the assistant may call it: one of its read tools,
 * never a write; clamped and budgeted like the others; refused for a
 * resource kept from the model; and what comes back holds only entries of
 * resources the model may be told of, each cut to the fields it may be
 * sent (from and to alike), never a password, never a feature's own rows.
 */
final class AuditToolGovernanceTest extends AiTestCase
{
    private ?RequestScope $scope = null;

    #[\Override]
    protected function tearDown(): void
    {
        $this->scope?->dispose();
        parent::tearDown();
    }

    public function testTheAuditIsOneOfTheAssistantsReadToolsAndNeverAWrite(): void
    {
        self::assertContains('vector_audit', Assistant::TOOLS);
        self::assertNotContains('vector_audit', ProposingTool::TOOLS);
        self::assertStringContainsString('vector_audit', Assistant::INSTRUCTIONS);
    }

    public function testACallIsClampedBudgetedAndRefusedForAResourceKeptFromTheModel(): void
    {
        $budget = new ToolBudget(3);
        $inner = new AuditRecordingTool('vector_audit', ['data' => [], 'nextCursor' => null]);
        $tool = new GovernedTool($inner, $this->boundary(), $budget);

        $tool->setInputs(['resource' => 'products', 'limit' => 50]);
        $tool->execute();
        self::assertSame(['resource' => 'products', 'limit' => GovernedTool::MAX_PER_PAGE], $inner->received);

        // across resources, no page size: the most a page may carry
        $tool->setInputs(['actor' => '1']);
        $tool->execute();
        self::assertSame(['actor' => '1', 'limit' => GovernedTool::MAX_PER_PAGE], $inner->received);

        $inner->received = null;
        $tool->setInputs(['resource' => 'profiles', 'record' => '1']);
        $tool->execute();
        self::assertNull($inner->received, 'a resource kept from the model reached the tool');
        self::assertEquals(ToolOutput::error(ModelBoundary::UNAVAILABLE), $tool->getResult());

        $tool->setInputs(['resource' => 'products']);
        $tool->execute();
        self::assertNull($inner->received);
        self::assertEquals(ToolOutput::error(GovernedTool::EXHAUSTED), $tool->getResult());
    }

    public function testTheAnswerKeepsOnlyWhatTheModelMayBeSent(): void
    {
        $entry = static fn (string $resource, string $event, array $changes): array => [
            'id' => 7, 'resource' => $resource, 'recordId' => '1', 'event' => $event, 'changes' => $changes,
            'actorId' => '1', 'actorName' => 'Ada Actor', 'impersonatorId' => '2', 'impersonatorName' => 'Ivy Impersonator',
            'origin' => null, 'createdAt' => '2026-11-29T10:00:00.000Z', 'linked' => true, 'unexpected' => 'x',
        ];
        $page = ['data' => [
            $entry('users', 'update', [
                'name' => ['from' => 'Ada', 'to' => str_repeat('a', ModelBoundary::MAX_STRING + 5)],
                'email' => ['from' => 'ada@example.com', 'to' => 'ada@example.org'],
                'passwordHash' => ['from' => 'old-hash', 'to' => 'new-hash'],
            ]),
            $entry('users', 'create', ['name' => 'Bea', 'email' => 'bea@example.com']),
            $entry('profiles', 'update', ['name' => ['from' => 'A', 'to' => 'B']]),
            $entry('vector-queues', 'clear', ['count' => 3]),
            $entry('vector-ai:credentials', 'set', []),
        ], 'nextCursor' => 7];

        $sent = $this->boundary()->toolResult('vector_audit', [], $page);
        self::assertIsArray($sent);

        self::assertSame(3, $sent['omittedEntries'], 'profiles is kept from the model, and the feature rows belong to no resource');
        self::assertSame(7, $sent['nextCursor']);
        self::assertCount(2, $sent['data']);
        [$update, $create] = $sent['data'];
        self::assertSame(['id', 'resource', 'recordId', 'event', 'actorId', 'impersonatorId', 'origin', 'createdAt', 'linked', 'changes'], array_keys($update));
        self::assertSame(['1', '2'], [$update['actorId'], $update['impersonatorId']]);
        self::assertSame(['name'], array_keys($update['changes']));
        self::assertSame('Ada', $update['changes']['name']['from']);
        self::assertStringEndsWith(ModelBoundary::TRUNCATED, $update['changes']['name']['to']);
        self::assertSame(['name' => 'Bea'], $create['changes']);

        $text = json_encode($sent, JSON_THROW_ON_ERROR);

        foreach (['example.', 'hash', 'count', 'Actor', 'Impersonator'] as $kept) {
            self::assertStringNotContainsString($kept, $text);
        }
    }

    public function testARelationValueReadBackFromTheStoreReachesTheModelAsItsId(): void
    {
        $product = (int) $this->shop()->table('products')->select('id')->orderBy('id', 'ASC')->value('id');
        $actor = self::ACTOR_PREFIX . '77';
        $store = $this->app->get(AuditStore::class);
        self::assertInstanceOf(AuditStore::class, $store);
        // a create records the whole value, an update its from and to: both read back as stdClass
        $store->record('products', [(string) $product], 'create', ['category' => ['id' => 3, 'label' => 'Three']], $actor, null);
        $store->record('products', [(string) $product], 'update', ['category' => ['from' => ['id' => 3, 'label' => 'Three'], 'to' => ['id' => 4, 'label' => 'Four']]], $actor, null);

        try {
            $this->boundary();
            self::assertNotNull($this->scope);
            $browser = $this->scope->get(AuditBrowser::class);
            self::assertInstanceOf(AuditBrowser::class, $browser);
            $page = $browser->page(AuditFilter::fromArray(['resource' => 'products', 'record' => (string) $product, 'actor' => $actor]));

            $sent = $this->boundary()->toolResult('vector_audit', [], $page);
            self::assertIsArray($sent);
            [$update, $create] = $sent['data'];
            self::assertSame([3, 4], [$update['changes']['category']['from']['id'] ?? null, $update['changes']['category']['to']['id'] ?? null]);
            self::assertSame(3, $create['changes']['category']['id'] ?? null);

            // and through the assistant's own tool, end to end (its answer crosses JSON before the boundary reads it)
            $tools = $this->scope->get(McpTools::class);
            self::assertInstanceOf(McpTools::class, $tools);
            $tool = new GovernedTool($tools->select('vector_audit')[0], $this->boundary(), new ToolBudget(1));
            $tool->setInputs(['resource' => 'products', 'record' => (string) $product, 'actor' => $actor]);
            $tool->execute();
            $result = $tool->getResult();
            self::assertIsString($result);
            $told = json_decode(substr($result, strlen(GovernedTool::PREAMBLE) + 1), true, 32, JSON_THROW_ON_ERROR);
            self::assertIsArray($told);
            self::assertSame(4, $told['data'][0]['changes']['category']['to']['id'] ?? null);
            self::assertSame(3, $told['data'][1]['changes']['category']['id'] ?? null);
        } finally {
            $this->vectorQuery()->table('vector_audit')->where('actor_id', '=', $actor)->delete();
        }
    }

    private function shop(): Query
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return new Query($link);
    }

    private function boundary(): ModelBoundary
    {
        $this->scope ??= $this->app->createRequestScope();
        $this->scope->instance(CurrentUserInterface::class, new DemoActor(1, 'Admin', true));
        $boundary = $this->scope->get(ModelBoundary::class);
        self::assertInstanceOf(ModelBoundary::class, $boundary);

        return $boundary;
    }
}

/** A tool that records the arguments it ran with and answers $answer as JSON. */
final class AuditRecordingTool extends Tool
{
    /** @var array<array-key, mixed>|null */
    public ?array $received = null;

    /** @param array<array-key, mixed> $answer */
    public function __construct(string $name, private readonly array $answer)
    {
        $this->name = $name;
    }

    #[\Override]
    public function execute(): void
    {
        $this->received = $this->inputs;
        $this->setResult(json_encode($this->answer, JSON_THROW_ON_ERROR));
    }
}
