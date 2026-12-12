<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\helpers;

use spacecatninja\awsdittransformer\models\TransformSpec;
use spacecatninja\imagerx\models\ConfigModel;

/**
 * Output format and quality.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class FormatHelpers
{
    // Const Properties
    // =========================================================================

    /**
     * The formats DIT can create, on both architectures.
     */
    public const OUTPUT_FORMATS = ['jpeg', 'png', 'webp', 'gif', 'avif', 'tiff'];

    /**
     * Output formats that can be animated.
     */
    public const ANIMATED_FORMATS = ['gif', 'webp'];

    /**
     * Other names for the output formats.
     */
    public const FORMAT_ALIASES = [
        'jpg' => 'jpeg',
        'jpe' => 'jpeg',
        'jfif' => 'jpeg',
        'tif' => 'tiff',
    ];

    /**
     * File extensions for the output formats, where they differ from the format.
     */
    public const EXTENSIONS = [
        'jpeg' => 'jpg',
    ];

    // Public Methods
    // =========================================================================

    /**
     * Returns the output format, and a warning if a requested format couldn't be used. Without a requested
     * format, the source image's format is kept. Formats DIT can't create become PNG for SVG, and JPEG otherwise.
     *
     * @param string|null $requestedFormat
     * @param string      $sourceExtension
     *
     * @return array The format, and the warning or null.
     */
    public static function resolveFormat(?string $requestedFormat, string $sourceExtension): array
    {
        $isRequested = $requestedFormat !== null && $requestedFormat !== '';
        $format = self::normalizeFormat($isRequested ? $requestedFormat : $sourceExtension);

        if (\in_array($format, self::OUTPUT_FORMATS, true)) {
            return [$format, null];
        }

        $fallback = $format === 'svg' ? 'png' : 'jpeg';
        $warning = $isRequested ? 'DIT can not create `' . $format . '` images, `' . $fallback . '` was used instead.' : null;

        return [$fallback, $warning];
    }

    /**
     * Returns the format name for a format or file extension, ie `jpeg` for `JPG`.
     *
     * @param string $format
     *
     * @return string
     */
    public static function normalizeFormat(string $format): string
    {
        $format = strtolower($format);

        return self::FORMAT_ALIASES[$format] ?? $format;
    }

    /**
     * Sets quality, compression and interlacing for the spec's format, from the transform or the config.
     *
     * @param TransformSpec $spec
     * @param ConfigModel   $config
     * @param array         $transform
     */
    public static function applyOutputSettings(TransformSpec $spec, ConfigModel $config, array $transform): void
    {
        $interlace = $config->getSetting('interlace', $transform);
        $spec->progressive = $interlace !== false && $interlace !== 'none';

        match ($spec->format) {
            'jpeg' => $spec->quality = (int)$config->getSetting('jpegQuality', $transform),
            'webp' => $spec->quality = (int)$config->getSetting('webpQuality', $transform),
            'avif' => $spec->quality = (int)$config->getSetting('avifQuality', $transform),
            'png' => $spec->compressionLevel = (int)$config->getSetting('pngCompressionLevel', $transform),
            default => null,
        };

        // A static image is made from the first frame of an animated GIF
        $spec->singleFrame = $spec->sourceExtension === 'gif' && !\in_array($spec->format, self::ANIMATED_FORMATS, true);
    }

    /**
     * Returns the file extension for a format.
     *
     * @param string $format
     *
     * @return string
     */
    public static function getExtension(string $format): string
    {
        return self::EXTENSIONS[$format] ?? $format;
    }

    /**
     * Returns the mime type for a format.
     *
     * @param string $format
     *
     * @return string
     */
    public static function getMimeType(string $format): string
    {
        return 'image/' . $format;
    }
}
