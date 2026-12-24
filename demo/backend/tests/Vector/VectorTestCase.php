<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\AuthJwt\JwtIssuer;
use Kinetis\Cache\DiscoveryContext;
use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\DatabaseBridge\OrmMetadata;
use Kinetis\Orm\EntityManager;
use Kinetis\Orm\Metadata\MetadataRegistry;
use Kinetis\Orm\OrmFactoryRegistry;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\Queue\QueueInterface;
use Kinetis\Queue\SyncQueue;
use Kinetis\Testing\ApplicationTestCase;
use Kinetis\Testing\TestApplication;
use Kinetis\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Before;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Boots the demo application against its seeded MySQL. Tokens are
 * issued directly, so no test depends on the login endpoint, and the
 * statement counter reads MySQL's own session status on the one PDO
 * connection the test application holds.
 *
 * The demo is a live database a person may be using meanwhile, so every
 * test leaves it as it found it. What a test writes through Vector's own
 * tables is taken away after it: setUp() notes the highest id in
 * vector_jobs, vector_notifications, vector_audit and
 * vector_action_events, and tearDown() deletes every row above it, the
 * jobs the SyncQueue double ran (with their files), their notifications,
 * the audit entries and the action log the requests left. A row a person
 * adds in the browser during a test goes with them. A settings group a
 * test changes is set aside first (setSettingsAside()) and put back as
 * it was stored.
 */
abstract class VectorTestCase extends ApplicationTestCase
{
    protected function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Boots as ApplicationTestCase does, with a silent logger bound first.
     * The suite takes failure paths on purpose, and the framework's
     * default logger would print each of them to stderr. It is bound here
     * rather than in registerTestDoubles(), which many tests replace
     * whole; a test that asserts on log output binds its own logger there,
     * which wins.
     */
    #[Before]
    #[\Override]
    protected function bootApplication(): void
    {
        $this->application = TestApplication::boot($this->projectRoot(), $this->configOverrides(), function (AppScope $app, Config $config): void {
            $app->instance(LoggerInterface::class, new NullLogger());
            $this->registerTestDoubles($app, $config);
        });
        $this->client = $this->application->client();
        $this->app = $this->application->app;
    }

    /**
     * The suite runs as root in the container while the server runs as
     * the kinetis user, and the file session store keeps its directory at 0700:
     * whichever creates the directory first locks the other out. So the
     * tests keep sessions in a directory of their own.
     *
     * @return array<string, string>
     */
    protected function configOverrides(): array
    {
        $overrides = [
            'SESSION_FILES_DIR' => sys_get_temp_dir() . '/kinetis-sessions-tests',
            // uploads written by the suite (as root) stay out of the volume the server writes as kinetis
            'FILESYSTEM_ROOT' => sys_get_temp_dir() . '/vector-storage-tests',
            // Jobs run inline through the SyncQueue double below, on the
            // application's queue, as in the demo; VectorQueueTest covers
            // a named queue connection.
            'VECTOR_QUEUE_CONNECTION' => '',
        ];

        // The suite runs once per place Vector's tables can live:
        // VECTOR_TEST_DB_CONNECTION=default puts them back on the MySQL
        // default connection, whatever backend/.env says.
        $connection = getenv('VECTOR_TEST_DB_CONNECTION');

        if (is_string($connection) && $connection !== '') {
            $overrides['VECTOR_DB_CONNECTION'] = $connection;
        }

        return $overrides;
    }

    /** The subject of headersIn()'s viewer: an admin no seeded user is. */
    private const string VIEWER = '990001';

    private bool $viewerChose = false;

    /** The tables whose rows above the highest id setUp() saw tearDown() deletes. */
    private const array WRITTEN = ['vector_jobs', 'vector_notifications', 'vector_audit', 'vector_action_events'];

    /** @var array<string, int> each WRITTEN table's highest id when the test started */
    private array $highestIds = [];

    /** @var array<string, list<array<string, mixed>>> each settings group set aside, as stored, by name */
    private array $asideSettings = [];

    /** @var list<array<string, mixed>> the seeded admin's language, set aside while a test runs */
    private array $asideLanguage = [];

    /** The support database's manager support() opened, closed in tearDown(). */
    private ?EntityManager $supportManager = null;

    /**
     * The demo is a live database that a person may be using in a browser
     * meanwhile: the Languages settings are global, and the seeded admin
     * (user 1, as adminHeaders() signs in) may have chosen a language.
     * Every test starts from the stock defaults (all languages on,
     * English, no choice) and what was there is put back afterwards.
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::WRITTEN as $table) {
            $this->highestIds[$table] = (int) $this->vectorQuery()->table($table)->max('id');
        }

        $this->setSettingsAside('languages');
        $this->asideLanguage = $this->vectorQuery()->table('vector_preferences')->where('owner_id', '=', '1')->where('key', '=', 'locale')->get();
        $this->vectorQuery()->table('vector_preferences')->where('owner_id', '=', '1')->where('key', '=', 'locale')->delete();
    }

    /**
     * Sets a settings group aside, as stored, until tearDown() puts it
     * back, so the test starts from the group's defaults and whatever it
     * saves is undone.
     */
    protected function setSettingsAside(string $group): void
    {
        $this->asideSettings[$group] ??= $this->vectorQuery()->table('vector_settings')->where('group', '=', $group)->get();
        $this->vectorQuery()->table('vector_settings')->where('group', '=', $group)->delete();
    }

