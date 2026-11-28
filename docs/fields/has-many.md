# HasMany

`HasMany` is a relation to the related records of another resource,
`hasMany` in the descriptor. It shows a count in lists
and a panel on the record page. A has-many's rows edited inside the
parent's form are a [Repeater](repeater.md) in relationship mode.

```php
HasMany::to('agents', AgentResource::class),
```

```{figure} ../_static/screenshots/fields/has-many-light.png
:alt: A HasMany field on a support team's record page: the label Agents above a count of 3
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/has-many-dark.png
:alt: A HasMany field on a support team's record page: the label Agents above a count of 3
:class: only-dark
:figclass: only-dark
```

Collections are never filterable ([Filter operators](../fields.md#filter-operators)).

Relations to another resource are made with
`::to('name', TargetResource::class)`, and `titleField()` overrides the
target's title. A relation never crosses databases; a value pointing at
another database is an ordinary field. See {doc}`/databases`. It takes the [common modifiers](../fields.md#common-modifiers) too.
