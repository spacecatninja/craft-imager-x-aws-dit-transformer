# AWS DIT transformer for Imager X

A plugin for using [Dynamic Image Transformation for Amazon CloudFront](https://aws.amazon.com/solutions/implementations/dynamic-image-transformation-for-amazon-cloudfront/) 
(DIT, formerly AWS Serverless Image Handler) as a transformer in Imager X. It supports both of DIT's architectures, 
Lambda and ECS.

This plugin replaces the [AWS Serverless Image Handler transformer](https://github.com/spacecatninja/craft-imager-x-aws-serverless-transformer). 
See [Migrating from the AWS Serverless Image Handler transformer](#migrating-from-the-aws-serverless-image-handler-transformer).

## Requirements

This plugin requires Craft CMS 6.0.0 or later, [Imager X 7.0.0](https://github.com/spacecatninja/craft-imager-x/) or later 
(the Pro edition, like all custom transformers), PHP 8.5 or later, and a DIT deployment:

- **Lambda architecture**: any version works, but 8.0.3 or later is needed for `removeMetadata`.
- **ECS architecture**: 8.0.0 or later.

Version 1.x of this plugin supports Craft CMS 5 and Imager X 6. See [UPGRADE.md](UPGRADE.md) when moving to Craft 6.

## Installation

1. Install with composer via `composer require spacecatninja/imager-x-aws-dit-transformer` from your project directory.
2. Install the plugin in the Craft Control Panel under Settings > Plugins, or from the command line via `php artisan craft:plugin:install imager-x-aws-dit-transformer`.

## Usage

Create a config file, `config/craft/imager-x-aws-dit-transformer.php`, with the URL of your DIT distribution (see [Configuration](#configuration)):

```php
<?php

return [
    'profiles' => [
        'default' => [
            'architecture' => 'lambda',
            'distributionUrl' => '$AWS_DIT_DISTRIBUTION_URL',
        ],
    ],
];
```

Then set the transformer to `awsdit` in your [Imager X config](https://imager-x.spacecat.ninja/configuration.html), 
`config/craft/imager-x.php`:

```php
'transformer' => 'awsdit',
```

Transforms are now done by DIT. Test your setup with a simple transform:

```twig
{% set transform = craft.imagerx.transformImage(asset, { width: 600 }) %}
<img src="{{ transform.url }}" width="{{ transform.width }}" height="{{ transform.height }}">
<p>URL is: {{ transform.url }}</p>
```

If the image doesn't load, open the URL in your browser. DIT returns a JSON error that usually says what's wrong.

### How sizes are calculated

The transformer calculates the size of every transform the same way as Imager X' `craft` transformer, and tells DIT 
exactly which area of the source image to use and what size to make it. Focal points, `cropZoom` and the `croponly` 
mode are exact, and `transform.width` and `transform.height` are the actual size of the image.

This depends on the asset's width and height in Craft being correct. If a file is replaced in the bucket outside of 
Craft, update the asset indexes, or DIT may get an area that is outside the image, and return an error.

### AWS S3 volumes

DIT reads images from S3, so the transformer needs to know the bucket and key of each asset. Assets in an AWS S3 
volume, a volume whose filesystem disk uses Laravel's `s3` driver, use their disk's `bucket`. The key is the disk's 
`root`, followed by the volume's subpath and the asset's path in the volume:

```php
// config/filesystems.php
's3' => [
    'driver' => 's3',
    'bucket' => env('AWS_BUCKET'),
    // An asset at `photos/beach.jpg`, in a volume with the subpath `images`, has the key `site/images/photos/beach.jpg`
    'root' => 'site',
    // ...
],
```

Disks with the `s3` driver and an `endpoint` that isn't AWS', like DigitalOcean Spaces, Cloudflare R2 or MinIO, are 
not AWS S3 volumes, since DIT can't read from them. Their assets, and assets in local volumes, can still be transformed: 
on the Lambda architecture with the profile's `defaultBucket` if the files are also in an S3 bucket, and on the ECS 
architecture with `sourcePath` set to `url`.

### Cache-busting

When an asset's file changes, for instance after it's edited in Craft's image editor, its transform URLs change too, 
since they include the file's modification date. CloudFront then gets a new transform instead of returning the old 
one from its cache. This can be turned off with the `cacheBust` setting.

## Supported transform parameters

| Imager X | Lambda | ECS |
|---|---|---|
| `width`, `height`, `ratio` | Yes | Yes, up to 4000 pixels. Larger transforms are made smaller. |
| `mode`: `crop`, `croponly`, `fit`, `stretch` | Yes | Yes |
| `mode`: `letterbox`, and the `letterbox` setting | Yes | Yes. `allowUpscale` is ignored, the image can be enlarged to fill the letterbox. |
| `position`, focal points, `cropZoom` | Yes | Yes |
| `allowUpscale` | Yes | Yes |
| `pad` | Yes | No |
| `format` | `jpg`, `png`, `webp`, `avif`, `gif` and `tiff` | Same as Lambda |
| `jpegQuality`, `webpQuality`, `avifQuality` | Yes | Yes |
| `pngCompressionLevel`, `interlace` | Yes | No |
| `bgColor` | Yes | Yes |
| `removeMetadata`, `preserveColorProfiles` | Yes | Yes |
| `effects` | `grayscale`, `negative`, `normalize`, `sharpen`, `blur`, `colorize`, `tint` and `modulate` | `grayscale`, `normalize`, `sharpen`, `blur`, `colorize` and `tint` |
| `watermark` | Yes, see below | No |
| `transformerParams` | DIT's edits, see below | DIT's URL transformations, see below |

DIT can transform JPEG, PNG, WebP, TIFF, GIF, AVIF and SVG images. It can't read HEIC, HEIF, BMP or JXL images, and 
the transformer throws an exception for assets in those formats. SVG images are made as PNG unless `format` is set.

GIFs are kept as GIFs unless `format` is set. When an animated GIF is converted to a format that can't be animated, 
the Lambda architecture uses the first frame. The ECS architecture can't do that, and makes an image of all the frames 
stacked on top of each other, so convert animated GIFs to `webp` or keep them as GIFs.

`removeMetadata` removes EXIF metadata, like the camera model and the GPS position, but XMP metadata is kept. The 
color profile is kept if `preserveColorProfiles` is enabled, otherwise the image is converted to sRGB. On the Lambda 
architecture, `removeMetadata` requires DIT 8.0.3 or later, older versions keep the EXIF metadata. Craft also removes 
EXIF metadata from images when they're uploaded, unless its `preserveExifData` setting is enabled.

### Watermarks

On the Lambda architecture, Imager X' `watermark` parameter is supported, with `image`, `width`, `height`, `position` 
and `opacity`. The watermark image must be an asset in an AWS S3 volume, and its bucket must be one of the buckets you 
gave DIT access to. DIT sizes watermarks relative to the image in whole percent, so the size can be slightly off, and 
`blendMode` is not supported.

```twig
{% set transform = craft.imagerx.transformImage(asset, { width: 800, height: 600, watermark: {
    image: watermarkAsset,
    width: 100,
    height: 100,
    position: { right: 20, bottom: 20 },
    opacity: 0.8
} }) %}
```

### transformerParams

To use something the transformer doesn't support, pass it to DIT with `transformerParams`. They're added to what the 
transformer sends, and override it. `format` (or `toFormat`) changes the output format.

On the Lambda architecture, `transformerParams` are [sharp](https://sharp.pixelplumbing.com/) operations and DIT's own 
edits, like `smartCrop`, `roundCrop`, `contentModeration` and `overlayWith`. DIT only allows 
[some of sharp's operations](https://docs.aws.amazon.com/solutions/latest/serverless-image-handler/create-and-use-image-requests.html#restricted-operations), 
and silently ignores the rest. Objects are merged with the ones the transformer makes, one level deep:

```twig
{% set transform = craft.imagerx.transformImage(asset, { width: 600, transformerParams: {
    resize: { kernel: 'nearest' },
    roundCrop: true
} }) %}
```

On the ECS architecture, `transformerParams` are DIT's URL transformations, and objects become dotted params like 
`smartCrop.faces=true`. DIT ignores transformations it doesn't consider valid, without an error. Don't add to `resize`, 
since an unknown key makes DIT ignore the whole resize.

```twig
{% set transform = craft.imagerx.transformImage(asset, { width: 600, transformerParams: {
    smartCrop: { faces: true, padding: 20 }
} }) %}
```

## Configuration

Settings go in `config/craft/imager-x-aws-dit-transformer.php`. It's a plain Laravel config file, so you can also use 
`env()` for environment specific values. Each DIT distribution you use is a profile:

```php
<?php

return [
    'defaultProfile' => 'default',
    'profiles' => [
        'default' => [
            'architecture' => 'lambda',
            'distributionUrl' => '$AWS_DIT_DISTRIBUTION_URL',
            'signatureKey' => '$AWS_DIT_SIGNATURE_KEY',
        ],
        'ecs' => [
            'architecture' => 'ecs',
            'distributionUrl' => '$AWS_DIT_ECS_DISTRIBUTION_URL',
        ],
    ],
];
```

To use another profile than the default one, set it in `transformerConfig`:

```twig
{% set transform = craft.imagerx.transformImage(asset, { width: 600 }, {}, { transformerConfig: { profile: 'ecs' } }) %}
```

### defaultProfile [string]
Default: `'default'`  
The profile that is used when a transform doesn't set one.

### profiles [array]
The profiles, keyed by name. All settings that take a string support environment variables.

#### architecture [string]
Default: `'lambda'`  
The architecture of the DIT deployment, `lambda` or `ecs`.

#### distributionUrl [string] (required)
Default: `''`  
The URL of the DIT CloudFront distribution, ie `https://d1234abcd.cloudfront.net`, or a custom domain for it.

#### signatureKey [string]
Default: `''`  
Lambda only. If you've enabled [image URL signatures](https://docs.aws.amazon.com/solutions/latest/serverless-image-handler/considerations.html#image-url-signature) 
in DIT, add the secret key here, and transform URLs will be signed. Once signatures are enabled in DIT, URLs without a 
valid signature return an error. The ECS architecture doesn't support signed URLs.

#### defaultBucket [string]
Default: `''`  
Lambda only. The bucket used for assets that aren't in an AWS S3 volume, ie if the files are copied to a bucket. 
Assets in AWS S3 volumes always use their volume's bucket. The key is the volume's subpath and the asset's path, 
preceded by the disk's `root` for disks that aren't local.

#### policyId [string]
Default: `''`  
ECS only. The ID of a transformation policy, which DIT uses instead of the policy of the mapping or the default policy.

#### sourcePath [string]
Default: `'s3key'`  
ECS only. How the request path is made:

- `s3key`: the asset's key in its bucket. Only assets in AWS S3 volumes can be transformed.
- `url`: the path of the asset's URL, or of the external URL. Use this for images that DIT fetches from another 
  origin, like your website or another CDN.

#### addPath [string]
Default: `''`  
ECS only. A path that is added to the start of every request path, if your DIT mappings need one.

#### cacheBust [bool]
Default: `true`  
Whether the asset's modification date is added to the URL, see [Cache-busting](#cache-busting).

#### defaultParams [array]
Default: `[]`  
`transformerParams` that are added to every transform made with the profile.

## Setting up DIT

### Lambda architecture

Deploy the Lambda template from the [solution's page](https://aws.amazon.com/solutions/implementations/dynamic-image-transformation-for-amazon-cloudfront/). 
Add all buckets used by your AWS S3 volumes, and by watermarks, to `SourceBucketsParameter`. 

The Lambda architecture can't return images larger than 6 MB, and returns an error instead. That's mostly a problem for 
large PNGs, so consider WebP or AVIF for those.

### ECS architecture

Deploy the ECS template from the [solution's page](https://aws.amazon.com/solutions/implementations/dynamic-image-transformation-for-amazon-cloudfront/), 
and set it up in DIT's admin UI:

1. Create an **origin** for your bucket, ie `my-bucket.s3.eu-west-1.amazonaws.com`. With `sourcePath` set to `url`, 
   create one for the host of your images instead.
2. Create a **path mapping** to the origin. The request path is the asset's key in the bucket (with `sourcePath` set to 
   `s3key`), and the whole path is used as the key, so a mapping for `/` works for any bucket layout. Mapping patterns 
   must be lowercase.
3. Make sure no **transformation policy** adds anything you don't want. A default policy applies to every request 
   unless the mapping has a policy, or the profile sets `policyId`. Its transformations are combined with the 
   transformer's, and DIT only uses 10 transformations per request, so keep policies for Imager X small, or leave them 
   out.

DIT only loads origins, mappings and policies when its containers start. When you change them, it replaces its 
containers with new ones, which can take several minutes. Until that's done, requests use the old configuration, so 
with a new mapping they return an `ORIGIN_NOT_FOUND` error. If a change doesn't take effect, check the Deployments tab 
of DIT's service in the ECS console, and force a new deployment if none was started.

The transformer's `distributionUrl` is the CloudFront domain in the `CloudFrontDistributionDomainName` output of the 
ImageProcessing nested stack in CloudFormation, not the admin UI's URL.

Some things to be aware of:

- The ECS architecture doesn't support signed URLs. Anyone can request any transform from the distribution, so 
  consider protecting it with AWS WAF or rate limiting.
- CloudFront caches transforms separately for different devices, based on DIT's client hint headers.
- DIT can't fetch files from S3 whose keys contain spaces, non-ASCII characters like `æøå`, or other characters that 
  have to be URL encoded, like `#` and `%`. It returns a `RESOURCE_NOT_FOUND` error, and the transformer logs a 
  warning. Rename these files, or use the Lambda architecture, which doesn't have this problem.

## Migrating from the AWS Serverless Image Handler transformer

The AWS Serverless Image Handler transformer doesn't support Craft 6. Switch to this plugin on Craft 5 with version 1.x, 
or when you upgrade to Craft 6:

1. Install this plugin, and move your settings from `config/imager-x-aws-serverless-transformer.php` to a profile in 
   `config/craft/imager-x-aws-dit-transformer.php`. `distributionUrl`, `defaultBucket`, `signatureKey` and `cacheBust` work the same way, 
   but `cacheBust` is enabled by default. `autoConvertGif` is gone, GIFs are kept as GIFs unless `format` is set.
2. Remove the AWS Serverless Image Handler transformer. This plugin also answers to the `awsserverless` transformer 
   handle, so your Imager X config keeps working, but changing it to `awsdit` is recommended.
3. All transform URLs change, so DIT makes every transform again the first time it's requested.

## Price, license and support

The plugin is released under the MIT license. It requires Imager X, which is a commercial plugin 
[available in the Craft plugin store](https://plugins.craftcms.com/imager-x). If you need help, or found a bug, please 
post an issue in this repo, or in Imager X' repo.
