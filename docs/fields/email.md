# Email

`Email` holds an e-mail address in a string column, `email` in the
descriptor; `searchable()` is allowed. The value must be an address,
unless the field declares an e-mail, URL or pattern rule of its own.

```php
Email::make('customerEmail', 'Customer')->required()->max(255)->searchable()->filterable(),
```

```{figure} ../_static/screenshots/fields/email-light.png
:alt: An Email field on an agent's form: an outlined input labelled Email, holding an agent's address
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/email-dark.png
:alt: An Email field on an agent's form: an outlined input labelled Email, holding an agent's address
:class: only-dark
:figclass: only-dark
```

It takes the [common modifiers](../fields.md#common-modifiers) too.
