# Slug

`Slug` holds a URL-friendly name in a string column, `slug` in the
descriptor; `searchable()` is allowed. `Slug::from('name')` derives the
slug from another field.

```php
Slug::make('slug')->from('name')->required()->max(220)->unique()->hideFromIndex(),
```

```{figure} ../_static/screenshots/fields/slug-light.png
:alt: A Slug field on the product form: an outlined input labelled Slug, holding rapid-headphones-1
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/slug-dark.png
:alt: A Slug field on the product form: an outlined input labelled Slug, holding rapid-headphones-1
:class: only-dark
:figclass: only-dark
```

It takes the [common modifiers](../fields.md#common-modifiers) too.
