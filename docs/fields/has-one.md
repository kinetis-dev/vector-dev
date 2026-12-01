# HasOne

`HasOne` is a relation to one related record of another resource,
`hasOne` in the descriptor. It shows that record's
title in lists and on the record page, and is never on a form.

```php
HasOne::to('profile', CustomerProfileResource::class),
```

```{figure} ../_static/screenshots/fields/has-one-light.png
:alt: A HasOne field on a customer's record page: the label Profile above the profile's title, Vienna
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/has-one-dark.png
:alt: A HasOne field on a customer's record page: the label Profile above the profile's title, Vienna
:class: only-dark
:figclass: only-dark
```

It is declared as every [relation](../fields.md#relations) is, and takes the [common modifiers](../fields.md#common-modifiers) too.
