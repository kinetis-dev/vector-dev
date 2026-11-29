# BelongsTo

`BelongsTo` is a relation to one record of another resource,
`belongsTo` in the descriptor. It shows the target's title and edits
with a searchable picker. `titleField()` overrides which field names the
target, and `searchable()` makes the list's search match that title.

```php
BelongsTo::to('category', CategoryResource::class)->sortable()->filterable()->searchable(),
```

```{figure} ../_static/screenshots/fields/belongs-to-light.png
:alt: A BelongsTo field on the product form: a picker labelled Category, showing the product's category
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/belongs-to-dark.png
:alt: A BelongsTo field on the product form: a picker labelled Category, showing the product's category
:class: only-dark
:figclass: only-dark
```

`BelongsTo::dependsOn()`, which narrows the choices by another field, is
on {doc}`/forms`. A filterable belongs-to takes `eq ne in nin`
([Filter operators](../fields.md#filter-operators)).

Relations to another resource are made with
`::to('name', TargetResource::class)`, and `titleField()` overrides the
target's title. A relation never crosses databases; a value pointing at
another database is an ordinary field. See {doc}`/databases`. It takes the [common modifiers](../fields.md#common-modifiers) too.
