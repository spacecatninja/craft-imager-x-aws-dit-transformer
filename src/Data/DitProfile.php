<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace SpaceCatNinja\AwsDitTransformer\Data;

use CraftCms\Cms\Component\Component;

use SpaceCatNinja\AwsDitTransformer\Support\DitHelpers;

/**
 * Settings for one DIT distribution.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class DitProfile extends Component
{
    // Const Properties
    // =========================================================================

    /**
     * The Lambda architecture, which takes base64 encoded JSON requests.
     */
    public const ARCHITECTURE_LAMBDA = 'lambda';

    /**
     * The ECS architecture, added in DIT 8.0, which takes the image path and query params.
     */
    public const ARCHITECTURE_ECS = 'ecs';

    /**
     * The request path is the asset's key in its S3 bucket.
     */
    public const SOURCE_PATH_S3_KEY = 's3key';

    /**
     * The request path is the path of the asset's URL, or of the external URL.
     */
    public const SOURCE_PATH_URL = 'url';

    // Public Properties
    // =========================================================================

    /**
     * The DIT architecture the distribution uses, `lambda` or `ecs`.
     */
    public string $architecture = self::ARCHITECTURE_LAMBDA;

    /**
     * The URL of the DIT CloudFront distribution, or a custom domain for it.
     */
    public string $distributionUrl = '';

    /**
     * Lambda only. The secret used to sign URLs, when signing is enabled in DIT.
     */
    public string $signatureKey = '';

    /**
     * Lambda only. The bucket to use for assets that aren't in an AWS S3 volume.
     */
    public string $defaultBucket = '';

    /**
     * ECS only. A transformation policy that replaces the one DIT would otherwise use.
     */
    public string $policyId = '';

    /**
     * ECS only. How the request path is made, `s3key` or `url`.
     */
    public string $sourcePath = self::SOURCE_PATH_S3_KEY;

    /**
     * ECS only. A path that is prepended to the request path.
     */
    public string $addPath = '';

    /**
     * Whether the asset's modification date is added to the URL, so that new transforms are made when the file changes.
     */
    public bool $cacheBust = true;

    /**
     * Params that are added to every transform's `transformerParams`.
     */
    public array $defaultParams = [];

    // Public Methods
    // =========================================================================

    /**
     * @param array|object $config
     */
    public function __construct(array|object $config = [])
    {
        parent::__construct($config);

        // Resolve any settings that might be set to an environment variable in the config file
        $this->distributionUrl = DitHelpers::parseEnvString($this->distributionUrl);
        $this->signatureKey = DitHelpers::parseEnvString($this->signatureKey);
        $this->defaultBucket = DitHelpers::parseEnvString($this->defaultBucket);
        $this->policyId = DitHelpers::parseEnvString($this->policyId);
        $this->addPath = DitHelpers::parseEnvString($this->addPath);
    }
}
