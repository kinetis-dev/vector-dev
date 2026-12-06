<?php

declare(strict_types=1);

namespace Kinetis\Vector\Exception;

use Kinetis\Http\Exception\HttpStatusExceptionInterface;
use Kinetis\Vector\Translation\TranslatableExceptionInterface;
use RuntimeException;

/**
 * A request-time refusal the framework answers as `{"error": message}`
 * at the status each subclass declares, its message in the request's
 * language when Vector's catalogues translate it.
 *
 * @psalm-consistent-constructor
 */
abstract class VectorException extends RuntimeException implements HttpStatusExceptionInterface, TranslatableExceptionInterface
{
    #[\Override]
    public function withMessage(string $message): static
    {
        return new static($message, $this->getCode(), $this->getPrevious());
    }
}
