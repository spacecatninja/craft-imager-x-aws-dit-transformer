<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace SpaceCatNinja\AwsDitTransformer;

use CraftCms\Cms\Plugin\PluginSettings;

use SpaceCatNinja\AwsDitTransformer\Data\DitProfile;

/**
 * Plugin settings, set in `config/imager-x-aws-dit-transformer.php`.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class Settings extends PluginSettings
{
    // Public Properties
    // =========================================================================

    /**
     * The profile that is used when a transform doesn't set one with `transformerConfig`.
     */
    public string $defaultProfile = 'default';

    /**
     * Profiles, one for each DIT distribution, keyed by name. See DitProfile for the settings.
     */
    public array $profiles = [
        'default' => [
            'architecture' => DitProfile::ARCHITECTURE_LAMBDA,
            'distributionUrl' => '',
            'signatureKey' => '',
            'defaultBucket' => '',
            'policyId' => '',
            'sourcePath' => DitProfile::SOURCE_PATH_S3_KEY,
            'addPath' => '',
            'cacheBust' => true,
            'defaultParams' => [],
        ],
    ];
}
