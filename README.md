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

Display JSON API records in WordPress as a list, table, accordion, or accordion table.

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

1. Enable JSON Render in the Modularity settings and open a JSON Render module. Select the module block to see its settings in the Gutenberg **Block** sidebar.
2. Enter an HTTP or HTTPS API URL and select **Load data**. WordPress requests the URL, so the API does not need to grant browser CORS access.
3. Choose the record collection and display style. Use **Add field** to map a heading or expanded content. Adjust labels, field order, prefixes, suffixes, and date formatting. The normal Gutenberg canvas renders a sample through the WordPress template.
4. Save the module in WordPress and place it on a page using Modularity or the module shortcode.

To edit a module from the frontend, sign in and open a page that displays the module with `frontend-edit=true` in the URL. Click the pencil on the JSON Render module. The editor dialog opens with the module block selected and its settings in the **Block** sidebar.

WordPress saves new settings with the module block. Existing modules read their previous URL, view, and field map until you save changes in the block editor.

## Layouts and interactive results

Choose a graphic layout tile and use **Sample record** to browse the API response. Drag a value chip to headings or details in the canvas, or use **Map fields to** and click the chip. List, table and accordion layouts remain available alongside Card, Box, Block, Collection, Compressed and News item. The visual layouts use the same Municipio Component Library components and archive styles as PostLists. Set one to four columns and optionally map public image and link fields. Card and Block also offer image ratios.

Use **Filter source records** to add rules that always apply before rendering and grouping. All rules must match. Text can match exactly, differ, or contain a value. Numeric values can be compared with greater-than and less-than conditions. These rules restrict the records displayed by this module and are not a security boundary for the upstream API.

Open **Interactive results** to enable the explorer. Choose which categorical fields visitors can filter and which grouping tabs they can switch between. Filters combine, and Reset filters clears the selection and restores the configured minimum. Visitors can raise the minimum group size. The server applies it to both group counts and samples with valid numbers for each statistic. Add each statistic with its own API field, calculation, label and decimal precision. Percentiles use linear interpolation of sorted numeric values. Set up an age field with **Mean** and a salary field with **Minimum**, **10th percentile**, **Median**, **Mean**, **90th percentile**, and **Maximum** to make a distribution table.

Enable **Allow individual records** only when the mapped heading and detail fields are approved for public release. The **Individual records** tab shows those mapped fields and applies the same filters. Card, Box, Block, Collection, Compressed and News item display those records in the chosen layout, with row sorting available through **Sort by**. Other layouts use a sortable table for individual records.

Aggregate mode sends group labels, configured categorical filter choices, counts, and calculated results to the browser. The explorer’s public route does not send source records or unmapped fields. Source data remains available to authenticated module editors for mapping. A group-size floor does not anonymize sensitive data. Filter combinations and published statistics can still disclose information about individuals. Use an approved public source and field selection.

The upstream JSON response is limited to 2 MiB. Interactive results reject sources over 10,000 records instead of calculating partial statistics. Group statistics use the full accepted source. A filter shows up to 500 choices with sufficient records, and the individual view shows the first 2,000 matching records with an on-screen limit notice. Use a narrower API query for larger datasets. The explorer reads the records from the supplied URL. If the upstream API paginates, configure a URL that returns the complete intended dataset.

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
npm test
```

Use the URLs WordPress generates for the test site. Subdirectory and multisite installations may have different login and admin paths. The test publishes a temporary module and checks the Gutenberg canvas while editing and the public HTML for ten layouts, plus filtering, grouping, thresholds, sorting, statistics and optional individual records after saving each configuration in WordPress.

In the block sidebar, load an API URL and choose the collection and display style. In the sample record, choose a destination and click a field (or drag it to the preview). The selection summary helps when returning to the block; open a selected field to change its label or formatting. Source rules determine which records are included for everyone. Interactive results are optional and let visitors filter or group those remaining records. Select individual fields with the checkboxes; statistics are optional.

Mapped fields can apply multiple formatters in order. Open a selected field, add transformations from the formatting menu, and reorder or remove them as needed. Existing date-format settings remain supported; filters and calculations continue to use source values.

Number formatting uses the site locale. Percent formatting adds a percent sign to the supplied number (for example, 12 becomes 12.00% in English); it does not multiply by 100. Currency displays Swedish kronor. Date and time values are displayed in UTC.

Fields appear as a list, with selected fields first. Use the arrows to change their display order and expand a selected row to edit its label and formatting. For layouts that support images, a field containing an absolute HTTP or HTTPS image URL can be selected as the item image; invalid image values are omitted for that record.

When WP Security is active, JSON Render adds exact HTTP(S) image origins to `img-src` for published visual modules present on the rendered page, including asynchronous results. Source rules are applied first. Image data is cached for up to 60 seconds between page and REST requests; changes at the API can take that long to appear. At most 100 distinct origins and 3,500 bytes of origins are added per page; images beyond that limit may be blocked. This does not change `connect-src` or add wildcard domains.
