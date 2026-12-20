<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use Closure;
use Kinetis\Runtime\ResponseWriter;

/** Hands every write of a streamed response's emitter to $sink, as the runtime would send it to the client. */
final readonly class CollectingResponseWriter implements ResponseWriter
{
    /** @param Closure(string): void $sink */
    public function __construct(private Closure $sink) {}

    #[\Override]
    public function write(string $bytes): void
    {
        ($this->sink)($bytes);
    }
}
