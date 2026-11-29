<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Vector\Fields\Image;
use Kinetis\Vector\Registry\VectorRegistry;

/**
 * Image::crop(): the form lets the user crop a picked image in the
 * browser, free or at a fixed ratio, before it uploads. The demo crops
 * product images to a square.
 */
final class ImageCropTest extends VectorTestCase
{
    public function testTheCropIsPublishedFreeOrAtItsRatioAndOnlyWhenAsked(): void
    {
        self::assertArrayNotHasKey('crop', Image::make('photo')->toArray()['props']);
        self::assertSame(['aspectRatio' => null], Image::make('photo')->crop()->toArray()['props']['crop']);
        self::assertSame(['aspectRatio' => 16 / 9], Image::make('photo')->crop(16 / 9)->toArray()['props']['crop']);

        $registry = $this->app->get(VectorRegistry::class);
        self::assertInstanceOf(VectorRegistry::class, $registry);
        $image = $registry->resource('products')->field('imageKey') ?? self::fail('products have no image');
        self::assertSame(['aspectRatio' => 1.0], $image['props']['crop']);
    }

    public function testARatioThatIsNotPositiveIsRefused(): void
    {
        foreach ([0.0, -1.5] as $ratio) {
            try {
                Image::make('photo')->crop($ratio);
                self::fail("took {$ratio}");
            } catch (\InvalidArgumentException $e) {
                self::assertSame('"photo": crop() needs a positive aspect ratio.', $e->getMessage());
            }
        }
    }
}
