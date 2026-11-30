<?php

declare(strict_types=1);

namespace App\Tests\Vector\Fixtures;

use Psr\Log\AbstractLogger;

/** Keeps every line logged through it, for the test to read. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $lines = [];

    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->lines[] = ['level' => is_scalar($level) ? (string) $level : 'unknown', 'message' => (string) $message, 'context' => $context];
    }

    /** @return list<array{level: string, message: string, context: array<array-key, mixed>}> the lines logged at $level */
    public function at(string $level): array
    {
        return array_values(array_filter($this->lines, static fn (array $line): bool => $line['level'] === $level));
    }

    /** @return array{level: string, message: string, context: array<array-key, mixed>}|null the first line saying $message */
    public function find(string $message): ?array
    {
        foreach ($this->lines as $line) {
            if ($line['message'] === $message) {
                return $line;
            }
        }

        return null;
    }
}
