# Money

`Money` holds an amount in the currency's minor units (cents, whole
yen), `money` in the descriptor. The currency is fixed with `currency()`
or read from a field with `currencyField()`; see
[Money and currencies](../fields.md#money-and-currencies).

```php
Money::make('priceCents', 'Price')->currencyField('currency')->sortable()->filterable()->summarize('avg'),
```

```{figure} ../_static/screenshots/fields/money-light.png
:alt: A Money field on the product form: an outlined input labelled Price, holding 766.99 with the currency EUR at its end
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/money-dark.png
:alt: A Money field on the product form: an outlined input labelled Price, holding 766.99 with the currency EUR at its end
:class: only-dark
:figclass: only-dark
```

A filterable amount takes `eq ne lt lte gt gte between in nin`
([Filter operators](../fields.md#filter-operators)). It takes the [common modifiers](../fields.md#common-modifiers) too.
