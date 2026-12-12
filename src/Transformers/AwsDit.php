<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace SpaceCatNinja\AwsDitTransformer\Transformers;

use CraftCms\Cms\Asset\Elements\Asset;
use Illuminate\Support\Facades\Log;

use SpaceCatNinja\AwsDitTransformer\Builders\EcsUrlBuilder;
use SpaceCatNinja\AwsDitTransformer\Builders\LambdaUrlBuilder;
use SpaceCatNinja\AwsDitTransformer\Builders\UrlBuilderInterface;
use SpaceCatNinja\AwsDitTransformer\Data\DitProfile;
use SpaceCatNinja\AwsDitTransformer\Data\DitTransformedImageModel;
use SpaceCatNinja\AwsDitTransformer\Data\TransformSpec;
use SpaceCatNinja\AwsDitTransformer\Settings;
use SpaceCatNinja\AwsDitTransformer\Support\DitHelpers;
use SpaceCatNinja\AwsDitTransformer\Support\FormatHelpers;
use SpaceCatNinja\AwsDitTransformer\Support\GeometryHelpers;
use SpaceCatNinja\ImagerX\Data\ConfigModel;
use SpaceCatNinja\ImagerX\Exceptions\ImagerException;
use SpaceCatNinja\ImagerX\Services\ImagerService;
use SpaceCatNinja\ImagerX\Transformers\TransformerInterface;

use function CraftCms\Cms\t;

