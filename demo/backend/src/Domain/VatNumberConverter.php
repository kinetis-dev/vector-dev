<?php

declare(strict_types=1);

namespace App\Domain;

use Kinetis\Orm\Converter;

/**
 * Stores a VatNumber as its normalized text, `company_vat_number`. The
 * admin edits that text, and a value VatNumber refuses is refused there.
 *
 * @implements Converter<VatNumber>
 */
final class VatNumberConverter implements Converter
{
    #[\Override]
    public function toDatabase(object $value): string
    {
        return $value->value;
    }

    #[\Override]
    public function fromDatabase(int|float|string|bool $value): VatNumber
    {
        return new VatNumber((string) $value);
    }
}
