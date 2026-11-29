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
     * uploads: free with no ratio, or locked to a width / height ratio such
     * as 16 / 9 or 1. It is a convenience of the form, not validation: the
     * server accepts the upload whatever its dimensions.
     */
    public function crop(?float $aspectRatio = null): static
    {
        if ($aspectRatio !== null && $aspectRatio <= 0) {
            throw new \InvalidArgumentException("\"{$this->name}\": crop() needs a positive aspect ratio.");
        }

        $this->props['crop'] = ['aspectRatio' => $aspectRatio];

        return $this;
    }
}
