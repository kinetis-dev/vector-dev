<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

/**
 * With several providers and none chosen, POST /vector/ai/filters is a
 * 403 that quotes the resolver's reason after "not configured: ". In
 * another language the reason is translated with the refusal, not left
 * in English inside it.
 */
final class FiltersUnconfiguredTranslationTest extends AiTestCase
{
    #[\Override]
    protected function aiConfig(): array
    {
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

    public function testTheReasonIsTranslatedWithTheRefusal(): void
    {
        $this->client->post('/vector/ai/filters/orders', ['text' => 'paid orders'], [...$this->aiHeaders(), 'Accept-Language' => 'de'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'Filter in Alltagssprache sind nicht konfiguriert: Für filters ist kein KI-Anbieter gewählt.');

        $this->client->post('/vector/ai/filters/orders', ['text' => 'paid orders'], [...$this->aiHeaders(), 'Accept-Language' => 'en'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'Plain-language filters are not configured: No AI provider is chosen for filters.');
    }
}
