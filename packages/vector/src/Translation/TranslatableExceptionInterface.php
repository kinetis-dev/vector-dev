<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

/**
 * A refusal whose message a person reads: VectorLocaleMiddleware finds
 * the message among the registered English patterns (ExceptionCatalogues)
 * and throws the same refusal again with the message in the request's
 * language. Its status and everything else stay as they were.
 */
interface TranslatableExceptionInterface extends \Throwable
{
    /** The same refusal with another message. */
    public function withMessage(string $message): static;
}
