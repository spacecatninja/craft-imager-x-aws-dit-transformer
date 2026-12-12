# Upgrading to AWS DIT transformer 2 (Craft 6)

This guide lists what changed in version 2 of the AWS DIT transformer for Imager X, and what you need to update in your project and custom code. It applies when upgrading from version 1 (Craft 5 and Imager X 6).

Templates that transform with DIT through Imager X (`craft.imagerx.transformImage()` with the `awsdit` or `awsserverless` transformer) aren't affected, and transforms get the same URLs as in version 1 when the asset's key in the bucket is the same. Projects need to move and convert the config file, and check that their S3 disks give the same keys. The class changes only affect custom code that uses the plugin's classes directly.

## Requirements

- Craft CMS 6.0.0 or later
- Imager X 7.0.0-beta.2 or later, Pro edition
- PHP 8.5 or later
- The plugin doesn't need the Yii 2 adapter (`craftcms/yii2-adapter`).

## Upgrade steps

1. Upgrade your project to Craft 6, and Imager X to version 7.
2. Update the plugin: `composer require spacecatninja/imager-x-aws-dit-transformer:^2.0.0`.
3. Move your config file to `config/craft/imager-x-aws-dit-transformer.php`, and convert it (see below).
4. Check that your assets' keys are unchanged (see below).
5. Review the breaking changes below, and update your code.

## Breaking changes

### The config file

Craft 6 reads plugin config files from `config/craft/`, as plain Laravel config. Move `config/imager-x-aws-dit-transformer.php` to `config/craft/imager-x-aws-dit-transformer.php`, and return a flat array instead of the multi-environment `'*'` format if you used it. The settings themselves are unchanged, and `'$VARIABLE_NAME'` values are still resolved, so they can stay. You can also use `env()`.

Before:

```php
return [
    '*' => [
        'profiles' => [
            'default' => [
                'architecture' => 'lambda',
                'distributionUrl' => '$AWS_DIT_DISTRIBUTION_URL',
                'signatureKey' => '$AWS_DIT_SIGNATURE_KEY',
            ],
        ],
    ],
];
```

After:

```php
return [
    'profiles' => [
        'default' => [
            'architecture' => 'lambda',
            'distributionUrl' => '$AWS_DIT_DISTRIBUTION_URL',
            'signatureKey' => env('AWS_DIT_SIGNATURE_KEY', ''),
        ],
    ],
];
```

Config files are loaded before Laravel knows the environment, so use `env()` for per-environment values, not `app()->environment()`.

### AWS S3 volumes and keys

Craft 6 volumes use Laravel filesystem disks instead of Craft filesystems, so the transformer finds the bucket and key of an asset in its volume's disk:

- An AWS S3 volume is a volume whose disk uses Laravel's `s3` driver. Version 1 checked for a filesystem from the AWS S3 plugin. Disks with the `s3` driver and an `endpoint` that isn't AWS', like DigitalOcean Spaces, Cloudflare R2 or MinIO, aren't AWS S3 volumes, so their assets need the profile's `defaultBucket` (Lambda) or `sourcePath` set to `url` (ECS), like in version 1.
- The bucket is the disk's `bucket`.
- The key is the disk's `root`, followed by the volume's subpath and the asset's path. Version 1 used the filesystem's subfolder instead of the disk's `root`. If your disk's `root` is the subfolder your Craft 5 filesystem had, the keys, and the transform URLs, are unchanged. Otherwise every transform URL changes, and DIT makes every transform again the first time it's requested.

Keys made with `defaultBucket` follow the same rule: the disk's `root` (for disks that aren't local), the volume's subpath and the asset's path.

### Namespace and classes

The plugin moved from `spacecatninja\awsdittransformer` to the `SpaceCatNinja\AwsDitTransformer` namespace, with Laravel-style folders.

| Before | After |
| --- | --- |
| `spacecatninja\awsdittransformer\AwsDitTransformer` | `SpaceCatNinja\AwsDitTransformer\AwsDitTransformer` |
| `spacecatninja\awsdittransformer\models\Settings` | `SpaceCatNinja\AwsDitTransformer\Settings` |
| `spacecatninja\awsdittransformer\models\DitProfile` | `SpaceCatNinja\AwsDitTransformer\Data\DitProfile` |
| `spacecatninja\awsdittransformer\models\DitTransformedImageModel` | `SpaceCatNinja\AwsDitTransformer\Data\DitTransformedImageModel` |
| `spacecatninja\awsdittransformer\models\TransformSpec` | `SpaceCatNinja\AwsDitTransformer\Data\TransformSpec` |
| `spacecatninja\awsdittransformer\builders\EcsUrlBuilder` | `SpaceCatNinja\AwsDitTransformer\Builders\EcsUrlBuilder` |
| `spacecatninja\awsdittransformer\builders\LambdaUrlBuilder` | `SpaceCatNinja\AwsDitTransformer\Builders\LambdaUrlBuilder` |
| `spacecatninja\awsdittransformer\builders\UrlBuilderInterface` | `SpaceCatNinja\AwsDitTransformer\Builders\UrlBuilderInterface` |
| `spacecatninja\awsdittransformer\helpers\DitHelpers` | `SpaceCatNinja\AwsDitTransformer\Support\DitHelpers` |
| `spacecatninja\awsdittransformer\helpers\FormatHelpers` | `SpaceCatNinja\AwsDitTransformer\Support\FormatHelpers` |
| `spacecatninja\awsdittransformer\helpers\GeometryHelpers` | `SpaceCatNinja\AwsDitTransformer\Support\GeometryHelpers` |
| `spacecatninja\awsdittransformer\transformers\AwsDit` | `SpaceCatNinja\AwsDitTransformer\Transformers\AwsDit` |

`DitTransformedImageModel` extends Imager X 7's `SpaceCatNinja\ImagerX\Data\BaseTransformedImageModel`, `DitProfile` extends Craft 6's `CraftCms\Cms\Component\Component`, and `Settings` extends `CraftCms\Cms\Plugin\PluginSettings`. The `AwsDit` transformer no longer extends `craft\base\Component`, and the classes throw Imager X 7's `SpaceCatNinja\ImagerX\Exceptions\ImagerException`.

The settings are a container singleton. Read them with `app(SpaceCatNinja\AwsDitTransformer\Settings::class)`, or with `AwsDitTransformer::getInstance()->getSettings()` as before.

### Helpers

`DitHelpers::getS3Location()` and `DitHelpers::getAssetKey()` read the volume's disk instead of its filesystem, as described above. The new `DitHelpers::isAwsS3Disk()` tells whether a disk is in AWS S3.
