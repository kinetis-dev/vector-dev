# Text

`Text` holds a line of text in a string column, `string` in the
descriptor. `searchable()` is allowed.

```php
Text::make('sku', 'SKU')->placeholder('A unique stock code, such as KB-0042')
    ->required()->max(40)->unique()->sortable()->searchable()->filterable(),
```

```{figure} ../_static/screenshots/fields/text-light.png
:alt: A Text field on the product form: an outlined input labelled Name, holding Rapid Headphones 1
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/text-dark.png
:alt: A Text field on the product form: an outlined input labelled Name, holding Rapid Headphones 1
:class: only-dark
:figclass: only-dark
```

A filterable text field takes `eq ne like nlike in nin`
([Filter operators](../fields.md#filter-operators)). It takes the [common modifiers](../fields.md#common-modifiers) too.
