# OZD ImageFileX

[Türkçe README](README.tr.md)

OZD ImageFileX is a privacy-friendly image conversion and text-to-image plugin for the WordPress administration area. It processes images locally on the WordPress server and works with files selected from the Media Library or uploaded directly from a computer.

The plugin is also available from the [official WordPress.org plugin directory](https://wordpress.org/plugins/ozd-imagefilex/). If you prefer to use ImageFileX without installing WordPress, visit the [ImageFileX web application](https://www.imagefilex.com.tr/).

## Features

- Convert images to JPEG, PNG, WebP, or AVIF when the server supports the selected format.
- Select images from the WordPress Media Library or upload them from your computer.
- Resize images while preserving their aspect ratio or crop them to exact dimensions.
- Process up to 30 images in one upload request, or convert the entire Media Library in batches.
- Regenerate registered image sizes for existing Media Library attachments.
- Convert local PDF pages to PNG or JPEG in the browser and download them individually or as a ZIP.
- Save generated images to the Media Library, download them, or do both.
- Download multiple results in a ZIP archive when ZipArchive is available.
- Prepare images with Instagram, Facebook, and LinkedIn size presets.
- Generate images from text using bundled open-source fonts.
- Choose English, Turkish, or the active WordPress language for the plugin interface.
- Review detected image-library and format support from the System Status screen.

OZD ImageFileX does not provide a shortcode or a public-facing upload form. Its tools are available only in the WordPress administration area to logged-in users with the `upload_files` capability.

## Requirements

- WordPress 6.4 or later
- PHP 7.4 or later
- GD or Imagick for image processing
- Format support provided by the server for WebP and AVIF output
- FreeType or Imagick for text-to-image generation
- ZipArchive for ZIP downloads

## Installation

### WordPress.org

1. Open **Plugins > Add New** in the WordPress administration area.
2. Search for **OZD ImageFileX**.
3. Install and activate the plugin.
4. Open **OZD ImageFileX** from the administration menu.

### GitHub ZIP

1. Download and extract the repository ZIP.
2. Name the extracted plugin folder `ozd-imagefilex` and compress that folder into a new ZIP.
3. Open **Plugins > Add New > Upload Plugin** in WordPress.
4. Upload the new ZIP, install it, and activate the plugin.
5. Review **OZD ImageFileX > System Status** before using WebP, AVIF, ZIP, or text-to-image features.

## Privacy and security

Image and text processing takes place on the WordPress server. PDF rendering and ZIP creation take place in the browser. The plugin does not require an external API, track users, or transmit processed images, entered text, site information, or usage data to ImageFileX or another external service.

Administrative actions use WordPress capability checks and nonce verification. Temporary download links are random, user-bound, single-use links that expire automatically. Processing limits are applied to file size, image dimensions, pixel count, and batch size.

The plugin contains optional help, documentation, and support links to ImageFileX. No connection is made to the website unless an administrator opens one of those links.

## Languages

English is the source language and a Turkish translation is bundled. Additional translations can be contributed through the [WordPress.org translation project](https://translate.wordpress.org/projects/wp-plugins/ozd-imagefilex/).

## Documentation and support

- [WordPress.org plugin page](https://wordpress.org/plugins/ozd-imagefilex/)
- [WordPress.org developer profile](https://profiles.wordpress.org/sadikozdogan/)
- [ImageFileX web application](https://www.imagefilex.com.tr/)
- [Help](https://www.imagefilex.com.tr/sayfa.php?sayfa=yardim)
- [Frequently asked questions](https://www.imagefilex.com.tr/sayfa.php?sayfa=sss)
- [Contact](https://www.imagefilex.com.tr/sayfa.php?sayfa=iletisim)
- [WordPress.org support forum](https://wordpress.org/support/plugin/ozd-imagefilex/)

For reproducible bug reports and security disclosures, see [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## License

The combined OZD ImageFileX distribution uses [GPLv3 or later](LICENSE-GPL-3.txt). The plugin code retains its [GPLv2 or later grant](LICENSE).

Bundled dependencies, fonts, and their licenses are documented in [THIRD-PARTY-LICENSES.txt](THIRD-PARTY-LICENSES.txt).

Copyright (c) Sadık Özdoğan.
