<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Vector\Audit\AuditPolicyInterface;
use Kinetis\Vector\Audit\ClosedAuditPolicy;

/**
 * The package's own audit policy, as an application that binds none gets
 * it: nobody browses the audit. The page is a 403 whatever it asks, the
 * schema offers no audit, and the MCP tool refuses; a record's own audit
 * is still there.
 */
final class AuditBrowserClosedTest extends AuditTestCase
{
    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $app->instance(AuditPolicyInterface::class, new ClosedAuditPolicy());
    }

    public function testNobodyBrowsesTheAuditUntilTheApplicationGrantsIt(): void
    {
        $row = $this->row();
        $h = $this->adminHeaders();

        $this->client->get('/vector/audit', headers: $h)->assertStatus(403);
        // refused before the filters are read
        $this->client->get('/vector/audit', query: ['record' => '1'], headers: $h)->assertStatus(403);
        $this->client->get('/vector/schema', headers: $h)->assertOk()->assertJsonPath('capabilities.audit', false);

        $mcp = [...$h, 'MCP-Protocol-Version' => '2025-06-18', 'Content-Type' => 'application/json'];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'vector_audit', 'arguments' => (object) ['actor' => $this->actor]]], JSON_THROW_ON_ERROR);
        $result = $this->client->raw('POST', '/mcp', $body, $mcp)->assertOk()->json();
        self::assertIsArray($result);
        self::assertTrue($result['result']['isError']);
        self::assertStringContainsString('may not browse the audit', $result['result']['content'][0]['text']);

        $trail = $this->client->get('/vector/r/tags/' . $this->tags()[0] . '/audit', headers: $h)->assertOk()->json();
        self::assertIsArray($trail);
        self::assertContains($row, array_column($trail['data'], 'id'));
    }
}
