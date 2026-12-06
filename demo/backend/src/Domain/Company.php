<?php

declare(strict_types=1);

namespace App\Domain;

use Kinetis\Orm\Attributes\Column;
use Kinetis\Orm\Attributes\Embeddable;
use Kinetis\Orm\Attributes\Embedded;

/**
 * The business a customer buys for, kept in the customer's own row
 * (`company_name`, `company_vat_number`, `company_billing_address_*`).
 * A private customer has none.
 */
#[Embeddable]
final class Company
{
    private string $name;

    #[Column(converter: VatNumberConverter::class)] // @phpstan-ignore argument.type (Column names class-string<Converter<object>>, and Converter's template is invariant: a converter typed for its own class, as kinetis/orm's README writes one, is not that)
    private ?VatNumber $vatNumber = null;

    #[Embedded]
    private ?Address $billingAddress = null;

    public function __construct(string $name, ?VatNumber $vatNumber = null, ?Address $billingAddress = null)
    {
        $this->name = $name;
        $this->vatNumber = $vatNumber;
        $this->billingAddress = $billingAddress;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function vatNumber(): ?VatNumber
    {
        return $this->vatNumber;
    }

    public function billingAddress(): ?Address
    {
        return $this->billingAddress;
    }
}
