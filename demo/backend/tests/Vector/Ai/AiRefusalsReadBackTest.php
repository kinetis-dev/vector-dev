<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use Kinetis\I18n\Locale;
use Kinetis\I18n\Translator;
use Kinetis\Testing\TestResponse;
use Kinetis\Vector\Translation\ExceptionCatalogues;
use Kinetis\VectorAi\Translation\AiMessages;

/**
 * AiAvailability::provider() words its refusals from each feature's
 * subject, so no single throw site has a pattern's shape
 * (RefusalThrowSitesTest): each feature's "not available" and "not
 * configured" refusal is asked of its endpoint here and read back to its
 * own key, the reason included.
 */
final class AiRefusalsReadBackTest extends AiTestCase
{
    #[\Override]
    protected function aiConfig(): array
    {
        // two providers and none chosen: every feature is unconfigured
        return [
            'VECTOR_AI_PROVIDERS' => 'test-one,test-two',
            'VECTOR_AI_TEST_ONE_TYPE' => 'fake',
            'VECTOR_AI_TEST_TWO_TYPE' => 'fake',
        ];
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->vectorQuery()->table('vector_settings')->where('group', '=', 'ai')->delete();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->vectorQuery()->table('vector_settings')->where('group', '=', 'ai')->delete();
        parent::tearDown();
    }

    public function testEachFeaturesRefusalsAreReadBackToTheirKeys(): void
    {
        foreach (['filters', 'assistant', 'writing'] as $feature) {
            $this->assertReadsBack($this->ask($feature), "error.{$feature}_unconfigured", ['reason' => "No AI provider is chosen for {$feature}."]);
        }

        $this->client->request('PUT', '/vector/settings/ai', body: ['filtersEnabled' => false, 'assistantEnabled' => false, 'writingEnabled' => false], headers: $this->adminHeaders())->assertOk();

        foreach (['filters', 'assistant', 'writing'] as $feature) {
            $this->assertReadsBack($this->ask($feature), "error.{$feature}_unavailable", []);
        }
    }

    /** The 403 message of $feature's endpoint. */
    private function ask(string $feature): string
    {
        $response = match ($feature) {
            'filters' => $this->client->post('/vector/ai/filters/orders', ['text' => 'paid orders'], $this->aiHeaders()),
            'writing' => $this->client->post('/vector/ai/writing/orders/notes', ['operation' => 'shorten', 'text' => 'Leave it at the door.'], $this->aiHeaders()),
            default => $this->client->post('/vector/ai/assistant', ['messages' => [['role' => 'user', 'content' => 'Hello']]], [...$this->aiHeaders(), 'Accept' => 'application/json']),
        };
        self::assertInstanceOf(TestResponse::class, $response);
        $error = $response->assertStatus(403)->json()['error'] ?? null;
        self::assertIsString($error, $feature);

        return $error;
    }

    /** @param array<string, string> $arguments */
    private function assertReadsBack(string $message, string $key, array $arguments): void
    {
        $catalogues = $this->app->get(ExceptionCatalogues::class);
        $translator = $this->app->get(Translator::class);
        self::assertInstanceOf(ExceptionCatalogues::class, $catalogues);
        self::assertInstanceOf(Translator::class, $translator);

        self::assertSame($arguments, ExceptionCatalogues::read(AiMessages::ERRORS[$key], $message), "{$key}: \"{$message}\"");

        // the reason is a failure's own sentence, translated with the refusal
        $german = new Locale('de');
        $reason = isset($arguments['reason']) ? $catalogues->translate($arguments['reason'], $german, $translator) : null;
        $expected = $translator->translateOrNull($key, $reason === null ? $arguments : ['reason' => $reason], $german, AiMessages::DOMAIN);
        self::assertIsString($expected, $key);
        self::assertSame($expected, $catalogues->translate($message, $german, $translator), $key);
    }
}
