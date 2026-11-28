# Number

`Number` holds a number, `number` in the descriptor. `decimals(n)` sets
how many decimals it keeps and `step()` the input's step.

```php
Number::make('weightKg', 'Weight (kg)')->decimals(3)->hideFromIndex(),
```

```{figure} ../_static/screenshots/fields/number-light.png
:alt: A Number field on the product form: an outlined input labelled Weight (kg), holding a weight with three decimals
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/number-dark.png
:alt: A Number field on the product form: an outlined input labelled Weight (kg), holding a weight with three decimals
:class: only-dark
:figclass: only-dark
```

A filterable number takes `eq ne lt lte gt gte between in nin`
([Filter operators](../fields.md#filter-operators)). It takes the [common modifiers](../fields.md#common-modifiers) too.
