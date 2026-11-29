# Color

`Color` holds a colour in a string column, `color` in the descriptor;
`searchable()` is allowed. The value is a `#RRGGBB` colour, unless the
field declares a pattern of its own.

```php
Color::make('color')->required(),
```

```{figure} ../_static/screenshots/fields/color-light.png
:alt: A Color field on a label's form: an outlined input labelled Color, holding a hex colour
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/color-dark.png
:alt: A Color field on a label's form: an outlined input labelled Color, holding a hex colour
:class: only-dark
:figclass: only-dark
```

It takes the [common modifiers](../fields.md#common-modifiers) too.
