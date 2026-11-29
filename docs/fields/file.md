# File

`File` holds an uploaded file's storage key, `file` in the descriptor.
The form uploads a picked file at once, and a stored file is served as
a download.

```php
File::make('contract')->accept(['application/pdf' => 'pdf']), // pdf, png, jpeg, txt, csv by default; 10 MB
```

```{figure} ../_static/screenshots/fields/file-light.png
:alt: A File field on a ticket reply's form: an empty Attachment input with a paperclip, accepting pdf, png, jpg, txt and csv up to 10 MB
:class: only-light
:figclass: only-light
```

```{figure} ../_static/screenshots/fields/file-dark.png
:alt: A File field on a ticket reply's form: an empty Attachment input with a paperclip, accepting pdf, png, jpg, txt and csv up to 10 MB
:class: only-dark
:figclass: only-dark
```

Uploading, the checks on each file, serving and cleaning up unused
files are on {doc}`/files`. A duplicated record starts without the
file's key ([Duplicating](../fields.md#duplicating)). It takes the [common modifiers](../fields.md#common-modifiers) too.
