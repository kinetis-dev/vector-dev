<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A VAT identification number: a two-letter country prefix and 2 to 12
 * letters or digits, held without spaces, dots or dashes and in capitals,
 * however it was typed.
 */
final readonly class VatNumber
{
    public string $value;

    public function __construct(string $value)
    {
        $normal = strtoupper(preg_replace('/[\s.\-]+/', '', $value) ?? '');

        if (preg_match('/^[A-Z]{2}[A-Z0-9]{2,12}$/D', $normal) !== 1) {
            throw new \InvalidArgumentException("\"{$value}\" is not a VAT number.");
        }

        $this->value = $normal;
    }

    public function country(): string
    {
        return substr($this->value, 0, 2);
    }
}
