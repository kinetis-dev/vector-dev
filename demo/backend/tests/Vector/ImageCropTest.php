<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Vector\Fields\Image;
use Kinetis\Vector\Registry\VectorRegistry;

/**
 * Image::crop(): the form lets the user crop a picked image in the
 * browser before it uploads, choosing between the ratios the field lists
 * (null for a free crop). The demo offers products a square, 4:3 or a
 * free crop.
 */
final class ImageCropTest extends VectorTestCase
{
    public function testTheRatiosArePublishedInTheirOrderAndOnlyWhenAsked(): void
    {
        self::assertArrayNotHasKey('crop', Image::make('photo')->toArray()['props']);
        self::assertSame(['aspectRatios' => [null]], Image::make('photo')->crop()->toArray()['props']['crop']);
        self::assertSame(['aspectRatios' => [null]], Image::make('photo')->crop([null])->toArray()['props']['crop']);
        self::assertSame(['aspectRatios' => [16 / 9]], Image::make('photo')->crop([16 / 9])->toArray()['props']['crop']);
        // an int is stored as a float, and the order is kept
        self::assertSame(['aspectRatios' => [null, 1.0, 0.75]], Image::make('photo')->crop([null, 1, 3 / 4])->toArray()['props']['crop']);

        $registry = $this->app->get(VectorRegistry::class);
        self::assertInstanceOf(VectorRegistry::class, $registry);
        $image = $registry->resource('products')->field('imageKey') ?? self::fail('products have no image');
        self::assertSame(['aspectRatios' => [1.0, 4 / 3, null]], $image['props']['crop']);
    }

    /**
     * @return iterable<string, array{0: array<mixed>, 1: string}>
     */
    public static function refusedLists(): iterable
    {
        yield 'empty' => [[], '"photo": crop() needs at least one aspect ratio.'];
        yield 'zero' => [[0.0], '"photo": crop() needs a positive aspect ratio.'];
        yield 'zero int' => [[1, 0], '"photo": crop() needs a positive aspect ratio.'];
        yield 'negative' => [[-1.5], '"photo": crop() needs a positive aspect ratio.'];
        yield 'infinite' => [[INF], '"photo": crop() needs a positive aspect ratio.'];
        yield 'not a number' => [[NAN], '"photo": crop() needs a positive aspect ratio.'];
        yield 'string' => [['16:9'], '"photo": crop() takes a positive number or null for each aspect ratio.'];
        yield 'bool' => [[true], '"photo": crop() takes a positive number or null for each aspect ratio.'];
        yield 'duplicate ratio' => [[1.5, null, 1.5], '"photo": crop() lists the aspect ratio 1.5 twice.'];
        yield 'duplicate int and float' => [[1, 1.0], '"photo": crop() lists the aspect ratio 1 twice.'];
        yield 'duplicate free' => [[null, 2, null], '"photo": crop() lists the aspect ratio null twice.'];
    }

    /**
     * @param array<mixed> $ratios
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedLists')]
    public function testAListThatIsNotValidIsRefused(array $ratios, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        /** @psalm-suppress ArgumentTypeCoercion,InvalidArgument deliberately invalid */
        Image::make('photo')->crop($ratios); // @phpstan-ignore argument.type
    }
}
