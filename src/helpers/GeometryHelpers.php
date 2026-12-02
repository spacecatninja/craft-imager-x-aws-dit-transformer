<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\helpers;

use Imagine\Exception\InvalidArgumentException;
use Imagine\Image\Box;

use spacecatninja\awsdittransformer\models\TransformSpec;
use spacecatninja\imagerx\exceptions\ImagerException;
use spacecatninja\imagerx\helpers\ImagerHelpers;

/**
 * Calculates the crop area, resize size and output size of a transform.
 *
 * Sizes are calculated with Imager X' own helpers, so they match the `craft` transformer. Imager resizes and
 * then crops, while DIT is told which area of the source image to crop before resizing, so the crop area is
 * calculated in source pixels. This also makes focal points, `cropZoom` and `croponly` exact.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class GeometryHelpers
{
    // Const Properties
    // =========================================================================

    /**
     * Sharp's gravity names, by vertical and horizontal third of the image.
     */
    public const GRAVITIES = [
        0 => [0 => 'left top', 1 => 'top', 2 => 'right top'],
        1 => [0 => 'left', 1 => 'center', 2 => 'right'],
        2 => [0 => 'left bottom', 1 => 'bottom', 2 => 'right bottom'],
    ];

    // Public Methods
    // =========================================================================

    /**
     * Calculates the geometry of a transform, and sets it on the spec. The source size must already be set.
     *
     * @param TransformSpec $spec
     * @param array         $transform       A normalized Imager X transform.
     * @param bool          $allowUpscale
     * @param string        $defaultPosition The position to use when the transform has none, ie `50% 50%`.
     *
     * @throws ImagerException
     */
    public static function calculate(TransformSpec $spec, array $transform, bool $allowUpscale, string $defaultPosition): void
    {
        $mode = $transform['mode'] ?? 'crop';
        $width = isset($transform['width']) ? (int)$transform['width'] : null;
        $height = isset($transform['height']) ? (int)$transform['height'] : null;
        [$focalX, $focalY] = self::parsePosition($transform['position'] ?? $defaultPosition);

        $spec->pad = self::normalizePad($transform['pad'] ?? null);
        $padWidth = $spec->pad[1] + $spec->pad[3];
        $padHeight = $spec->pad[0] + $spec->pad[2];

        // Imager X' helpers expect whole numbers
        if ($width !== null) {
            $transform['width'] = $width;
        }

        if ($height !== null) {
            $transform['height'] = $height;
        }

        $transform['pad'] = $spec->pad;

        if (!$spec->hasSourceSize()) {
            self::calculateWithoutSourceSize($spec, $mode, $width, $height, $padWidth, $padHeight, $focalX, $focalY);

            return;
        }

        $sourceWidth = $spec->sourceWidth;
        $sourceHeight = $spec->sourceHeight;

        // Not resized
        if ($width === null && $height === null) {
            $spec->outputWidth = $sourceWidth + $padWidth;
            $spec->outputHeight = $sourceHeight + $padHeight;

            return;
        }

        $hasBoth = $width !== null && $height !== null;

        try {
            $originalSize = new Box($sourceWidth, $sourceHeight);

            if ($mode === 'croponly') {
                $cropSize = ImagerHelpers::getCropSize($originalSize, $transform, $allowUpscale);
                $areaWidth = min($cropSize->getWidth(), $sourceWidth);
                $areaHeight = min($cropSize->getHeight(), $sourceHeight);

                $spec->crop = self::getPositionedArea($sourceWidth, $sourceHeight, $areaWidth, $areaHeight, $focalX, $focalY);
                $innerWidth = $areaWidth;
                $innerHeight = $areaHeight;
            } elseif ($mode === 'fit' || ($mode === 'letterbox' && !$hasBoth)) {
                $transform['mode'] = 'fit';
                $resizeSize = ImagerHelpers::getResizeSize($originalSize, $transform, $allowUpscale);
                [$innerWidth, $innerHeight] = self::setResize($spec, $resizeSize->getWidth(), $resizeSize->getHeight());
            } elseif ($mode === 'letterbox') {
                $resizeSize = ImagerHelpers::getResizeSize($originalSize, $transform, $allowUpscale);
                self::setResize($spec, $resizeSize->getWidth(), $resizeSize->getHeight());

                $innerWidth = max(1, $width - $padWidth);
                $innerHeight = max(1, $height - $padHeight);
                $spec->canvas = ['width' => $innerWidth, 'height' => $innerHeight];
            } elseif ($mode === 'stretch' && $hasBoth) {
                $resizeSize = ImagerHelpers::getResizeSize($originalSize, $transform, $allowUpscale);
                [$innerWidth, $innerHeight] = self::setResize($spec, $resizeSize->getWidth(), $resizeSize->getHeight());
            } else {
                // `crop`, which is the default, and `stretch` with only one size
                $cropSize = ImagerHelpers::getCropSize($originalSize, $transform, $allowUpscale);
                $zoom = max(1.0, ImagerHelpers::getCropZoomFactor($transform));

                if ($hasBoth || $zoom > 1.0) {
                    $spec->crop = self::getCropArea($sourceWidth, $sourceHeight, $cropSize->getWidth() / $cropSize->getHeight(), $zoom, $focalX, $focalY);
                }

                [$innerWidth, $innerHeight] = self::setResize($spec, $cropSize->getWidth(), $cropSize->getHeight());
            }
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw new ImagerException($invalidArgumentException->getMessage(), $invalidArgumentException->getCode(), $invalidArgumentException);
        }

        $spec->outputWidth = $innerWidth + $padWidth;
        $spec->outputHeight = $innerHeight + $padHeight;
    }

    /**
     * Returns the largest area of the source image with the given aspect ratio, made smaller by the zoom factor,
     * and centered on the focal point as far as the source image allows. Returns null if it's the whole image.
     *
     * @param int   $sourceWidth
     * @param int   $sourceHeight
     * @param float $aspectRatio
     * @param float $zoom
     * @param float $focalX       Horizontal position, in percent.
     * @param float $focalY       Vertical position, in percent.
     *
     * @return array|null The area, with `left`, `top`, `width` and `height`.
     */
    public static function getCropArea(int $sourceWidth, int $sourceHeight, float $aspectRatio, float $zoom, float $focalX, float $focalY): ?array
    {
        if ($sourceWidth / $sourceHeight > $aspectRatio) {
            $areaWidth = $sourceHeight * $aspectRatio;
            $areaHeight = $sourceHeight;
        } else {
            $areaWidth = $sourceWidth;
            $areaHeight = $sourceWidth / $aspectRatio;
        }

        $areaWidth = (int)max(1, min($sourceWidth, round($areaWidth / $zoom)));
        $areaHeight = (int)max(1, min($sourceHeight, round($areaHeight / $zoom)));

        return self::getPositionedArea($sourceWidth, $sourceHeight, $areaWidth, $areaHeight, $focalX, $focalY);
    }

    /**
     * Centers an area on the focal point, keeping it inside the source image. Returns null if it's the whole image.
     *
     * @param int   $sourceWidth
     * @param int   $sourceHeight
     * @param int   $areaWidth
     * @param int   $areaHeight
     * @param float $focalX       Horizontal position, in percent.
     * @param float $focalY       Vertical position, in percent.
     *
     * @return array|null The area, with `left`, `top`, `width` and `height`.
     */
    public static function getPositionedArea(int $sourceWidth, int $sourceHeight, int $areaWidth, int $areaHeight, float $focalX, float $focalY): ?array
    {
        if ($areaWidth >= $sourceWidth && $areaHeight >= $sourceHeight) {
            return null;
        }

        $left = (int)round($sourceWidth * $focalX / 100 - $areaWidth / 2);
        $top = (int)round($sourceHeight * $focalY / 100 - $areaHeight / 2);

        return [
            'left' => max(0, min($left, $sourceWidth - $areaWidth)),
            'top' => max(0, min($top, $sourceHeight - $areaHeight)),
            'width' => $areaWidth,
            'height' => $areaHeight,
        ];
    }

    /**
     * Parses an Imager X position, ie `50 50` or `20% 80%`, into horizontal and vertical percentages.
     *
     * @param mixed $position
     *
     * @return float[]
     */
    public static function parsePosition(mixed $position): array
    {
        $parts = preg_split('/\s+/', trim(str_replace('%', '', (string)$position))) ?: [];

        $x = isset($parts[0]) && is_numeric($parts[0]) ? (float)$parts[0] : 50.0;
        $y = isset($parts[1]) && is_numeric($parts[1]) ? (float)$parts[1] : 50.0;

        return [max(0.0, min(100.0, $x)), max(0.0, min(100.0, $y))];
    }

    /**
     * Returns the nearest of sharp's gravities to a position.
     *
     * @param float $focalX Horizontal position, in percent.
     * @param float $focalY Vertical position, in percent.
     *
     * @return string
     */
    public static function getGravity(float $focalX, float $focalY): string
    {
        $x = (int)round($focalX / 100 * 2);
        $y = (int)round($focalY / 100 * 2);

        return self::GRAVITIES[max(0, min(2, $y))][max(0, min(2, $x))];
    }

    /**
     * Returns padding as top, right, bottom and left.
     *
     * @param mixed $pad Padding normalized by Imager X.
     *
     * @return int[]
     */
    public static function normalizePad(mixed $pad): array
    {
        if (!\is_array($pad) || \count($pad) !== 4) {
            return [0, 0, 0, 0];
        }

        return array_map(static fn(mixed $value): int => max(0, (int)$value), array_values($pad));
    }

    // Private Methods
    // =========================================================================

    /**
     * Sets the resize size on the spec, and returns it.
     *
     * @param TransformSpec $spec
     * @param int           $width
     * @param int           $height
     *
     * @return int[]
     */
    private static function setResize(TransformSpec $spec, int $width, int $height): array
    {
        $spec->resizeWidth = max(1, $width);
        $spec->resizeHeight = max(1, $height);
        $spec->fit = 'fill';

        return [$spec->resizeWidth, $spec->resizeHeight];
    }

    /**
     * Without the source size, the transform's size is passed on and sharp is left to fit the image.
     * The output size is then the transform's size, which is only right for crop, stretch and letterbox.
     *
     * @param TransformSpec $spec
     * @param string        $mode
     * @param int|null      $width
     * @param int|null      $height
     * @param int           $padWidth
     * @param int           $padHeight
     * @param float         $focalX
     * @param float         $focalY
     */
    private static function calculateWithoutSourceSize(TransformSpec $spec, string $mode, ?int $width, ?int $height, int $padWidth, int $padHeight, float $focalX, float $focalY): void
    {
        $spec->outputWidth = $width ?? 0;
        $spec->outputHeight = $height ?? 0;

        if ($width === null && $height === null) {
            return;
        }

        $spec->resizeWidth = $width !== null ? max(1, $width - $padWidth) : null;
        $spec->resizeHeight = $height !== null ? max(1, $height - $padHeight) : null;

        if ($width === null || $height === null) {
            $spec->fit = 'cover';

            return;
        }

        $spec->fit = match ($mode) {
            'fit' => 'inside',
            'letterbox' => 'contain',
            'stretch' => 'fill',
            default => 'cover',
        };

        if ($spec->fit === 'cover') {
            $spec->position = self::getGravity($focalX, $focalY);
        }
    }
}
