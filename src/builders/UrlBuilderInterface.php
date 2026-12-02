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
 * Builds transform URLs for one of DIT's architectures.
 *
 * @author    André Elvan
 * @since     1.0.0
 */
interface UrlBuilderInterface
{
    /**
     * Adapts the spec to what the architecture can do, before the transformed image's size is read from it.
     * Anything that has to be left out is added to the spec's warnings.
     *
     * @param TransformSpec $spec
     */
    public function prepareSpec(TransformSpec $spec): void;

    /**
     * Returns the transform URL.
     *
     * @param TransformSpec $spec
     * @param DitProfile    $profile
     *
     * @return string
     */
    public function getUrl(TransformSpec $spec, DitProfile $profile): string;
}
