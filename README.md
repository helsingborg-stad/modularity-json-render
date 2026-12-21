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
npm test
```

Use the URLs WordPress generates for the test site. Subdirectory and multisite installations may have different login and admin paths. The browser test publishes a temporary module and checks ten layout variants, component styles, image policy, client filtering, pagination, keyboard tabs, API parameters and recovery from failed requests.

Number formatting uses the site locale. Percent formatting adds a percent sign to the supplied number (for example, 12 becomes 12.00% in English); it does not multiply by 100. Currency displays Swedish kronor. Date and time values are displayed in UTC.

Fields appear as a list, with selected fields first. Use the arrows to change their display order and expand a selected row to edit its label and formatting. For layouts that support images, a field containing an absolute HTTP or HTTPS image URL can be selected as the item image; invalid image values are omitted for that record.

When WP Security is active, JSON Render adds exact HTTP(S) image origins to `img-src` for published visual modules present on the rendered page, including asynchronous results. Source rules are applied first. Image data is cached for up to 60 seconds between page and REST requests; changes at the API can take that long to appear. At most 100 distinct origins and 3,500 bytes of origins are added per page; images beyond that limit may be blocked. This does not change `connect-src` or add wildcard domains.
