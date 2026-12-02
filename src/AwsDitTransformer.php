<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace spacecatninja\awsdittransformer;

use craft\base\Model;
use craft\base\Plugin;

use spacecatninja\awsdittransformer\models\Settings;
use spacecatninja\awsdittransformer\transformers\AwsDit;
use spacecatninja\imagerx\events\RegisterTransformersEvent;
use spacecatninja\imagerx\ImagerX;

use yii\base\Event;

/**
 * Registers a transformer for Dynamic Image Transformation for Amazon CloudFront (AWS DIT) with Imager X.
 *
 * @method Settings getSettings()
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
    public function init(): void
    {
        parent::init();

        Event::on(ImagerX::class,
            ImagerX::EVENT_REGISTER_TRANSFORMERS,
            static function(RegisterTransformersEvent $event) {
                $event->transformers[self::TRANSFORMER_HANDLE] = AwsDit::class;

                // Only an alias. If the old plugin is installed, it keeps its handle.
                if (!isset($event->transformers[self::LEGACY_TRANSFORMER_HANDLE])) {
                    $event->transformers[self::LEGACY_TRANSFORMER_HANDLE] = AwsDit::class;
                }
            }
        );
    }

    // Protected Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }
}
