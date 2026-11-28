# Date

`Date` holds a calendar day, `date` in the descriptor: `YYYY-MM-DD` on
the wire, with no time or zone. `minDate()` and `maxDate()` bound it;
see [Date bounds](../fields.md#date-bounds). See {doc}`/databases` for
`DATE` columns.

```php
Date::make('joinedOn', 'Joined')->minDate('2010-01-01')->maxDate('today')->sortable()->filterable(),
```

```{figure} ../_static/screenshots/fields/date-light.png
:alt: A Date field on an agent's form: an outlined date input labelled Joined, holding a day
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/date-dark.png
:alt: A Date field on an agent's form: an outlined date input labelled Joined, holding a day
:class: only-dark
:figclass: only-dark
```

A filterable date takes `eq ne lt lte gt gte between`
([Filter operators](../fields.md#filter-operators)). It takes the [common modifiers](../fields.md#common-modifiers) too.
