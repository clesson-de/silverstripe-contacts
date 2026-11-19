<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Tests;

use Clesson\Silverstripe\Contacts\Helpers\AvatarCrop;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies normalized crop geometry independently of the CMS and database.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Tests
 */
class AvatarCropTest extends TestCase
{
    /** Portrait and landscape coordinates map to square source-pixel bounds. */
    public function testPixelCoordinates(): void
    {
        self::assertSame([100, 0, 200], AvatarCrop::pixels(['x' => 0.25, 'y' => 0, 'size' => 1], 400, 200));
        self::assertSame([0, 100, 200], AvatarCrop::pixels(['x' => 0, 'y' => 0.25, 'size' => 1], 200, 400));
        self::assertSame([150, 50, 100], AvatarCrop::pixels(['x' => 0.375, 'y' => 0.25, 'size' => 0.5], 400, 200));
    }

    /** Decimal storage and subpixel rounding never introduce padded edges. */
    public function testRoundingAtImageEdge(): void
    {
        self::assertSame([150, 0, 151], AvatarCrop::pixels(['x' => 0.5, 'y' => 0, 'size' => 1], 301, 151));
    }

    /** Invalid input is rejected rather than silently producing another crop. */
    #[DataProvider('invalidCrops')]
    public function testInvalidCrop(array $crop, int $width = 400, int $height = 200): void
    {
        $this->expectException(InvalidArgumentException::class);
        AvatarCrop::pixels($crop, $width, $height);
    }

    /** Covers malformed JSON shapes, bounds and unavailable image dimensions. */
    public static function invalidCrops(): array
    {
        return [
            'missing' => [[]],
            'numeric string' => [['x' => '0', 'y' => 0, 'size' => 1]],
            'nan' => [['x' => NAN, 'y' => 0, 'size' => 1]],
            'infinity' => [['x' => 0, 'y' => INF, 'size' => 1]],
            'negative' => [['x' => -0.1, 'y' => 0, 'size' => 1]],
            'empty square' => [['x' => 0, 'y' => 0, 'size' => 0.0]],
            'too large' => [['x' => 0, 'y' => 0, 'size' => 1.1]],
            'off image' => [['x' => 0.9, 'y' => 0, 'size' => 1]],
            'no dimensions' => [['x' => 0, 'y' => 0, 'size' => 1], 0, 0],
        ];
    }
}
