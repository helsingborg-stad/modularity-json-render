<!-- SHIELDS -->
[![Contributors][contributors-shield]][contributors-url]
[![Forks][forks-shield]][forks-url]
[![Stargazers][stars-shield]][stars-url]
[![Issues][issues-shield]][issues-url]
[![License][license-shield]][license-url]

<p>
  <a href="https://github.com/helsingborg-stad/modularity-json-render">
    <img src="images/hbg-github-logo-combo.png" alt="Logo" width="300">
  </a>
</p>
<h3>Modularity Json Render</h3>
<p>
  Renders JSON api:s as a list etc..
  <br />
  <a href="https://github.com/helsingborg-stad/modularity-json-render/issues">Report Bug</a>
  ·
  <a href="https://github.com/helsingborg-stad/modularity-json-render/issues">Request Feature</a>
</p>




## Table of Contents
- [Table of Contents](#table-of-contents)
- [About Modularity Json Render](#about-modularity-json-render)
  - [Prerequisites](#prerequisites)
  - [Installation](#installation)
  - [Download complete plugin](#download-complete-plugin)
- [Usage](#usage)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [License](#license)
- [Acknowledgements](#acknowledgements)



## About Modularity Json Render
Modularity extenstion for displaying json api results in different formats.



### Prerequisites
* Wordpress > 5
* Modularity Wordpress Plugin
* nodeJS > 16
* composer 2
* PHP 8.2–8.5 (required by wpservice 3.0)


### Installation

1. Clone the repo
```sh
git clone https://github.com/helsingborg-stad/modularity-json-render.git
```
2. Run the build script to create all assets.
```sh
php build.php
```

### Download complete plugin
[Download latest release here!](https://github.com/helsingborg-stad/modularity-json-render/releases)

## Usage
TODO


## Roadmap

See the [open issues][issues-url] for a list of proposed features (and known issues).



## Contributing

Contributions are what make the open source community such an amazing place to be learn, inspire, and create. Any contributions you make are **greatly appreciated**.

1. Fork the Project
2. Create your Feature Branch (`git checkout -b feature/AmazingFeature`)
3. Commit your Changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the Branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request



## License

Distributed under the [MIT License][license-url].



## Acknowledgements

- [othneildrew Best README Template](https://github.com/othneildrew/Best-README-Template)



<!-- MARKDOWN LINKS & IMAGES -->
<!-- https://www.markdownguide.org/basic-syntax/#reference-style-links -->
[contributors-shield]: https://img.shields.io/github/contributors/helsingborg-stad/modularity-json-render.svg?style=flat-square
[contributors-url]: https://github.com/helsingborg-stad/modularity-json-render/graphs/contributors
[forks-shield]: https://img.shields.io/github/forks/helsingborg-stad/modularity-json-render.svg?style=flat-square
[forks-url]: https://github.com/helsingborg-stad/modularity-json-render/network/members
[stars-shield]: https://img.shields.io/github/stars/helsingborg-stad/modularity-json-render.svg?style=flat-square
[stars-url]: https://github.com/helsingborg-stad/modularity-json-render/stargazers
[issues-shield]: https://img.shields.io/github/issues/helsingborg-stad/modularity-json-render.svg?style=flat-square
[issues-url]: https://github.com/helsingborg-stad/modularity-json-render/issues
[license-shield]: https://img.shields.io/github/license/helsingborg-stad/modularity-json-render.svg?style=flat-square
[license-url]: https://raw.githubusercontent.com/helsingborg-stad/modularity-json-render/master/LICENSE


---

# Modularity JSON Render

Display JSON API records in WordPress using Municipio archive layouts and Gutenberg settings.

## Edit the plugin

From the Municipio deployment, install the locked package from Git:

```sh
composer reinstall --prefer-source helsingborg-stad/modularity-json-render
cd wp-content/plugins/modularity-json-render
git switch -c codex/json-render-work
```

Composer replaces the plugin directory, including its Git history. Before reinstalling, back up your changes and any local commits or branches outside the install directory.

The settings editor lives in `assets/admin/editor.js`. It uses WordPress’s native editor components and loads without a build step. WordPress supplies legacy settings and an authenticated endpoint for loading the API response. Gutenberg renders the canvas using the WordPress templates. The public module can still use the saved mappings from earlier releases.

## Set up a module

Enable JSON Render in Modularity. Select the module block and use the four panels in the Gutenberg sidebar.

1. **Data source** — enter an HTTP(S) URL and load the records. Select the collection when the response contains nested lists. Advanced rules restrict which records can appear for anyone.
2. **Appearance** — choose a layout. List and table can expand to show details. Card and block offer an advanced image ratio.
3. **Content** — use **Add data** to choose individual fields. Assign a title or columns first. Reorder the rows with the arrows and open a row to change its label, formatting and surrounding text. Open **Format** to add, move or remove up to ten steps. Each step uses the previous result. **Replace value** matches the entire string including case and whitespace. For example, replacing `ingenavgift` with `Gratis` leaves `ingenavgift idag` unchanged. **Value if empty** applies to missing, null and empty string values. Add a trim step first to handle whitespace. Formatting only affects display. Images require absolute HTTP(S) URLs. Gutenberg previews the result. Switching layouts preserves fields that the new view cannot show.
4. **Search and filters** — enable search, filters, tabs or pagination as needed. Leave them off for static results. Save the module and place it on a page using Modularity or a module shortcode.

## Visitor controls

**Client** downloads the matching collection once and uses Municipio search and filter controls. Choose filter fields and name optional tabs for common searches or filter values. Use this mode for small public collections.

**Backend** fetches results from the API on each change. Set the search key, add fixed values or visitor filters, and configure page or offset keys under pagination. A dropdown can show descriptive labels while sending API codes. A tab can send multiple saved parameters. For example, a department tab can send `groupBy=department` and `period=2026`. The API must return the mapped fields and handle grouping, ordering, calculations and privacy thresholds. Keep the response structure consistent between tabs. The total path can point to a count such as `/total`.

## Upgrading

Old public record views retain their mappings. A statistics block with restricted individual results stays paused until an editor loads a new URL returning grouped data and maps the new fields. No database migration runs. Check previously configured fields before publishing.

## Run tests

The PHP unit tests run with `composer install` and `composer test` from the plugin directory.

The browser test runs on a disposable English-language WordPress site with Municipio, ACF, and JSON Render active. Enable **mod-json-render** in Modularity and copy `tests/api-fixture.php` into that site's `wp-content/mu-plugins/`. The fixture intercepts two URLs to make success and failure repeatable. Use a test account that can publish modules, then set the site, login, and admin URLs and test credentials in the environment. The site and admin URLs need trailing slashes.

```sh
npm ci
npx playwright install chromium
JSON_RENDER_SITE='https://example.test/' \
JSON_RENDER_LOGIN='https://example.test/wp-login.php' \
JSON_RENDER_ADMIN='https://example.test/wp-admin/' \
JSON_RENDER_USER='test-editor' \
JSON_RENDER_PASSWORD="$TEST_EDITOR_PASSWORD" \
npm run test:wordpress
```

Use the URLs WordPress generates for the test site. Subdirectory and multisite installations may have different login and admin paths. The browser test publishes a temporary module and checks ten layout variants, component styles, image policy, client filtering, pagination, keyboard tabs, API parameters and recovery from failed requests.

Number formatting uses the site locale. Percent formatting adds a percent sign to the supplied number (for example, 12 becomes 12.00% in English); it does not multiply by 100. Currency displays Swedish kronor. Date and time values are displayed in UTC.

Fields appear as a list, with selected fields first. Use the arrows to change their display order and expand a selected row to edit its label and formatting. For layouts that support images, a field containing an absolute HTTP or HTTPS image URL can be selected as the item image; invalid image values are omitted for that record.

## Optimising external images

By default, the browser loads mapped HTTP(S) images directly. JSON Render adds exact image origins to WP Security's `img-src` for published modules. It no longer probes arbitrary image URLs on the server. If an image redirects, configure the destination in the site's CSP or use its final URL.

To opt into local media, set the exact public image hostnames in a site plugin. Only approve dedicated hosts you trust to serve public images. The API response and block editor cannot change this list.

```php
add_filter('Modularity/JsonRender/ImageHosts', static fn () => [
    'images.example.org',
]);
```

With a nonempty list, JSON Render only displays imported images from those hosts and leaves CSP unchanged. Use HTTPS on the default port, without credentials or fragments. For redirected images, add both the original hostname and the destination hostname. Up to two redirects are allowed. Each new destination must pass the same host and public IP checks. The worker needs PHP 8.2+, cURL, public IPv4 DNS, WordPress image editing support and working WP-Cron. It connects directly to a validated public IP with normal TLS verification. Proxy-only environments should leave imports disabled.

Published results schedule background imports. If the deployment disables automatic WP-Cron, ensure a worker runs due events for each site. To process only the image queue immediately, use `wp --url=https://example.org cron event run mod_json_render_import_image` after loading the page. Until an image is ready, the record renders without it. Gutenberg preview only reads existing imports. A site can queue approximately 60 new URLs per hour. Failed imports can be retried on a later view after an hour.

The worker accepts JPEG, PNG and WebP files up to 8 MiB, 24 megapixels and 12,000 pixels per edge. It re-encodes each image with a maximum long edge of 1,920 pixels before calling WordPress media_handle_sideload through wpService. The same responsive image object used by Municipio PostsList requests the available widths up to the imported image width. A 1,920-pixel landscape image typically produces 425, 768, 1,024, 1,440, 1,680 and 1,920 pixel variants. Portrait images have a narrower maximum. The component chooses the rendered variant for its container.

A full URL identifies a reusable Media Library attachment on the current site. Use stable public URLs, versioned when contents change. Avoid signed or sensitive URLs since WP-Cron stores job arguments. Removing a block does not delete shared media. Delete obsolete attachments from the Media Library when no longer needed.

On a disposable WordPress site with Municipio, GD and this plugin active, run `wp eval-file wp-content/plugins/modularity-json-render/tests/sideload.php` to test the queue, import, rendering and reuse with a generated image.
