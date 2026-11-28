# Image

`Image` holds an uploaded image's storage key, `image` in the
descriptor. It accepts raster formats only.

```php
Image::make('photo')->maxBytes(2_000_000),                    // png, jpeg, webp, gif by default; 5 MB
```

```{figure} ../_static/screenshots/fields/image-light.png
:alt: An Image field on the product form: the product's picture beside an Image input accepting png, jpg, webp and gif up to 5 MB
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/image-dark.png
:alt: An Image field on the product form: the product's picture beside an Image input accepting png, jpg, webp and gif up to 5 MB
:class: only-dark
:figclass: only-dark
```

Uploading, the checks on each file, serving and cleaning up unused
files are on {doc}`/files`. A rich-text field's images upload through
its `imageField()` ([RichText](rich-text.md)). A duplicated record
starts without the image's key ([Duplicating](../fields.md#duplicating)).
It takes the [common modifiers](../fields.md#common-modifiers) too.