    /** The default connection's link, where the demo's shop tables live. */
    protected function link(): MysqlLink
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return $link;
    }

    /** A builder on the demo's shop tables, on the default connection. */
    protected function shop(): Query
    {
        return new Query($this->link());
    }

    /** A builder on the support database (PostgreSQL), through a manager this test opens and tearDown() closes. */
    protected function support(): Query
    {
        if ($this->supportManager === null) {
            $factories = $this->app->get(OrmFactoryRegistry::class);
            self::assertInstanceOf(OrmFactoryRegistry::class, $factories);
            $this->supportManager = $factories->factory('support')->open();
        }

        return $this->supportManager->builder();
    }

    /**
     * A JSON-RPC request to the MCP endpoint, with the protocol's headers,
     * as the seeded admin unless $auth names other headers (`[]` sends
     * none).
     *
     * @param array<string, mixed> $params
     * @param array<string, string>|null $auth
     */
    protected function mcpRequest(string $method, array $params = [], ?array $auth = null): TestResponse
    {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, ...($params === [] ? [] : ['params' => $params])], JSON_THROW_ON_ERROR);

        return $this->client->raw('POST', '/mcp', $body, [...($auth ?? $this->adminHeaders()), 'MCP-Protocol-Version' => '2025-06-18', 'Content-Type' => 'application/json']);
    }

    /**
     * An MCP tool call's result, a refusal (`isError`) included.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, string>|null $auth as mcpRequest() takes it
     * @return array<string, mixed>
     */
    protected function mcpCall(string $tool, array $arguments, ?array $auth = null): array
    {
        $response = $this->mcpRequest('tools/call', ['name' => $tool, 'arguments' => (object) $arguments], $auth)->assertOk()->json();
        self::assertIsArray($response);
        self::assertArrayHasKey('result', $response, json_encode($response, JSON_THROW_ON_ERROR));
        self::assertIsArray($response['result']);

        return $response['result'];
    }

    /**
     * A successful MCP tool call's answer, decoded; fails when the tool
     * reports an error.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, string>|null $auth as mcpRequest() takes it
     * @return array<string, mixed>
     */
    protected function mcpTool(string $tool, array $arguments, ?array $auth = null): array
    {
        $result = $this->mcpCall($tool, $arguments, $auth);
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');
        $decoded = json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /** The demo's entity metadata as the application compiles it, for a resource compiled outside the registry. */
    protected static function compiledMetadata(): MetadataRegistry
    {
        return MetadataRegistry::fromArray(new DiscoveryContext(dirname(__DIR__, 2))->compiled(OrmMetadata::class));
    }

    /** A builder on the connection Vector's own tables live on. */
    protected function vectorQuery(): Query
    {
        $database = $this->app->get(\Kinetis\Vector\Database\VectorDatabase::class);
        self::assertInstanceOf(\Kinetis\Vector\Database\VectorDatabase::class, $database);

        return $database->query();
    }

    /** Jobs run inline, on a fresh scope per push, so a test observes their outcome synchronously. */
    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        $app->instance(QueueInterface::class, new SyncQueue($app));
    }

    /** @return array<string, string> */
    protected function adminHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->issue('1', true)];
    }

    /** @return array<string, string> */
    protected function editorHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->issue('2', false)];
    }

    /**
     * A token for the seeded admin's real id, for what must resolve the
     * user from the table: jobs, impersonation.
     *
     * @return array<string, string>
     */
    protected function realAdminHeaders(): array
    {
        $row = $this->shop()->table('users')->select('id')->where('email', '=', 'admin@vector.local')->first();
        self::assertIsArray($row);

        return ['Authorization' => 'Bearer ' . $this->issue((string) $row['id'], true)];
    }

    protected function statementsSent(): int
    {
        foreach ($this->link()->query("SHOW SESSION STATUS LIKE 'Questions'") as $row) {
            return (int) $row['Value'];
        }

        self::fail('MySQL reported no Questions counter.');
    }

    /** The statements a callback sent, excluding the counter reads themselves. */
    protected function countStatements(callable $work): int
    {
        $before = $this->statementsSent();
        $work();

        return $this->statementsSent() - $before - 1;
    }

    /**
     * Headers of a viewer of the tests' own (never the seeded admin a
     * person may be using in a browser meanwhile) who has chosen `$locale`
     * (null: no choice) as their language. Their choice is cleared after
     * the test.
     *
     * @return array<string, string>
     */
    protected function headersIn(?string $locale): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->issue(self::VIEWER, true)];
        $this->client->put('/vector/preferences', body: ['locale' => $locale], headers: $headers)->assertOk();
        $this->viewerChose = true;

        return $headers;
    }

    protected function tearDown(): void
    {
        $this->supportManager?->close();
        $this->supportManager = null;

        if ($this->viewerChose) {
            $this->client->put('/vector/preferences', body: ['locale' => null], headers: ['Authorization' => 'Bearer ' . $this->issue(self::VIEWER, true)]);
        }

        // put back what was set aside, whatever the test left
        foreach ($this->asideSettings as $group => $rows) {
            $this->vectorQuery()->table('vector_settings')->where('group', '=', $group)->delete();

            if ($rows !== []) {
                $this->vectorQuery()->table('vector_settings')->insert($rows);
            }
        }

        $this->vectorQuery()->table('vector_preferences')->where('owner_id', '=', '1')->where('key', '=', 'locale')->delete();

        if ($this->asideLanguage !== []) {
            $this->vectorQuery()->table('vector_preferences')->insert($this->asideLanguage);
        }

        foreach ($this->highestIds as $table => $id) {
            $this->vectorQuery()->table($table)->where('id', '>', $id)->delete();
        }

        parent::tearDown();
    }

    protected function tokenFor(string $subject): string
    {
        return $this->issue($subject, true);
    }

    protected function issue(string $subject, bool $vector): string
    {
        $issuer = $this->app->get(JwtIssuer::class);
        self::assertInstanceOf(JwtIssuer::class, $issuer);

        return $issuer->issue($subject, ['name' => 'Test', 'vector' => $vector], ttlSeconds: 300);
    }
}
