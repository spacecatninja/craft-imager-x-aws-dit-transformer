<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\models;

/**
 * Everything a transform needs, independent of DIT's architecture. The URL builders turn it into a URL.
 *
 * Sizes are in pixels. Colors are arrays with `r`, `g` and `b` (0 to 255) and `alpha` (0 to 1).
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class TransformSpec
{
    // Public Properties
    // =========================================================================

    /**
     * The S3 bucket of the source image (Lambda).
     */
    public string $bucket = '';

    /**
     * The S3 key of the source image (Lambda).
     */
    public string $key = '';

    /**
     * The request path of the source image, starting with a slash and URL encoded (ECS).
     */
    public string $path = '';

    /**
     * The width of the source image, or 0 if it isn't known.
     */
    public int $sourceWidth = 0;

    /**
     * The height of the source image, or 0 if it isn't known.
     */
    public int $sourceHeight = 0;

    /**
     * The lowercase file extension of the source image.
     */
    public string $sourceExtension = '';

    /**
     * The modification time of the source image as a Unix timestamp, used for cache-busting.
     */
    public ?int $modified = null;

    /**
     * The area of the source image to crop before resizing, with `left`, `top`, `width` and `height`.
     */
    public ?array $crop = null;

    /**
     * The width to resize to.
     */
    public ?int $resizeWidth = null;

    /**
     * The height to resize to.
     */
    public ?int $resizeHeight = null;

    /**
     * How sharp fits the image in the resize size: `fill`, `cover`, `inside` or `contain`.
     */
    public string $fit = 'fill';

    /**
     * Sharp's gravity for `cover`, only used when the source size isn't known.
     */
    public ?string $position = null;

    /**
     * For letterbox, the size of the canvas the resized image is centered on, with `width` and `height`.
     */
    public ?array $canvas = null;

    /**
     * The letterbox color.
     */
    public ?array $canvasColor = null;

    /**
     * Padding as top, right, bottom and left.
     *
     * @var int[]
     */
    public array $pad = [0, 0, 0, 0];

    /**
     * The padding color.
     */
    public ?array $padColor = null;

    /**
     * The background color transparent areas are flattened onto.
     */
    public ?array $flatten = null;

    /**
     * The width of the transformed image.
     */
    public int $outputWidth = 0;

    /**
     * The height of the transformed image.
     */
    public int $outputHeight = 0;

    /**
     * The output format: `jpeg`, `png`, `webp`, `gif`, `avif` or `tiff`.
     */
    public string $format = 'jpeg';

    /**
     * The quality for JPEG, WebP and AVIF.
     */
    public ?int $quality = null;

    /**
     * The zlib compression level for PNG.
     */
    public ?int $compressionLevel = null;

    /**
     * Whether JPEG and PNG are progressive.
     */
    public bool $progressive = false;

    /**
     * Whether to remove EXIF, XMP and IPTC metadata.
     */
    public bool $stripExif = false;

    /**
     * Whether to convert to sRGB and replace the color profile.
     */
    public bool $stripIcc = false;

    /**
     * Whether only the first frame of an animated source image should be used.
     */
    public bool $singleFrame = false;

    /**
     * Effects: `grayscale`, `negate`, `normalize` and `sharpen` (true), `blur` (sigma), `tint` (color),
     * and `modulate` (array with `brightness`, `saturation` and `hue`).
     */
    public array $effects = [];

    /**
     * A watermark, with `bucket`, `key`, `widthRatio`, `heightRatio`, `alpha`, `left` and `top`.
     */
    public ?array $watermark = null;

    /**
     * Params that are passed straight to DIT.
     */
    public array $transformerParams = [];

    /**
     * Warnings about parts of the transform that couldn't be done, to be logged.
     *
     * @var string[]
     */
    public array $warnings = [];

    // Public Methods
    // =========================================================================

    /**
     * Whether the source image's size is known.
     */
    public function hasSourceSize(): bool
    {
        return $this->sourceWidth > 0 && $this->sourceHeight > 0;
    }

    /**
     * Whether the image is padded.
     */
    public function hasPad(): bool
    {
        return array_sum($this->pad) > 0;
    }
}
