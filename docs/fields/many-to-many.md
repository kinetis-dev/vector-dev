# ManyToMany

`ManyToMany` is a relation to any number of records of another
resource, `manyToMany` in the descriptor. It shows a count in
lists and a panel on the record page, and is edited in the form, or
attached and detached from the panel.

```php
ManyToMany::to('tags', TagResource::class),
```

```{figure} ../_static/screenshots/fields/many-to-many-light.png
:alt: A ManyToMany field on the product form: a picker labelled Tags, holding the tag bestseller as a chip
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/many-to-many-dark.png
:alt: A ManyToMany field on the product form: a picker labelled Tags, holding the tag bestseller as a chip
:class: only-dark
:figclass: only-dark
```

A duplicated record keeps the many-to-many's membership
([Duplicating](../fields.md#duplicating)). Collections are never
filterable ([Filter operators](../fields.md#filter-operators)).

Relations to another resource are made with
`::to('name', TargetResource::class)`, and `titleField()` overrides the
target's title. A relation never crosses databases; a value pointing at
another database is an ordinary field. See {doc}`/databases`. It takes the [common modifiers](../fields.md#common-modifiers) too.
