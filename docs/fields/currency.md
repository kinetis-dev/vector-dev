# Currency

`Currency` holds an ISO 4217 code in a string column, `currency` in the
descriptor, chosen from a searchable list that names each code in the
UI's language (`EUR · Euro`). The list holds every code, or
`allowed(['EUR', 'USD'])`. Codes are stored upper-case, anything else is
refused, and it filters like a single select. It starts from
`default('EUR')`, else `VECTOR_CURRENCY` (when it allows the code).

```php
Currency::make('currency')->allowed(['EUR', 'USD', 'GBP'])->filterable()->hideFromIndex(),
```

```{figure} ../_static/screenshots/fields/currency-light.png
:alt: A Currency field on the product form: a select labelled Currency, showing EUR · Euro
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/currency-dark.png
:alt: A Currency field on the product form: a select labelled Currency, showing EUR · Euro
:class: only-dark
:figclass: only-dark
```

A `Money` field reads its currency from a `Currency` field through
`currencyField()`; see [Money and currencies](../fields.md#money-and-currencies).
It takes the [common modifiers](../fields.md#common-modifiers) too.
