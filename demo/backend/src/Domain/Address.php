<?php

declare(strict_types=1);

namespace App\Domain;

use Kinetis\Orm\Attributes\Embeddable;

/** A postal address held in the columns of the row that embeds it. */
#[Embeddable]
final readonly class Address
{
    public function __construct(
        public string $street,
        public string $city,
        public string $postalCode,
        public string $country,
    ) {}
}
