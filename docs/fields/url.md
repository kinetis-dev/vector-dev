# Url

`Url` holds a web address in a string column, `url` in the descriptor;
`searchable()` is allowed. The value must be an absolute http(s) URL,
unless the field declares an e-mail, URL or pattern rule of its own, and
the admin shows it as a link.

```php
Url::make('helpCenterUrl', 'Help centre')->max(255),
```

```{figure} ../_static/screenshots/fields/url-light.png
:alt: A Url field on a support team's form: an outlined input labelled Help centre, holding https://help.example.com/billing
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/url-dark.png
:alt: A Url field on a support team's form: an outlined input labelled Help centre, holding https://help.example.com/billing
:class: only-dark
:figclass: only-dark
```

It takes the [common modifiers](../fields.md#common-modifiers) too.
