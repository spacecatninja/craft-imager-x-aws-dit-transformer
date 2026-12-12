<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\helpers;

use Craft;
use craft\awss3\Fs as AwsS3Fs;
use craft\elements\Asset;
use craft\helpers\App;

use spacecatninja\awsdittransformer\models\DitProfile;
use spacecatninja\awsdittransformer\models\TransformSpec;
use spacecatninja\imagerx\exceptions\ImagerException;
use spacecatninja\imagerx\helpers\ImagerHelpers;

use function SSNepenthe\ColorUtils\color;

/**
 * Helpers that need Craft: source images, colors, effects and watermarks.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class DitHelpers
{
    // Public Methods
    // =========================================================================

    /**
     * Resolves an environment variable or alias, and always returns a string.
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function parseEnvString(mixed $value): string
    {
        $parsed = App::parseEnv(\is_string($value) ? $value : null);

        return \is_string($parsed) ? $parsed : '';
    }

    /**
     * Sets the source image's location, size, file extension and modification time on the spec.
     *
     * @param TransformSpec $spec
     * @param Asset|string  $image
     * @param DitProfile    $profile
     *
     * @throws ImagerException
     */
    public static function populateSource(TransformSpec $spec, Asset|string $image, DitProfile $profile): void
    {
        if ($profile->architecture === DitProfile::ARCHITECTURE_LAMBDA) {
            self::populateLambdaSource($spec, $image, $profile);
        } else {
            self::populateEcsSource($spec, $image, $profile);
        }

        [$spec->sourceWidth, $spec->sourceHeight] = self::getSourceSize($image);

        if ($image instanceof Asset) {
            $spec->sourceExtension = strtolower($image->getExtension());

            if ($profile->cacheBust && $image->dateModified !== null) {
                $spec->modified = $image->dateModified->getTimestamp();
            }
        } else {
            $spec->sourceExtension = strtolower(pathinfo((string)parse_url($image, PHP_URL_PATH), PATHINFO_EXTENSION));
        }
    }

    /**
     * Returns the bucket and key of an asset in an AWS S3 volume, or null if it's in another kind of volume.
     *
     * @param Asset $asset
     *
     * @return array|null The location, with `bucket` and `key`.
     */
    public static function getS3Location(Asset $asset): ?array
    {
        try {
            $fs = $asset->getVolume()->getFs();
        } catch (\Throwable $throwable) {
            Craft::error('Could not get filesystem from image: ' . $throwable->getMessage(), __METHOD__);

            return null;
        }

        if (!$fs instanceof AwsS3Fs) {
            return null;
        }

        return [
            'bucket' => self::parseEnvString($fs->bucket),
            'key' => self::getAssetKey($asset),
        ];
    }

    /**
     * Returns the key of an asset in its bucket: the filesystem's subfolder, the volume's subpath and the asset's path.
     *
     * @param Asset $asset
     *
     * @return string
     */
    public static function getAssetKey(Asset $asset): string
    {
        $parts = [];

        try {
            $volume = $asset->getVolume();
            $fs = $volume->getFs();
            $parts[] = self::parseEnvString($fs->subfolder ?? '');
            $parts[] = self::parseEnvString($volume->getSubpath() ?? '');
        } catch (\Throwable $throwable) {
            Craft::error('Could not get filesystem from image: ' . $throwable->getMessage(), __METHOD__);
        }

        $parts[] = $asset->getPath();

        return (string)preg_replace('#/+#', '/', trim(implode('/', $parts), '/'));
    }

    /**
     * Returns the URL encoded path of an image's URL, starting with a slash.
     *
     * @param Asset|string $image
     *
     * @return string|null Null if the asset has no URL.
     */
    public static function getUrlPath(Asset|string $image): ?string
    {
        $url = $image instanceof Asset ? $image->getUrl() : $image;

        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (!\is_string($path) || $path === '') {
            return null;
        }

        return '/' . self::encodePath(rawurldecode($path));
    }

    /**
     * URL encodes each segment of a path, leaving the slashes alone.
     *
     * @param string $path
     *
     * @return string
     */
    public static function encodePath(string $path): string
    {
        $segments = explode('/', trim($path, '/'));

        return implode('/', array_map(static fn(string $segment): string => rawurlencode($segment), $segments));
    }

    /**
     * URL encodes an S3 key for the ECS architecture's request path. DIT uses the path as the key without decoding
     * it, so characters that are valid in a path are left as they are. Keys that still need encoding can't be fetched.
     *
     * @param string $key
     *
     * @return string
     */
    public static function encodeS3KeyPath(string $key): string
    {
        $safe = ['%21' => '!', '%24' => '$', '%26' => '&', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*', '%2B' => '+', '%2C' => ',', '%3A' => ':', '%3B' => ';', '%3D' => '=', '%40' => '@'];

        return strtr(self::encodePath($key), $safe);
    }

    /**
     * Returns the size of an image, or zeros if it isn't known. Paths are looked up in the webroot.
     *
     * @param Asset|string $image
     *
     * @return int[]
     */
    public static function getSourceSize(Asset|string $image): array
    {
        if ($image instanceof Asset) {
            return [(int)$image->getWidth(), (int)$image->getHeight()];
        }

        if (preg_match('#^(https?:)?//#i', $image)) {
            return [0, 0];
        }

        $imageInfo = @getimagesize(App::parseEnv('@webroot') . '/' . ltrim(rawurldecode($image), '/'));

        if (\is_array($imageInfo)) {
            return [(int)$imageInfo[0], (int)$imageInfo[1]];
        }

        return [0, 0];
    }

    /**
     * Parses a color into an array with `r`, `g`, `b` (0 to 255) and `alpha` (0 to 1).
     *
     * @param string     $color
     * @param float|null $opacity Overrides the color's own alpha.
     *
     * @return array|null Null if the color couldn't be parsed.
     */
    public static function parseColor(string $color, ?float $opacity = null): ?array
    {
        if (strtolower(trim($color)) === 'transparent') {
            return ['r' => 0, 'g' => 0, 'b' => 0, 'alpha' => 0];
        }

        try {
            $rgb = color($color)->getRgb();
        } catch (\Throwable $throwable) {
            Craft::warning('Could not parse color "' . $color . '": ' . $throwable->getMessage(), __METHOD__);

            return null;
        }

        return [
            'r' => (int)round($rgb->getRed()),
            'g' => (int)round($rgb->getGreen()),
            'b' => (int)round($rgb->getBlue()),
            'alpha' => (float)($opacity ?? $rgb->getAlpha()),
        ];
    }

    /**
     * Converts Imager X effects to their sharp equivalents. Effects without one are left out.
     *
     * @param array $effects
     *
     * @return array
     */
    public static function getEffects(array $effects): array
    {
        $r = [];

        if (!empty($effects['grayscale']) || !empty($effects['greyscale'])) {
            $r['grayscale'] = true;
        }

        if (!empty($effects['negative'])) {
            $r['negate'] = true;
        }

        if (!empty($effects['normalize'])) {
            $r['normalize'] = true;
        }

        if (!empty($effects['sharpen'])) {
            $r['sharpen'] = true;
        }

        if (isset($effects['blur']) && $effects['blur'] !== false) {
            $sigma = is_numeric($effects['blur']) ? (float)$effects['blur'] : 1.0;
            $r['blur'] = max(0.3, min(1000.0, $sigma));
        }

        $tint = $effects['colorize'] ?? $effects['tint'] ?? null;

        if (\is_array($tint)) {
            $tint = $tint[0] ?? null;
        }

        if (\is_string($tint) && ($color = self::parseColor($tint)) !== null) {
            $r['tint'] = $color;
        }

        if (isset($effects['modulate']) && \is_array($effects['modulate']) && \count($effects['modulate']) === 3) {
            [$brightness, $saturation, $hue] = array_map('floatval', array_values($effects['modulate']));

            // Imagick's percentages, where 100 is unchanged and a hue of 0 or 200 is a half turn
            $r['modulate'] = [
                'brightness' => $brightness / 100,
                'saturation' => $saturation / 100,
                'hue' => (int)round(($hue - 100) * 1.8),
            ];
        }

        return $r;
    }

    /**
     * Converts an Imager X watermark to DIT's `overlayWith` (Lambda only). The watermark image must be an asset in an
     * AWS S3 volume. Its size is relative to the resized image, in whole percent, so it may be slightly off.
     *
     * @param array         $watermark
     * @param TransformSpec $spec
     *
     * @return array|null Null, with a warning on the spec, if the watermark can't be used.
     */
    public static function getWatermark(array $watermark, TransformSpec $spec): ?array
    {
        $image = $watermark['image'] ?? null;

        if ($image !== null && !$image instanceof Asset) {
            $image = ImagerHelpers::getTransformableFromConfigSetting($image);
        }

        $location = $image instanceof Asset ? self::getS3Location($image) : null;

        if ($location === null) {
            $spec->warnings[] = 'The watermark was left out, its image must be an asset in an AWS S3 volume.';

            return null;
        }

        $baseWidth = $spec->resizeWidth ?? $spec->crop['width'] ?? $spec->sourceWidth;
        $baseHeight = $spec->resizeHeight ?? $spec->crop['height'] ?? $spec->sourceHeight;

        if ($baseWidth <= 0 || $baseHeight <= 0) {
            $spec->warnings[] = 'The watermark was left out, the size of the image is not known.';

            return null;
        }

        $width = (int)($watermark['width'] ?? 0);
        $height = (int)($watermark['height'] ?? 0);
        $widthRatio = $width > 0 ? max(1, min(100, (int)round($width / $baseWidth * 100))) : null;
        $heightRatio = $height > 0 ? max(1, min(100, (int)round($height / $baseHeight * 100))) : null;

        // DIT's alpha is transparency in percent
        $alpha = isset($watermark['opacity']) ? max(0, min(100, (int)round((1 - (float)$watermark['opacity']) * 100))) : 0;

        [$left, $top] = self::getWatermarkPosition($watermark['position'] ?? [], $image, $spec, $baseWidth, $baseHeight, $widthRatio, $heightRatio);

        return [
            'bucket' => $location['bucket'],
            'key' => $location['key'],
            'widthRatio' => $widthRatio,
            'heightRatio' => $heightRatio,
            'alpha' => $alpha,
            'left' => $left,
            'top' => $top,
        ];
    }

    // Private Methods
    // =========================================================================

    /**
     * Sets the bucket and key for the Lambda architecture.
     *
     * @param TransformSpec $spec
     * @param Asset|string  $image
     * @param DitProfile    $profile
     *
     * @throws ImagerException
     */
    private static function populateLambdaSource(TransformSpec $spec, Asset|string $image, DitProfile $profile): void
    {
        if (!$image instanceof Asset) {
            throw new ImagerException(Craft::t('imager-x-aws-dit-transformer', 'The Lambda architecture of AWS DIT can only transform assets in AWS S3 volumes, not external URLs or local paths.'));
        }

        $location = self::getS3Location($image);

        if ($location === null && $profile->defaultBucket !== '') {
            $location = ['bucket' => $profile->defaultBucket, 'key' => self::getAssetKey($image)];
        }

        if ($location === null) {
            throw new ImagerException(Craft::t('imager-x-aws-dit-transformer', 'The asset "{filename}" is not in an AWS S3 volume. Set the profile\'s `defaultBucket` if its files are in a bucket.', ['filename' => $image->filename]));
        }

        $spec->bucket = $location['bucket'];
        $spec->key = $location['key'];
    }

    /**
     * Sets the request path for the ECS architecture.
     *
     * @param TransformSpec $spec
     * @param Asset|string  $image
     * @param DitProfile    $profile
     *
     * @throws ImagerException
     */
    private static function populateEcsSource(TransformSpec $spec, Asset|string $image, DitProfile $profile): void
    {
        if ($profile->sourcePath === DitProfile::SOURCE_PATH_URL) {
            $path = self::getUrlPath($image);

            if ($path === null) {
                throw new ImagerException(Craft::t('imager-x-aws-dit-transformer', 'The image has no URL to make the request path from.'));
            }
        } else {
            $location = $image instanceof Asset ? self::getS3Location($image) : null;

            if ($location === null) {
                throw new ImagerException(Craft::t('imager-x-aws-dit-transformer', 'Only assets in AWS S3 volumes can be transformed when the profile\'s `sourcePath` is `s3key`. Use `url` for other images, with an origin in DIT for their host.'));
            }

            $path = '/' . self::encodeS3KeyPath($location['key']);

            if (str_contains($path, '%')) {
                $spec->warnings[] = 'The ECS architecture of AWS DIT can not fetch files from S3 whose keys contain spaces, non-ASCII characters or characters that have to be URL encoded, so `' . $location['key'] . '` will probably return an error. Rename the file, or use the Lambda architecture.';
            }
        }

        $addPath = trim($profile->addPath, '/');

        $spec->path = $addPath !== '' ? '/' . self::encodePath($addPath) . $path : $path;
    }

    /**
     * Returns the watermark's position in the output image. DIT measures negative offsets from the right and bottom
     * edges, but can't place a watermark flush with them, so the position is calculated here when the watermark's
     * size is known.
     *
     * @param mixed         $position
     * @param Asset         $image
     * @param TransformSpec $spec
     * @param int           $baseWidth
     * @param int           $baseHeight
     * @param int|null      $widthRatio
     * @param int|null      $heightRatio
     *
     * @return int[] Left and top.
     */
    private static function getWatermarkPosition(mixed $position, Asset $image, TransformSpec $spec, int $baseWidth, int $baseHeight, ?int $widthRatio, ?int $heightRatio): array
    {
        $position = \is_array($position) ? $position : [];
        $fromRight = isset($position['left']) ? null : (int)($position['right'] ?? 10);
        $fromBottom = isset($position['top']) ? null : (int)($position['bottom'] ?? 10);

        // The watermark is resized to fit inside the ratios, like DIT does it
        $overlayWidth = (int)$image->getWidth();
        $overlayHeight = (int)$image->getHeight();

        if ($overlayWidth > 0 && $overlayHeight > 0) {
            $scale = min(
                $widthRatio !== null ? floor($baseWidth * $widthRatio / 100) / $overlayWidth : INF,
                $heightRatio !== null ? floor($baseHeight * $heightRatio / 100) / $overlayHeight : INF,
            );

            if (is_finite($scale)) {
                $overlayWidth = (int)round($overlayWidth * $scale);
                $overlayHeight = (int)round($overlayHeight * $scale);
            }

            $left = $fromRight !== null ? $spec->outputWidth - $fromRight - $overlayWidth : (int)$position['left'];
            $top = $fromBottom !== null ? $spec->outputHeight - $fromBottom - $overlayHeight : (int)$position['top'];

            return [max(0, $left), max(0, $top)];
        }

        return [
            $fromRight !== null ? -max(1, $fromRight) : (int)$position['left'],
            $fromBottom !== null ? -max(1, $fromBottom) : (int)$position['top'],
        ];
    }
}
