<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use App\Tests\Vector\VectorTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\VectorAi\Usage\UsageClock;
use NeuronAI\Chat\Messages\ToolResultMessage;
use NeuronAI\Testing\RequestRecord;
use NeuronAI\Tools\ToolOutput;

/**
 * The demo with kinetis/vector-ai configured as a test needs it: the
 * VECTOR_AI_* values aiConfig() gives on top of the demo's own, which
 * configure no provider. Rows a test leaves in vector_ai_credentials,
 * vector_ai_usage, vector_audit and vector_action_events for its own
 * providers and actors are removed after it. The usage ledger's clock
 * stands at USED_AT, noon UTC, so a run that crosses midnight cannot
 * move a budget's day. The demo's actors have
 * integer ids, so a test that calls an AI endpoint signs in as one of
 * its own (aiHeaders()), in a range no seeded user reaches.
 */
abstract class AiTestCase extends VectorTestCase
{
    /** A VECTOR_AI_KEY for the tests: 32 bytes, fixed so a sealed row opens on the next request. */
    protected const string KEY = 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    /** The ids of the tests' own actors start with this; none is a seeded user. */
    protected const string ACTOR_PREFIX = '9902';

    /** The time the usage ledger's clock stands at, as a usage row stores it. */
    protected const string USED_AT = '2026-06-15 12:00:00.000000';

    /**
     * An admin of the tests' own: `9902<n>`.
     *
     * @return array<string, string>
     */
    protected function aiHeaders(int $n = 1): array
    {
        return ['Authorization' => 'Bearer ' . $this->issue(self::ACTOR_PREFIX . str_pad((string) $n, 2, '0', STR_PAD_LEFT), true)];
    }

    /** @return array<string, string> */
    protected function aiConfig(): array
    {
        return [];
    }

    #[\Override]
    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $app->instance(UsageClock::class, new UsageClock(static fn (): DateTimeImmutable => new DateTimeImmutable(self::USED_AT, new DateTimeZone('UTC'))));
    }

    /** @return array<string, string> */
    #[\Override]
    protected function configOverrides(): array
    {
        return [...parent::configOverrides(), ...$this->aiConfig()];
    }

    /** @return list<array<string, mixed>> the usage rows of actor `9902<n>`, oldest first */
    protected function usageRows(int $actor): array
    {
        return $this->vectorQuery()->table('vector_ai_usage')->where('actor_id', '=', self::ACTOR_PREFIX . str_pad((string) $actor, 2, '0', STR_PAD_LEFT))->orderBy('id', 'ASC')->get();
    }

    /** A query on the demo's shop database. */
    protected function shop(): Query
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return new Query($link);
    }

    /** @return list<string> the error texts of the tool results a recorded call carried */
    protected static function toolErrors(RequestRecord $call): array
    {
        $errors = [];

        foreach ($call->messages as $message) {
            if ($message instanceof ToolResultMessage) {
                foreach ($message->getToolCalls() as $tool) {
                    $result = $tool->getResult();

                    if ($result instanceof ToolOutput && $result->isError()) {
                        $errors[] = $result->getText();
                    }
                }
            }
        }

        return $errors;
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->vectorQuery()->table('vector_ai_credentials')->where('provider', 'LIKE', 'test-%')->delete();
        $this->vectorQuery()->table('vector_ai_usage')->where('actor_id', 'LIKE', 'test-%')->delete();
        $this->vectorQuery()->table('vector_ai_usage')->where('actor_id', 'LIKE', self::ACTOR_PREFIX . '%')->delete();
        $this->vectorQuery()->table('vector_audit')->where('resource', '=', \Kinetis\VectorAi\Http\CredentialsController::AUDIT_RESOURCE)->where('record_id', 'LIKE', 'test-%')->delete();
        $this->vectorQuery()->table('vector_audit')->where('actor_id', 'LIKE', self::ACTOR_PREFIX . '%')->delete();
        $this->vectorQuery()->table('vector_action_events')->where('actor_id', 'LIKE', self::ACTOR_PREFIX . '%')->delete();
        parent::tearDown();
    }
}
