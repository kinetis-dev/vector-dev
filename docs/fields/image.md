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

## Cropping

`crop()` lets the user crop a picked image before it uploads. With no
argument the crop is free; with a ratio (width / height) the box keeps
it.

```php
Image::make('photo')->crop(),        // free
Image::make('banner')->crop(16 / 9), // locked to 16:9
Image::make('avatar')->crop(1),      // square
```

A ratio that is not positive throws `InvalidArgumentException`. The
descriptor publishes it in the field's props as
`crop: {aspectRatio: float|null}`, absent when `crop()` is not called.

When the user picks a png, jpeg or webp, the form opens a dialog over
the image with a crop box. The box starts as the largest centred box at
the ratio, or the whole image when the crop is free. Dragging it moves
it, dragging a corner resizes it, and the arrow keys move it when it has
focus (Shift moves further); mouse and touch both work, and the box
stays inside the image. **Apply** draws the box at the image's full
resolution in the picked file's format (jpeg and webp at quality 0.92)
and uploads it under the picked file's name, through the same size check
and upload as any other file. **Cancel** uploads nothing and leaves the
field as it was.

A gif or avif is uploaded as picked, without the cropper: drawing a gif
would drop its animation, and browsers cannot all encode avif.
Images added to a rich-text field through its `imageField()` are not
cropped either.

The crop happens in the browser and is a convenience of the form, not
validation: the server accepts an upload of any dimensions, and a client
of the REST API uploads whatever it sends.
