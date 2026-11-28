# Boolean

`Boolean` holds true or false, `boolean` in the descriptor.

```php
Boolean::make('isFeatured', 'Featured')->sortable()->filterable()->inlineEditable(),
```

```{figure} ../_static/screenshots/fields/boolean-light.png
:alt: A Boolean field on the product form: a switch labelled Featured, turned on
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/boolean-dark.png
:alt: A Boolean field on the product form: a switch labelled Featured, turned on
:class: only-dark
:figclass: only-dark
```

A filterable boolean takes `eq` ([Filter operators](../fields.md#filter-operators)).
Several named on and off options that belong together are a
[BooleanGroup](boolean-group.md). It takes the [common modifiers](../fields.md#common-modifiers) too.
