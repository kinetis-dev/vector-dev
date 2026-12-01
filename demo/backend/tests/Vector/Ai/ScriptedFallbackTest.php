<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use Kinetis\VectorAi\Testing\ScriptedProvider;
use Kinetis\VectorAi\Testing\ScriptedReplies;
use NeuronAI\Chat\Messages\UserMessage;
use PHPUnit\Framework\TestCase;

/** What the `fake` provider answers a message nothing is scripted for: the replies' fallback. */
final class ScriptedFallbackTest extends TestCase
{
    public function testWithoutAFallbackAnUnscriptedMessageGetsUnscripted(): void
    {
        self::assertSame(ScriptedProvider::UNSCRIPTED, self::answer(ScriptedReplies::of(['Hi' => 'Hello.']), 'Something else'));
        self::assertSame(ScriptedProvider::UNSCRIPTED, self::answer(new ScriptedReplies(), 'Something else'));
    }

    public function testAnUnscriptedMessageGetsTheFallbackItNames(): void
    {
        $replies = ScriptedReplies::of(['Hi' => 'Hello.'], fallback: 'Try "Hi".');

        self::assertSame('Try "Hi".', self::answer($replies, 'Something else'));
        self::assertSame('Hello.', self::answer($replies, 'Hi'), 'a scripted message keeps its reply');
        self::assertSame('Try "Hi".', self::answer(new ScriptedReplies(fallback: 'Try "Hi".'), 'Hi'));
    }

    public function testARunPastItsLastTurnGetsTheFallback(): void
    {
        $replies = ScriptedReplies::of(['Run' => [['text' => 'Done.']]], fallback: 'Nothing more is scripted.');
        $provider = new ScriptedProvider($replies);

        self::assertSame('Done.', $provider->chat(new UserMessage('Run'))->message()->getContent());
        self::assertSame('Nothing more is scripted.', (new ScriptedProvider($replies))->chat(new UserMessage('Other'))->message()->getContent());
    }

    private static function answer(ScriptedReplies $replies, string $message): mixed
    {
        return (new ScriptedProvider($replies))->chat(new UserMessage($message))->message()->getContent();
    }
}
