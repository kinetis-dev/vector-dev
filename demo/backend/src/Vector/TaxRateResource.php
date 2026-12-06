<?php

declare(strict_types=1);

namespace App\Vector;

use App\Domain\TaxRate;
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\Fields\Number;
use Kinetis\Vector\Fields\Text;
use Kinetis\Vector\VectorResource;

/**
 * TaxRate is a readonly class, so a rate is created and deleted but never
 * edited: Vector offers no edit, bulk edit or inline edit for it.
 */
#[Resource(entity: TaxRate::class, group: 'Sales', icon: 'mdi-percent-outline', title: 'name')]
final class TaxRateResource extends VectorResource
{
    #[\Override]
    public function fields(): array
    {
        return [
            Text::make('code')->required()->max(16)->unique()->sortable()->searchable(), // tax_rates.code is VARCHAR(16), the primary key
            Text::make('name')->required()->max(100)->sortable()->searchable(),
            Number::make('rateBasisPoints', 'Rate (basis points)')->required()->sortable()->filterable()->help('19% is 1900.'),
        ];
    }
}
