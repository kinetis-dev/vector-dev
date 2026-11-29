<?php

declare(strict_types=1);

namespace Kinetis\Vector\Fields;

/** An uploaded raster image, shown inline as a thumbnail and on the record. */
final class Image extends UploadField
{
    #[\Override]
    public function type(): string
    {
        return 'image';
    }

    #[\Override]
    protected function defaultFormats(): array
    {
        return ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    }

    #[\Override]
    protected function defaultMaxBytes(): int
    {
        return 5_000_000;
    }

    /** An image field accepts raster formats only: a vector format such as SVG can carry script. */
    #[\Override]
    public function accept(array $formats): static
    {
        foreach (array_keys($formats) as $type) {
            if (!in_array($type, ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif'], true)) {
                throw new \InvalidArgumentException("\"{$this->name}\": an image accepts png, jpeg, webp, gif or avif, not {$type}.");
            }
        }

        return parent::accept($formats);
    }

    /**
     * Let the user crop a png, jpeg or webp image in the browser before it
     * uploads. Each entry of the list is a choice the cropper offers, in
     * that order with the first selected: a width / height ratio such as
     * 16 / 9 or 1 locks the box to it, and null crops freely. With no
     * argument the crop is free. It is a convenience of the form, not
     * validation: the server accepts the upload whatever its dimensions.
     *
     * @param list<float|int|null> $aspectRatios
     */
    public function crop(array $aspectRatios = [null]): static
    {
        if ($aspectRatios === []) {
            throw new \InvalidArgumentException("\"{$this->name}\": crop() needs at least one aspect ratio.");
        }

        $ratios = [];
        foreach ($aspectRatios as $entry) {
            $ratio = $this->ratio($entry);
            if (in_array($ratio, $ratios, true)) {
                $shown = $ratio === null ? 'null' : (string) $ratio;
                throw new \InvalidArgumentException("\"{$this->name}\": crop() lists the aspect ratio {$shown} twice.");
            }
            $ratios[] = $ratio;
        }

        $this->props['crop'] = ['aspectRatios' => $ratios];

        return $this;
    }

    /** One entry of crop(): a positive finite number as a float, or null; a caller without static analysis can pass anything. */
    private function ratio(mixed $entry): ?float
    {
        if ($entry === null) {
            return null;
        }
        if (!is_int($entry) && !is_float($entry)) {
            throw new \InvalidArgumentException("\"{$this->name}\": crop() takes a positive number or null for each aspect ratio.");
        }
        if (!is_finite((float) $entry) || $entry <= 0) {
            throw new \InvalidArgumentException("\"{$this->name}\": crop() needs a positive aspect ratio.");
        }

        return (float) $entry;
    }
}
