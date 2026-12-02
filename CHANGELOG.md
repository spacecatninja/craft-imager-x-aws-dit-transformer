# AWS DIT transformer for Imager X Changelog

## 1.0.0 - Unreleased

### Added
- Initial release, replacing the AWS Serverless Image Handler transformer.
- Added support for the ECS architecture of Dynamic Image Transformation for Amazon CloudFront, in addition to the Lambda architecture.
- Added profiles, for using more than one DIT distribution.
- Added exact cropping. Focal points, `cropZoom` and the `croponly` mode are now supported, and transforms report their actual size.
- Added support for `allowUpscale`, `avifQuality`, `watermark`, GIF output, and the `colorize`, `tint` and `modulate` effects.
- Added cache-busting with the asset's modification date (thanks, @justinmacleod).
