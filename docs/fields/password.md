# Password

`Password` holds a password in a string column, `password` in the
descriptor.

```php
Password::make('passwordHash', 'New password')->hashed()->min(8),
```

```{figure} ../_static/screenshots/fields/password-light.png
:alt: A Password field on a user's form: an empty New password input, with the hint Leave empty to keep the current password
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/password-dark.png
:alt: A Password field on a user's form: an empty New password input, with the hint Leave empty to keep the current password
:class: only-dark
:figclass: only-dark
```

A `Password` field stores what is written, so the resource's `create()`
or `apply()` hashes it, or the field is `hashed()`: the value is then
hashed through the application's
`Kinetis\Vector\Auth\PasswordHasherInterface`, bound on `AppScope` in
`bootstrap.php`, or through the implementation `hashed(OtherHasher::class)`
names, for a table hashed differently. When a field hashes through the
interface and nothing binds it, the first request refuses with the
reason rather than storing plain text. An empty value on a form keeps
the stored hash.

It takes the [common modifiers](../fields.md#common-modifiers) too.
