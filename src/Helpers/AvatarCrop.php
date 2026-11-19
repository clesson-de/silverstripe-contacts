<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Helpers;

use Clesson\Silverstripe\Contacts\Models\Contact;
use InvalidArgumentException;
use SilverStripe\Assets\Image;
use SilverStripe\Assets\Image_Backend;
use SilverStripe\Assets\Storage\AssetContainer;

/**
 * Renders contact-local square crops without modifying the original image.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Helpers
 */
class AvatarCrop
{
    /**
     * Converts normalized coordinates to an in-bounds square in oriented image pixels.
     *
     * @param array{x: float|int, y: float|int, size: float|int} $crop
     * @return array{int, int, int} Left, top and side length.
     */
    public static function pixels(array $crop, int $width, int $height): array
    {
        self::validateNumbers($crop);
        $side = (int) round($crop['size'] * min($width, $height));
        $left = (int) round($crop['x'] * $width);
        $top = (int) round($crop['y'] * $height);
        if ($width < 1 || $height < 1 || $side < 1
            || $left + $side > $width + 1 || $top + $side > $height + 1
        ) {
            throw new InvalidArgumentException('Avatar crop exceeds image bounds.');
        }
        return [min($left, $width - $side), min($top, $height - $side), $side];
    }

    /**
     * Rejects missing, non-numeric and non-finite coordinates before image processing.
     */
    private static function validateNumbers(array $crop): void
    {
        foreach (['x', 'y', 'size'] as $key) {
            $value = $crop[$key] ?? null;
            if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)
                || $value < 0 || $value > 1 || ($key === 'size' && $value <= 0)
            ) {
                throw new InvalidArgumentException('Invalid avatar crop coordinates.');
            }
        }
    }

    /**
     * Creates a cached variant shared by the editor and contact list previews.
     */
    public static function image(Contact $contact, int $size): ?AssetContainer
    {
        $image = $contact->Avatar();
        if (!$image->exists() || !$image->canView()) {
            return null;
        }
        if (!$contact->getField(Contact::AVATAR_CROP_SIZE)) {
            return $image->Fill($size, $size);
        }
        $pixels = self::pixels(self::coordinates($contact), $image->getWidth(), $image->getHeight());
        return self::render($image, $pixels, $size);
    }

    /**
     * Reads optional crop metadata, using size zero as the legacy/no-crop marker.
     *
     * @return array{x: float, y: float, size: float}
     */
    public static function coordinates(Contact $contact): array
    {
        return [
            'x' => (float) $contact->getField(Contact::AVATAR_CROP_X),
            'y' => (float) $contact->getField(Contact::AVATAR_CROP_Y),
            'size' => (float) $contact->getField(Contact::AVATAR_CROP_SIZE),
        ];
    }

    /**
     * Includes crop coordinates and output size in the asset variant's cache key.
     *
     * @param array{int, int, int} $pixels
     */
    private static function render(Image $image, array $pixels, int $size): ?AssetContainer
    {
        [$left, $top, $side] = $pixels;
        $variant = 'ContactAvatar-' . implode('-', [$left, $top, $side, $size]);
        return $image->manipulateImage(
            $variant,
            static fn (Image_Backend $backend): ?Image_Backend =>
                $backend->crop($top, $left, $side, $side, 'top-left')?->resize($size, $size)
        );
    }
}
