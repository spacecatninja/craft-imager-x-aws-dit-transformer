<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace SpaceCatNinja\AwsDitTransformer;

use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Plugin\PluginSettings;

use SpaceCatNinja\AwsDitTransformer\Transformers\AwsDit;
use SpaceCatNinja\ImagerX\Transformers\Transformers;

/**
 * Registers a transformer for Dynamic Image Transformation for Amazon CloudFront (AWS DIT) with Imager X.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class AwsDitTransformer extends Plugin
{
    // Const Properties
    // =========================================================================

    /**
     * The transformer handle to use in Imager X' `transformer` config setting.
     */
    public const TRANSFORMER_HANDLE = 'awsdit';

    /**
     * The handle of the old AWS Serverless Image Handler transformer, registered as an alias
     * so that sites can switch without changing their Imager X config.
     */
    public const LEGACY_TRANSFORMER_HANDLE = 'awsserverless';

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function register(): void
    {
        parent::register();

        $this->app->singleton(Settings::class, fn() => $this->getSettings());
    }

    /**
     * Registers the transformer with Imager X.
     *
     * @param Transformers $transformers
     */
    public function boot(Transformers $transformers): void
    {
        $transformers->register(self::TRANSFORMER_HANDLE, AwsDit::class);

        // Only an alias. If the old plugin is installed, it keeps its handle.
        if (!$transformers->has(self::LEGACY_TRANSFORMER_HANDLE)) {
            $transformers->register(self::LEGACY_TRANSFORMER_HANDLE, AwsDit::class);
        }
    }

    // Protected Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    protected static function createSettings(): ?PluginSettings
    {
        return new Settings();
    }
}
