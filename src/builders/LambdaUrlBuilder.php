<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer\builders;

use spacecatninja\awsdittransformer\helpers\FormatHelpers;
use spacecatninja\awsdittransformer\models\DitProfile;
use spacecatninja\awsdittransformer\models\TransformSpec;
use spacecatninja\imagerx\exceptions\ImagerException;

/**
 * Builds URLs for DIT's Lambda architecture: a base64 encoded JSON request with the bucket, key and sharp edits.
 *
 * DIT applies the edits in the order they're in, so `extract` comes before `resize` to crop the source image.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class LambdaUrlBuilder implements UrlBuilderInterface
{
    // Const Properties
    // =========================================================================

    /**
     * Source formats the Lambda architecture can read. It recognizes them by their S3 Content-Type or their first
     * bytes, and SVG only by its Content-Type.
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
        // The Lambda architecture can do everything in the spec.
    }

    /**
     * @inheritdoc
     *
     * @throws ImagerException
     */
    public function getUrl(TransformSpec $spec, DitProfile $profile): string
    {
        $request = [
            'bucket' => $spec->bucket,
            'key' => $spec->key,
            'edits' => $this->getEdits($spec),
        ];

        // DIT ignores keys it doesn't know, but they change the URL
        if ($spec->modified !== null) {
            $request['modified'] = $spec->modified;
        }

        try {
            $json = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $jsonException) {
            throw new ImagerException($jsonException->getMessage(), $jsonException->getCode(), $jsonException);
        }

        // DIT only recognizes standard base64, not base64url
        $path = '/' . base64_encode($json);
        $url = rtrim($profile->distributionUrl, '/') . $path;

        if ($profile->signatureKey !== '') {
            $url .= '?signature=' . hash_hmac('sha256', $path, $profile->signatureKey);
        }

        return $url;
    }

    /**
     * Returns the sharp edits.
     *
     * @param TransformSpec $spec
     *
     * @return array
     */
    public function getEdits(TransformSpec $spec): array
    {
        $edits = [];

        if ($spec->crop !== null) {
            $edits['extract'] = $spec->crop;
        }

        $resize = array_filter([
            'width' => $spec->resizeWidth,
            'height' => $spec->resizeHeight,
        ], static fn(?int $value): bool => $value !== null);

        if ($resize !== []) {
            $resize['fit'] = $spec->fit;

            if ($spec->position !== null) {
                $resize['position'] = $spec->position;
            }

            if ($spec->fit === 'contain' && $spec->canvasColor !== null) {
                $resize['background'] = $spec->canvasColor;
            }

            $edits['resize'] = $resize;
        }

        $extend = $this->getExtend($spec);

        if ($extend !== null) {
            $edits['extend'] = $extend;
        }

        if ($spec->flatten !== null) {
            $edits['flatten'] = ['background' => $spec->flatten];
        }

        foreach ($spec->effects as $effect => $value) {
            $edits[$effect] = $value;
        }

        if ($spec->watermark !== null) {
            $edits['overlayWith'] = $this->getOverlayWith($spec->watermark);
        }

        $edits['toFormat'] = $spec->format;
        $formatOptions = $this->getFormatOptions($spec);
        $edits[$spec->format] = $formatOptions !== [] ? $formatOptions : new \stdClass();

        if ($spec->stripExif) {
            $edits['stripExif'] = true;
        }

        if ($spec->stripIcc) {
            $edits['stripIcc'] = true;
        }

        // DIT doesn't always keep the frames of an animated GIF when it's converted to WebP, unless it's told to.
        // It ignores this for GIFs with only one frame.
        if ($spec->singleFrame) {
            $edits['animated'] = false;
        } elseif ($spec->sourceExtension === 'gif' && \in_array($spec->format, FormatHelpers::ANIMATED_FORMATS, true)) {
            $edits['animated'] = true;
        }

        return $this->mergeParams($edits, $spec->transformerParams);
    }

    // Private Methods
    // =========================================================================

    /**
     * Returns the `extend` edit, which adds padding, and the letterbox around a resized image.
     *
     * @param TransformSpec $spec
     *
     * @return array|null
     */
    private function getExtend(TransformSpec $spec): ?array
    {
        [$top, $right, $bottom, $left] = $spec->pad;
        $background = $spec->padColor;

        if ($spec->canvas !== null && $spec->resizeWidth !== null && $spec->resizeHeight !== null) {
            $extraWidth = max(0, $spec->canvas['width'] - $spec->resizeWidth);
            $extraHeight = max(0, $spec->canvas['height'] - $spec->resizeHeight);

            // Centered like Imager X does it
            $left += (int)floor($extraWidth / 2);
            $right += $extraWidth - (int)floor($extraWidth / 2);
            $top += (int)floor($extraHeight / 2);
            $bottom += $extraHeight - (int)floor($extraHeight / 2);

            if ($extraWidth > 0 || $extraHeight > 0) {
                $background = $spec->canvasColor ?? $background;
            }
        }

        if ($top + $right + $bottom + $left === 0) {
            return null;
        }

        return [
            'top' => $top,
            'bottom' => $bottom,
            'left' => $left,
            'right' => $right,
            'background' => $background ?? ['r' => 0, 'g' => 0, 'b' => 0, 'alpha' => 0],
        ];
    }

    /**
     * Returns the options for the output format.
     *
     * @param TransformSpec $spec
     *
     * @return array
     */
    private function getFormatOptions(TransformSpec $spec): array
    {
        return match ($spec->format) {
            'jpeg' => [
                'quality' => $spec->quality,
                'progressive' => $spec->progressive,
                'optimiseCoding' => true,
                'trellisQuantisation' => true,
                'overshootDeringing' => true,
            ],
            'png' => [
                'compressionLevel' => $spec->compressionLevel,
                'progressive' => $spec->progressive,
            ],
            'webp', 'avif' => [
                'quality' => $spec->quality,
            ],
            default => [],
        };
    }

    /**
     * Returns DIT's `overlayWith` edit for a watermark.
     *
     * @param array $watermark
     *
     * @return array
     */
    private function getOverlayWith(array $watermark): array
    {
        $overlay = [
            'bucket' => $watermark['bucket'],
            'key' => $watermark['key'],
        ];

        if ($watermark['widthRatio'] !== null) {
            $overlay['wRatio'] = $watermark['widthRatio'];
        }

        if ($watermark['heightRatio'] !== null) {
            $overlay['hRatio'] = $watermark['heightRatio'];
        }

        $overlay['alpha'] = $watermark['alpha'];
        $overlay['options'] = [
            'left' => $watermark['left'],
            'top' => $watermark['top'],
        ];

        return $overlay;
    }

    /**
     * Merges `transformerParams` into the edits. Objects are merged one level deep, so that ie
     * `resize: { kernel: 'nearest' }` adds to the resize options instead of replacing them.
     *
     * @param array $edits
     * @param array $params
     *
     * @return array
     */
    private function mergeParams(array $edits, array $params): array
    {
        foreach ($params as $key => $value) {
            if (isset($edits[$key]) && \is_array($edits[$key]) && \is_array($value) && !array_is_list($value)) {
                $edits[$key] = array_replace($edits[$key], $value);
            } else {
                $edits[$key] = $value;
            }
        }

        return $edits;
    }
}