/**
 * Transforms images with Dynamic Image Transformation for Amazon CloudFront (AWS DIT).
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class AwsDit implements TransformerInterface
{
    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function transform(Asset|string $image, array $transforms): ?array
    {
        $transformedImages = [];

        foreach ($transforms as $transform) {
            $transformedImages[] = $this->getTransformedImage($image, $transform);
        }

        return $transformedImages;
    }

    // Private Methods
    // =========================================================================

    /**
     * Transforms one image.
     *
     * @param Asset|string $image
     * @param array        $transform
     *
     * @return DitTransformedImageModel
     *
     * @throws ImagerException
     */
    private function getTransformedImage(Asset|string $image, array $transform): DitTransformedImageModel
    {
        $config = ImagerService::getConfig();
        $transformerParams = $transform['transformerParams'] ?? [];
        $profile = $this->getProfile($config, $transformerParams);
        $builder = $this->getUrlBuilder($profile);

        unset($transformerParams['profile']);
        $transformerParams = array_merge($profile->defaultParams, $transformerParams);

        $spec = new TransformSpec();

        DitHelpers::populateSource($spec, $image, $profile);

        // Assets' Content-Type in S3 follows their extension. External URLs can have any, or none.
        if ($image instanceof Asset && !\in_array(FormatHelpers::normalizeFormat($spec->sourceExtension), $builder->getSourceFormats(), true)) {
            throw new ImagerException(t('The {architecture} architecture of AWS DIT can not read `{extension}` images. It can read {formats}.', [
                'architecture' => $profile->architecture === DitProfile::ARCHITECTURE_ECS ? 'ECS' : 'Lambda',
                'extension' => $spec->sourceExtension,
                'formats' => implode(', ', $builder->getSourceFormats()),
            ], 'imager-x-aws-dit-transformer'));
        }

        GeometryHelpers::calculate(
            $spec,
            $transform,
            (bool)$config->getSetting('allowUpscale', $transform),
            (string)$config->getSetting('position', $transform),
        );

        $this->applyColors($spec, $config, $transform);

        // Format, which `transformerParams` can override with `toFormat` or `format`
        $requestedFormat = $transformerParams['toFormat'] ?? $transformerParams['format'] ?? $transform['format'] ?? null;
        unset($transformerParams['toFormat'], $transformerParams['format']);

        [$spec->format, $formatWarning] = FormatHelpers::resolveFormat(\is_string($requestedFormat) ? $requestedFormat : null, $spec->sourceExtension);

        if ($formatWarning !== null) {
            $spec->warnings[] = $formatWarning;
        }

        FormatHelpers::applyOutputSettings($spec, $config, $transform);

        // Metadata. DIT keeps it all by default.
        if ($config->getSetting('removeMetadata', $transform)) {
            $spec->stripExif = true;
            $spec->stripIcc = !$config->getSetting('preserveColorProfiles', $transform);
        }

        if (isset($transform['effects']) && \is_array($transform['effects'])) {
            $spec->effects = DitHelpers::getEffects($transform['effects']);
        }

        if (isset($transform['watermark']) && \is_array($transform['watermark'])) {
            $spec->watermark = DitHelpers::getWatermark($transform['watermark'], $spec);
        }

        $spec->transformerParams = $transformerParams;

        $builder->prepareSpec($spec);

        foreach ($spec->warnings as $warning) {
            Log::warning($warning);
        }

        return new DitTransformedImageModel(
            $builder->getUrl($spec, $profile),
            $image,
            $spec->outputWidth,
            $spec->outputHeight,
            FormatHelpers::getExtension($spec->format),
            FormatHelpers::getMimeType($spec->format),
        );
    }

    /**
     * Returns the profile set in `transformerConfig` or `transformerParams`, or the default profile.
     *
     * @param ConfigModel $config
     * @param array       $transformerParams
     *
     * @return DitProfile
     *
     * @throws ImagerException
     */
    private function getProfile(ConfigModel $config, array $transformerParams): DitProfile
    {
        $settings = app(Settings::class);
        $name = $config->transformerConfig['profile'] ?? $transformerParams['profile'] ?? $settings->defaultProfile;

        if (!isset($settings->profiles[$name])) {
            $msg = t('AWS DIT profile "{profile}" does not exist.', ['profile' => $name], 'imager-x-aws-dit-transformer');
            Log::error($msg);
            throw new ImagerException($msg);
        }

        $profile = new DitProfile($settings->profiles[$name]);

        if ($profile->distributionUrl === '') {
            $msg = t('No `distributionUrl` was given for AWS DIT profile "{profile}". Set it to the URL of your DIT CloudFront distribution.', ['profile' => $name], 'imager-x-aws-dit-transformer');
            Log::error($msg);
            throw new ImagerException($msg);
        }

        return $profile;
    }

    /**
     * Returns the URL builder for the profile's architecture.
     *
     * @param DitProfile $profile
     *
     * @return UrlBuilderInterface
     *
     * @throws ImagerException
     */
    private function getUrlBuilder(DitProfile $profile): UrlBuilderInterface
    {
        return match ($profile->architecture) {
            DitProfile::ARCHITECTURE_LAMBDA => new LambdaUrlBuilder(),
            DitProfile::ARCHITECTURE_ECS => new EcsUrlBuilder(),
            default => throw new ImagerException(t('Unknown AWS DIT architecture "{architecture}", use `lambda` or `ecs`.', ['architecture' => $profile->architecture], 'imager-x-aws-dit-transformer')),
        };
    }

    /**
     * Sets the letterbox, padding and background colors.
     *
     * @param TransformSpec $spec
     * @param ConfigModel   $config
     * @param array         $transform
     */
    private function applyColors(TransformSpec $spec, ConfigModel $config, array $transform): void
    {
        $bgColor = (string)$config->getSetting('bgColor', $transform);
        $bgColor = $bgColor !== '' && $bgColor !== 'transparent' ? DitHelpers::parseColor($bgColor) : null;

        if (($transform['mode'] ?? 'crop') === 'letterbox') {
            $letterbox = $config->getSetting('letterbox', $transform);
            $letterbox = \is_array($letterbox) ? $letterbox : [];
            $opacity = isset($letterbox['opacity']) ? (float)$letterbox['opacity'] : null;

            $spec->canvasColor = DitHelpers::parseColor((string)($letterbox['color'] ?? '#000'), $opacity);
        }

        // Padding is transparent without a background color, like in Imager X
        $spec->padColor = $bgColor;
        $spec->flatten = $bgColor;
    }
}
