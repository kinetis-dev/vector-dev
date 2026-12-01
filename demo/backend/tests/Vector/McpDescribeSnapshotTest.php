<?php

declare(strict_types=1);

namespace App\Tests\Vector;

/**
 * vector_describe is a contract agents depend on. Two checks:
 *
 * - No answer carries a `meta` key at any depth: a resource's and its
 *   fields' metadata bag never reaches an agent.
 * - A golden master: every resource's answer to an administrator,
 *   together, is byte for byte Fixtures/describe-snapshot.json, so any
 *   change to what agents are told shows up. Record it again after a
 *   deliberate change by running this test with VECTOR_UPDATE_SNAPSHOTS=1
 *   (MatchesSnapshot).
 */
final class McpDescribeSnapshotTest extends VectorTestCase
{
    use MatchesSnapshot;

    private const string FIXTURE = __DIR__ . '/Fixtures/describe-snapshot.json';

    public function testNoDescriptionCarriesMetadataAndAllMatchTheSnapshot(): void
    {
        $headers = ['Authorization' => 'Bearer ' . $this->issue('1', true), 'MCP-Protocol-Version' => '2025-06-18', 'Content-Type' => 'application/json'];
        $index = $this->call($headers, 'vector_resources', [])['resources'];
        self::assertIsArray($index);
        $answers = [];

        foreach (array_column($index, 'slug') as $slug) {
            self::assertIsString($slug);
            $answers[$slug] = $this->call($headers, 'vector_describe', ['resource' => $slug]);
        }

        self::assertNotEmpty($answers);

        foreach ($answers as $slug => $answer) {
            self::assertNoMetaKey($answer, $slug);
        }

        ksort($answers);
        self::assertMatchesSnapshot(self::FIXTURE, json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
    }

    /** Fails on a `meta` key in $value or anywhere below it, naming the path. */
    private static function assertNoMetaKey(mixed $value, string $path): void
    {
        if (!is_array($value)) {
            return;
        }

        self::assertArrayNotHasKey('meta', $value, "{$path} carries a meta key");

        foreach ($value as $key => $child) {
            self::assertNoMetaKey($child, "{$path}.{$key}");
        }
    }

    /**
     * The tool's text, exactly as an agent receives it, decoded.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(array $headers, string $tool, array $arguments): array
    {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]], JSON_THROW_ON_ERROR);
        $response = $this->client->raw('POST', '/mcp', $body, $headers)->assertOk()->json();
        self::assertIsArray($response);
        $result = $response['result'] ?? null;
        self::assertIsArray($result);
        self::assertFalse($result['isError'] ?? false);
        $decoded = json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
