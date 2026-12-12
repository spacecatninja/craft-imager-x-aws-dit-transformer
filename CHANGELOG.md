# AWS DIT transformer for Imager X Changelog

## 2.0.0-beta.1 - 2026-12-12

> [!IMPORTANT]
> Version 2 requires Craft CMS 6, Imager X 7 and PHP 8.5, the config file moves to `config/craft/`, and there are breaking changes for code that uses the plugin's classes. See [UPGRADE.md](UPGRADE.md).

### Changed
- The plugin now requires Craft CMS 6, Imager X 7.0.0-beta.2 or later, and PHP 8.5, and uses Craft 6's native plugin APIs. It doesn't need the Yii 2 adapter.
- The config file is now `config/craft/imager-x-aws-dit-transformer.php`, and is a plain Laravel config file. `$VAR` settings are still resolved.
- Classes moved to the `SpaceCatNinja\AwsDitTransformer` namespace, and to Laravel-style folders.
- The `awsdit` transformer, and the `awsserverless` alias, are now registered with Imager X's `Transformers` registry.
- AWS S3 volumes are now volumes whose filesystem disk uses Laravel's `s3` driver, without an endpoint that isn't AWS'. An asset's key is now the `root` of the volume's disk, followed by the volume's subpath and the asset's path. Version 1 used the filesystem's subfolder instead of the disk's `root`.

## 1.0.0 - 2026-12-12

### Added
- Initial release, replacing the AWS Serverless Image Handler transformer.
- Added support for the ECS architecture of Dynamic Image Transformation for Amazon CloudFront, in addition to the Lambda architecture.
- Added profiles, for using more than one DIT distribution.
- Added exact cropping. Focal points, `cropZoom` and the `croponly` mode are now supported, and transforms report their actual size.
- Added support for `allowUpscale`, `avifQuality`, `watermark`, GIF output, and the `colorize`, `tint` and `modulate` effects.
- Added cache-busting with the asset's modification date (thanks, @justinmacleod).
