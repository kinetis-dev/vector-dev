# DateTime

`DateTime` holds an instant, `datetime` in the descriptor: ISO 8601 on
the wire, in UTC. `minDate()` and `maxDate()` bound it; see
[Date bounds](../fields.md#date-bounds).

```php
DateTime::make('placedAt')->required()->sortable()->filterable(),
```

```{figure} ../_static/screenshots/fields/date-time-light.png
:alt: A DateTime field on an order's form: an outlined date and time input labelled Placed at, holding a day and a time
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/date-time-dark.png
:alt: A DateTime field on an order's form: an outlined date and time input labelled Placed at, holding a day and a time
:class: only-dark
:figclass: only-dark
```

The form edits it in the browser's local time and converts it to the UTC
instant the server compares. A filterable date-time takes
`eq ne lt lte gt gte between`, a day compared with a timestamp spanning
the day ([Filter operators](../fields.md#filter-operators)). It takes the [common modifiers](../fields.md#common-modifiers) too.
