<?php

declare(strict_types=1);

namespace App\Domain;

use Kinetis\Orm\Attributes\Entity;
use Kinetis\Orm\Attributes\Id;

/**
 * A VAT rate the shop applies, named by its code (`DE-STANDARD`). A rate
 * never changes once published: a new rate is a new record, so the class
 * is readonly and the admin creates and deletes rates but edits none.
 */
#[Entity(table: 'tax_rates')]
final readonly class TaxRate
{
    #[Id]
    public string $code;

    public function __construct(string $code, public string $name, public int $rateBasisPoints)
    {
        $this->code = $code;
    }
}
