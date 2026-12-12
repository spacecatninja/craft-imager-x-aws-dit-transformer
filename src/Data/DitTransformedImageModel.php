<?php
/**
 * AWS DIT transformer for Imager X
 *
 * @link      https://www.spacecat.ninja
 * @copyright Copyright (c) 2026 André Elvan
 */

namespace SpaceCatNinja\AwsDitTransformer\Data;

use CraftCms\Cms\Asset\Elements\Asset;

use SpaceCatNinja\ImagerX\Data\BaseTransformedImageModel;
use SpaceCatNinja\ImagerX\Data\TransformedImageInterface;

/**
 * A transformed image. Its size is calculated by the transformer, which also tells DIT the exact size to make.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
class DitTransformedImageModel extends BaseTransformedImageModel implements TransformedImageInterface
{
    // Public Methods
    // =========================================================================

    /**
     * @param string            $imageUrl
     * @param Asset|string|null $source
     * @param int               $width
     * @param int               $height
     * @param string            $extension
     * @param string            $mimeType
     */
    public function __construct(string $imageUrl, Asset|string|null $source, int $width, int $height, string $extension, string $mimeType)
    {
        $this->url = $imageUrl;
        $this->source = $source;
        $this->width = $width;
        $this->height = $height;
        $this->extension = $extension;
        $this->mimeType = $mimeType;
    }
}
