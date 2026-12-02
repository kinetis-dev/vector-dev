<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use App\Vector\Ai\DemoAiReplies;
use Kinetis\VectorAi\Testing\ScriptedProvider;
use NeuronAI\Chat\Messages\UserMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The demo's `fake` provider (backend/.env.example configures it): a
 * message it has no reply for is answered with the sentences it does
 * answer, so whoever tries the demo learns what to type.
 */
final class DemoAiRepliesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function sentences(): iterable
    {
        yield 'the filter' => [DemoAiReplies::PAID_OVER_500];
        yield 'the assistant question' => [DemoAiReplies::LOW_STOCK];
        yield 'a restock' => [DemoAiReplies::RESTOCK];
        yield 'the other restock' => [DemoAiReplies::RESTOCK_AGAIN];
        yield 'the shipment' => [DemoAiReplies::SHIP];
    }

    #[DataProvider('sentences')]
    public function testTheFallbackNamesTheSentenceVerbatim(string $sentence): void
    {
        self::assertStringContainsString("\"{$sentence}\"", DemoAiReplies::FALLBACK);
    }

    public function testAnUnscriptedMessageGetsTheFallback(): void
    {
        self::assertSame(DemoAiReplies::FALLBACK, self::answer('Hello'));
        self::assertStringStartsWith(ScriptedProvider::UNSCRIPTED, DemoAiReplies::FALLBACK, 'it still says nothing is scripted');
    }

    public function testAScriptedSentenceKeepsItsReply(): void
    {
        $filter = json_decode((string) self::answer(DemoAiReplies::PAID_OVER_500), true, 8, JSON_THROW_ON_ERROR);

        self::assertIsArray($filter);
        self::assertSame('Paid orders with a total above 500.00.', $filter['explanation'] ?? null);
    }

    private static function answer(string $message): mixed
    {
        return (new ScriptedProvider(DemoAiReplies::replies()))->chat(new UserMessage($message))->message()->getContent();
    }
}
