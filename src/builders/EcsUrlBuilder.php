<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\builders;

use spacecatninja\awsdittransformer\models\DitProfile;
use spacecatninja\awsdittransformer\models\TransformSpec;

/**
 * Builds URLs for DIT's ECS architecture: the image path, with transformations as query params.
 *
 * DIT validates every transformation and silently drops invalid ones, so values must be exact: whole numbers,
 * no unknown keys, and colors in a format DIT accepts. It always crops before resizing, which is what the spec
 * expects. It has no padding, watermarks that work with resizing, negate, modulate or a way to use only the first
 * frame of an animated GIF, and resizes to at most 4000 pixels.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class EcsUrlBuilder implements UrlBuilderInterface
{
    // Const Properties
    // =========================================================================

    /**
     * DIT's largest resize width and height.
     */
    public const MAX_SIZE = 4000;

    /**
     * Effects the ECS architecture supports.
     */
    public const SUPPORTED_EFFECTS = ['grayscale', 'normalize', 'sharpen', 'blur', 'tint'];

    /**
     * Formats that take a `quality`. PNG does too, but it then makes a palette image.
     */
    public const QUALITY_FORMATS = ['jpeg', 'webp', 'avif'];

    /**
     * Source formats the ECS architecture can read. DIT also accepts the Content-Type `image/heif`, but sharp's
     * prebuilt binaries can't decode HEVC, which most HEIF and all HEIC files use.
     */
    public const SOURCE_FORMATS = ['jpeg', 'png', 'webp', 'tiff', 'gif', 'avif', 'svg'];

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function getSourceFormats(): array
    {
        return self::SOURCE_FORMATS;
    }

    /**
     * @inheritdoc
     */
    public function prepareSpec(TransformSpec $spec): void
    {
        if ($spec->hasPad()) {
            $spec->warnings[] = 'The ECS architecture of AWS DIT does not support padding, `pad` was ignored.';
            $spec->outputWidth -= $spec->pad[1] + $spec->pad[3];
            $spec->outputHeight -= $spec->pad[0] + $spec->pad[2];
            $spec->pad = [0, 0, 0, 0];
        }

        // Without padding, the image is contained in the letterbox by sharp. It may be enlarged even
        // if `allowUpscale` is off.
        if ($spec->canvas !== null) {
            $spec->resizeWidth = $spec->canvas['width'];
            $spec->resizeHeight = $spec->canvas['height'];
            $spec->fit = 'contain';
            $spec->canvas = null;
        }

        if ($spec->watermark !== null) {
            $spec->warnings[] = 'The ECS architecture of AWS DIT does not support watermarks on resized images, `watermark` was ignored.';
            $spec->watermark = null;
        }

        $unsupportedEffects = array_diff(array_keys($spec->effects), self::SUPPORTED_EFFECTS);

        if ($unsupportedEffects !== []) {
            $spec->warnings[] = 'The ECS architecture of AWS DIT does not support the effects `' . implode('`, `', $unsupportedEffects) . '`, they were ignored.';
            $spec->effects = array_intersect_key($spec->effects, array_flip(self::SUPPORTED_EFFECTS));
        }

        if ($spec->singleFrame) {
            $spec->warnings[] = 'The ECS architecture of AWS DIT can not make a ' . $spec->format . ' from only the first frame of a GIF. If the GIF is animated, all its frames are output.';
        }

        // DIT only supports gravity in smart crop
        $spec->position = null;

        $this->limitSize($spec);
    }

    /**
     * @inheritdoc
     */
    public function getUrl(TransformSpec $spec, DitProfile $profile): string
    {
        $params = $this->getParams($spec);

        if ($profile->policyId !== '') {
            $params['policyId'] = $profile->policyId;
        }

        // DIT ignores params it doesn't know, but they're part of CloudFront's cache key
        if ($spec->modified !== null) {
            $params['v'] = $spec->modified;
        }

        $query = [];

        foreach ($params as $key => $value) {
            $query[] = $key . '=' . $this->encodeValue($value);
        }

        return rtrim($profile->distributionUrl, '/') . $spec->path . ($query !== [] ? '?' . implode('&', $query) : '');
    }

    /**
     * Returns the URL transformations. DIT counts these together with the ones in its transformation policy,
     * and drops the last ones if there are more than 10, so the most important come first.
     *
     * @param TransformSpec $spec
     *
     * @return array
     */
    public function getParams(TransformSpec $spec): array
    {
        $params = [];

        if ($spec->resizeWidth !== null) {
            $params['resize.width'] = $spec->resizeWidth;
        }

        if ($spec->resizeHeight !== null) {
            $params['resize.height'] = $spec->resizeHeight;
        }

        if ($params !== []) {
            $params['resize.fit'] = $spec->fit;

            if ($spec->fit === 'contain' && $spec->canvasColor !== null) {
                $params['resize.background'] = $this->getHexColor($spec->canvasColor);
            }
        }

        // DIT's extract takes the corners, not the size
        if ($spec->crop !== null) {
            $params['extract'] = [
                $spec->crop['left'],
                $spec->crop['top'],
                $spec->crop['left'] + $spec->crop['width'],
                $spec->crop['top'] + $spec->crop['height'],
            ];
        }

        $params['format'] = $spec->format;

        if ($spec->quality !== null && \in_array($spec->format, self::QUALITY_FORMATS, true)) {
            $params['quality'] = max(1, min(100, $spec->quality));
        }

        // A hex color here makes DIT fail, but an rgb list works
        if ($spec->flatten !== null) {
            $params['flatten'] = [$spec->flatten['r'], $spec->flatten['g'], $spec->flatten['b']];
        }

        // DIT strips even if they're false, so they're only sent when true
        if ($spec->stripExif) {
            $params['stripExif'] = true;
        }

        if ($spec->stripIcc) {
            $params['stripIcc'] = true;
        }

        foreach ($spec->effects as $effect => $value) {
            $params[$effect] = $effect === 'tint' ? $this->getHexColor($value) : $value;
        }

        foreach ($spec->transformerParams as $key => $value) {
            if (\is_array($value) && !array_is_list($value)) {
                foreach ($value as $subKey => $subValue) {
                    $params[$key . '.' . $subKey] = $subValue;
                }
            } else {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    // Private Methods
    // =========================================================================

    /**
     * Makes the resize size fit within DIT's maximum.
     *
     * @param TransformSpec $spec
     */
    private function limitSize(TransformSpec $spec): void
    {
        $largest = max($spec->resizeWidth ?? 0, $spec->resizeHeight ?? 0);

        if ($largest <= self::MAX_SIZE) {
            return;
        }

        $scale = self::MAX_SIZE / $largest;

        if ($spec->resizeWidth !== null) {
            $spec->resizeWidth = max(1, min(self::MAX_SIZE, (int)round($spec->resizeWidth * $scale)));
        }

        if ($spec->resizeHeight !== null) {
            $spec->resizeHeight = max(1, min(self::MAX_SIZE, (int)round($spec->resizeHeight * $scale)));
        }

        $spec->outputWidth = $spec->resizeWidth ?? (int)round($spec->outputWidth * $scale);
        $spec->outputHeight = $spec->resizeHeight ?? (int)round($spec->outputHeight * $scale);
        $spec->warnings[] = 'The ECS architecture of AWS DIT can resize images to at most ' . self::MAX_SIZE . ' pixels, the transform was made smaller.';
    }

    /**
     * Returns a color as `#rrggbbaa`. DIT's color lists can't be fully transparent.
     *
     * @param array $color
     *
     * @return string
     */
    private function getHexColor(array $color): string
    {
        return sprintf('#%02x%02x%02x%02x', $color['r'], $color['g'], $color['b'], (int)round(($color['alpha'] ?? 1) * 255));
    }

    /**
     * Encodes a param value. Lists become comma separated, with brackets if they have one item, which is how DIT
     * recognizes them.
     *
     * @param mixed $value
     *
     * @return string
     */
    private function encodeValue(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return '';
        }

        if (\is_array($value)) {
            $items = array_map(fn(mixed $item): string => $this->encodeValue($item), array_values($value));

            return \count($items) === 1 ? '%5B' . $items[0] . '%5D' : implode(',', $items);
        }

        if (\is_float($value)) {
            return rawurlencode(rtrim(rtrim(sprintf('%.4F', $value), '0'), '.'));
        }

        return rawurlencode((string)$value);
    }
}
