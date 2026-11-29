# KeyValue

`KeyValue` holds a JSON object of text values in a JSON column,
`keyValue` in the descriptor, on any property `Json` takes (a
`?stdClass` one, typically), edited as key/value rows.
`columns('Attribute', 'Value')` names the two columns and `maxEntries(n)`
caps the rows (50 by default).

```php
KeyValue::make('attributes')->columns('Attribute', 'Value')->hideFromIndex()->columnSpan('full'),
```

```{figure} ../_static/screenshots/fields/key-value-light.png
:alt: A KeyValue field on the product form: Attributes, with Attribute and Value rows for color and warrantyMonths, and Add entry
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/key-value-dark.png
:alt: A KeyValue field on the product form: Attributes, with Attribute and Value rows for color and warrantyMonths, and Add entry
:class: only-dark
:figclass: only-dark
```

On the wire it is an object; a stored number or boolean reads back as
text, and an empty object stores `null` where the column allows it, and
`{}` where it does not (see [JSON columns](../fields.md#json-columns)).
Keys are trimmed and at most 100 characters. A JSON column may reorder
the keys. It cannot be sorted, filtered, searched or summarized, and is
imported as JSON text.

It takes the [common modifiers](../fields.md#common-modifiers) too.
