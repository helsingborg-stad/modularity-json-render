import assert from 'node:assert/strict';
import test from 'node:test';
import { chromium } from 'playwright';

const { JSON_RENDER_SITE: site, JSON_RENDER_LOGIN: login, JSON_RENDER_ADMIN: admin,
    JSON_RENDER_USER: user, JSON_RENDER_PASSWORD: password } = process.env;

test('maps API fields, publishes ten layouts and exposes configurable interactive results', { timeout: 180000 }, async () => {
    assert.ok(site && login && admin && user && password, 'Configure the disposable test site as documented in README.md.');
    const browser = await chromium.launch({ channel: process.env.JSON_RENDER_BROWSER_CHANNEL });
    const page = await browser.newPage();
    page.setDefaultTimeout(20000);
    const origins = new Set([site, login, admin].map((value) => new URL(value).origin));
    await page.route((url) => !origins.has(url.origin), (route) => route.abort());
    try {
        const newModule = new URL('post-new.php?post_type=mod-json-render&is_thickbox=true&is_inline=true', admin);
        const loginUrl = new URL(login);
        loginUrl.searchParams.set('redirect_to', newModule.href);
        await page.goto(loginUrl.href, { waitUntil: 'networkidle' });
        await page.locator('#user_login').fill(user);
        await page.locator('#user_pass').fill(password);
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('#wp-submit').click(),
        ]);
        assert.ok(!new URL(page.url()).pathname.endsWith('wp-login.php'),
            await page.locator('body').innerText());

        await page.goto(newModule.href, { waitUntil: 'domcontentloaded' });

        const source = page.locator('#mjr-url');
        await dismissGuide(page);
        await source.waitFor();
        const status = page.locator('.interface-interface-skeleton__sidebar .components-notice');
        await source.fill('https://json-render.invalid/error');
        await page.getByRole('button', { name: 'Load data', exact: true }).click();
        await status.filter({ hasText: 'Could not load a JSON object or array from this URL.' }).waitFor();
        await source.fill('https://json-render.invalid/catalog');
        await source.press('Enter');
        await status.filter({ hasText: 'Data loaded.' }).waitFor();
        assert.equal(await page.locator('#mjr-collection').inputValue(), '/payload/entries');

        await page.getByRole('button', { name: 'Filter source records' }).click();
        await page.getByRole('button', { name: 'Add rule', exact: true }).click();
        const rule = page.locator('.mjr-source-rule');
        await rule.getByLabel('Field').selectOption('/name');
        await rule.getByLabel('Value').fill('Ada & Co');
        await page.waitForFunction(() => wp.data.select('core/block-editor').getBlocks()[0]?.attributes?.jsonRenderSettings?.fieldMap?.rules?.[0]?.valueEncoded === btoa('Ada & Co'));
        await rule.getByRole('button', { name: 'Remove rule' }).click();

        await page.locator('[data-mjr-layout="accordiontable"]').click();
        await page.getByRole('button', { name: 'Next record' }).click();
        assert.match(await page.locator('[data-mjr-sample="/name"]').locator('../..').innerText(), /Grace/);
        await page.getByRole('button', { name: 'Previous record' }).click();
        await page.locator('[data-mjr-sample="/name"]').click();
        await page.evaluate(() => {
            const transfer = new DataTransfer();
            document.querySelector('[data-mjr-sample="/name"]').dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: transfer }));
            window.jsonRenderDuplicateTransfer = transfer;
        });
        await page.frameLocator('iframe[name="editor-canvas"]').locator('[data-mjr-drop="heading"]').waitFor();
        await page.evaluate(() => {
            document.querySelector('iframe[name="editor-canvas"]').contentDocument.querySelector('[data-mjr-drop="heading"]').dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: window.jsonRenderDuplicateTransfer }));
            delete window.jsonRenderDuplicateTransfer;
        });
        assert.equal(await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings.fieldMap.heading.length), 1);
        await page.locator('.mjr-field-entry.is-selected').first().getByRole('button', { name: /name/ }).first().click();
        await page.locator('#mjr-heading-0-prefix').fill('Vendor: ');
        await page.locator('.mjr-formatters select').first().selectOption('trim');
        await page.locator('.mjr-formatters select').first().selectOption('ucfirst');
        await page.locator('[data-mjr-sample="/stats/stock.count"]').click();
        await page.locator('.mjr-field-entry.is-selected').nth(1).getByRole('button', { name: /stock.count/ }).first().click();
        await page.locator('#mjr-heading-1-heading').fill('Stock');
        await page.locator('#mjr-heading-1-suffix').fill(' units');
        await page.getByRole('button', { name: 'Move up stats › stock.count' }).click();
        assert.equal(await page.locator('#mjr-heading-0').inputValue(), '/stats/stock.count');
        assert.deepEqual(await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings.fieldMap.heading.map((field) => field.item.value)), ['/stats/stock.count', '/name']);
        await page.getByRole('button', { name: 'Move down stats › stock.count' }).click();
        assert.equal(await page.locator('#mjr-heading-1').inputValue(), '/stats/stock.count');

        const canvas = page.frameLocator('iframe[name="editor-canvas"]');
        await page.evaluate(() => {
            const transfer = new DataTransfer();
            window.jsonRenderTestTransfer = transfer;
            document.querySelector('[data-mjr-sample="/note"]').dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: transfer }));
        });
        await canvas.locator('[data-mjr-drop="content"]').waitFor();
        if (process.env.JSON_RENDER_DRAG_SCREENSHOT) {
            await page.locator('[data-mjr-sample="/note"]').scrollIntoViewIfNeeded();
            await page.screenshot({ path: process.env.JSON_RENDER_DRAG_SCREENSHOT });
        }
        await page.evaluate(() => {
            const canvas = document.querySelector('iframe[name="editor-canvas"]').contentDocument;
            canvas.querySelector('[data-mjr-drop="content"]').dispatchEvent(new DragEvent('drop', {
                bubbles: true, cancelable: true, dataTransfer: window.jsonRenderTestTransfer,
            }));
            delete window.jsonRenderTestTransfer;
        });
        await page.getByRole('tab', { name: 'Expanded content' }).click();
        await page.locator('.mjr-field-entry.is-selected').first().getByRole('button', { name: /note/ }).first().click();
        assert.equal(await page.locator('#mjr-content-0').inputValue(), '/note');
        await page.locator('[data-mjr-sample="/available"]').click();
        const preview = canvas.locator('.wp-block-acf-mod-json-render');
        await preview.locator('summary').filter({ hasText: 'Vendor: Ada & Co' }).waitFor();
        const sample = preview.locator('details').filter({ hasText: '<em>Plain text</em>' });
        await sample.waitFor();
        assert.equal(await sample.locator('em').count(), 0);
        await preview.getByText('0 units', { exact: true }).waitFor();
        assert.equal(await page.locator('#json-api-fields').count(), 0);

        if (process.env.JSON_RENDER_EDITOR_SCREENSHOT) {
            await page.locator('[data-mjr-layout="accordiontable"]').scrollIntoViewIfNeeded();
            await page.screenshot({ path: process.env.JSON_RENDER_EDITOR_SCREENSHOT });
        }

        const id = await page.evaluate(() => Number(wp.data.select('core/editor').getCurrentPostId()));
        assert.ok(id);
        const serialized = await page.evaluate(() => wp.data.select('core/editor').getEditedPostContent());
        assert.match(serialized, /"jsonRenderSettings":/);
        await page.evaluate(() => wp.data.dispatch('core/editor').editPost({ title: 'JSON Render browser test', status: 'publish' }));

        const edit = new URL('post.php?post=' + id + '&action=edit', admin);
        const output = new URL('?rest_route=/mod-json-render/v1/get&id=' + id + '&html=1', site);
        await page.getByRole('tab', { name: 'Headings' }).click();
        await page.getByRole('button', { name: 'Move up stats › stock.count' }).click();
        await save(page);
        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        assert.deepEqual(await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings.fieldMap.heading.map((field) => field.item.value)), ['/stats/stock.count', '/name']);
        const reorderedHtml = await (await page.request.get(output.href)).json();
        assert.ok(reorderedHtml.indexOf('0 units') < reorderedHtml.indexOf('Vendor: Ada &amp; Co'));
        await page.getByRole('button', { name: 'Move down stats › stock.count' }).click();
        await page.locator('.mjr-field-entry.is-selected').first().getByRole('button', { name: /name/ }).first().click();
        await page.locator('.mjr-formatters select').first().selectOption('lower');
        await save(page);
        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        await page.locator('.mjr-field-entry.is-selected').first().getByRole('button', { name: /name/ }).first().click();
        assert.equal(await page.locator('.mjr-formatters').first().locator('.mjr-formatter-row').count(), 3);
        const formattedHtml = await (await page.request.get(output.href)).json();
        assert.ok(formattedHtml.includes('ada &amp; co'), formattedHtml);
        await page.locator('.mjr-formatters').first().locator('.mjr-formatter-row').last().getByRole('button', { name: 'Remove formatter' }).click();
        await save(page);
        await page.evaluate(() => {
            const editor = wp.data.select('core/block-editor');
            const block = editor.getBlocks()[0];
            const settings = block.attributes.jsonRenderSettings;
            const legacy = { item: { value: '/updated' }, heading: 'Updated', prefix: '', suffix: '', dateFormat: 'Y-m-d H:i' };
            wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { jsonRenderSettings: { ...settings, fieldMap: { ...settings.fieldMap, heading: [...settings.fieldMap.heading, legacy] } } });
        });
        await save(page);
        assert.ok((await (await page.request.get(output.href)).json()).includes('2025-01-02 01:04'));
        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        await page.locator('.mjr-field-entry.is-selected').last().getByRole('button', { name: /updated/i }).first().click();
        const legacyPanel = page.locator('.mjr-formatters').last();
        assert.match(await legacyPanel.innerText(), /Date and time/);
        await legacyPanel.locator('select').selectOption('trim');
        const migrated = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings.fieldMap.heading.at(-1));
        assert.equal(migrated.dateFormat, '');
        assert.deepEqual(migrated.formatters, ['datetime', 'trim']);
        await save(page);
        assert.ok((await (await page.request.get(output.href)).json()).includes('2025-01-02 01:04'));
        await page.evaluate(() => {
            const block = wp.data.select('core/block-editor').getBlocks()[0];
            const settings = block.attributes.jsonRenderSettings;
            wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { jsonRenderSettings: { ...settings, fieldMap: { ...settings.fieldMap, heading: settings.fieldMap.heading.slice(0, -1) } } });
        });
        await save(page);
        const guest = await browser.newContext();
        const { link, status: pageStatus } = await page.evaluate((moduleId) => wp.apiFetch({
            path: '/wp/v2/pages',
            method: 'POST',
            data: {
                title: 'JSON Render public browser test',
                status: 'publish',
                content: `[modularity id="${moduleId}"]`,
            },
        }), id);
        assert.equal(pageStatus, 'publish');

        const componentByLayout = {
            list: 'collection', table: 'table', accordion: 'accordion', accordiontable: 'accordion',
            card: 'card', box: 'box', block: 'block', collection: 'collection',
            compressed: 'typography', newsitem: 'newsitem',
        };
        for (const [view, itemSelector, headingSelector, headings, required, prohibited] of [
            ['list', '.c-collection__item', 'h2, h3', 1, ['Vendor: Ada &amp; Co'], ['0 units', 'Plain text']],
            ['table', 'tr', 'td', 2, ['Vendor: Ada &amp; Co', '0 units'], ['Plain text']],
            ['accordion', 'details', 'summary [role="heading"]', 1, ['Vendor: Ada &amp; Co', 'Plain text', 'false'], ['0 units', '<em>Plain text</em>']],
            ['accordiontable', 'details', 'summary [role="heading"]', 2, ['Vendor: Ada &amp; Co', '0 units', 'Plain text'], ['<em>Plain text</em>']],
            ['card', '.mjr-layout__item.c-card', 'h2', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],
            ['box', '.mjr-layout__item', '.c-box', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],
            ['block', '.mjr-layout__item', '.c-block', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],
            ['collection', '.mjr-layout__item', '.c-collection__item', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],
            ['compressed', '.mjr-layout__item', '.archive-compressed__article', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],
            ['newsitem', '.mjr-layout__item', '[data-component="newsItem"], [data-component="newsitem"]', 1, ['Vendor: Ada &amp; Co', 'Plain text'], ['<em>Plain text</em>']],

        ]) {
            await page.locator(`[data-mjr-layout="${view}"]`).click();
            await save(page);
            await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
            await openSettings(page);
            assert.equal(await source.inputValue(), 'https://json-render.invalid/catalog');
            assert.equal(await page.locator(`[data-mjr-layout="${view}"]`).getAttribute('aria-pressed'), 'true');
            await page.locator('.mjr-field-entry.is-selected').first().getByRole('button', { name: /name/ }).first().click();
            assert.equal(await page.locator('#mjr-heading-0-prefix').inputValue(), 'Vendor: ');
            assert.equal(await page.locator('.mjr-formatters').first().locator('.mjr-formatter-row').count(), 2);
            await assertInitialStyles(await guest.request.get(link), [componentByLayout[view]]);
            const result = await page.request.get(output.href);
            assert.equal(result.status(), 200, await result.text());
            const html = await result.json();
            const counts = await page.evaluate(({ html, itemSelector, headingSelector }) => {
                const template = document.createElement('template');
                template.innerHTML = html;
                return Array.from(template.content.querySelectorAll(itemSelector),
                    (item) => item.querySelectorAll(headingSelector).length);
            }, { html, itemSelector, headingSelector });
            assert.deepEqual(counts, [headings, headings], `${view} should render two matching records
${html}`);
            for (const value of required) assert.ok(html.includes(value), `${view} should contain ${value}\n${html}`);
            for (const value of prohibited) assert.ok(!html.includes(value), `${view} should omit ${value}\n${html}`);
        }

        await page.locator('[data-mjr-layout="card"]').click();
        const imageField = page.locator('.mjr-field-entry').filter({ has: page.locator('[data-mjr-sample="/image"]') });
        await imageField.getByRole('button', { name: 'Image', exact: true }).click();
        await save(page);
        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        const savedImage = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings.fieldMap.appearance.image);
        assert.equal(savedImage, '/image');
        const imageHtml = await (await page.request.get(output.href)).json();
        assert.ok(imageHtml.includes('https://example.test/ada.jpg'), imageHtml);
        assert.ok(!imageHtml.includes('javascript:alert'), imageHtml);
        assert.ok(imageHtml.includes('Grace'), imageHtml);
        const cspPage = await page.evaluate((moduleId) => wp.apiFetch({ path: '/wp/v2/pages', method: 'POST', data: { title: 'CSP test', status: 'publish', content: `[modularity id="${moduleId}"]` } }), id);
        const cspResponse = await page.request.get(cspPage.link);
        await assertInitialStyles(cspResponse, ['card', 'image']);
        const cspHeader = cspResponse.headers()['content-security-policy'] || '';
        assert.match(cspHeader, /(?:^|;)\s*img-src[^;]*https:\/\/example\.test(?:\s|;|$)/, cspHeader);
        assert.ok(!cspHeader.includes('javascript:alert'), cspHeader);
        assert.ok(!/connect-src[^;]*example\.test/.test(cspHeader), cspHeader);
        const unrelatedPage = await page.evaluate(() => wp.apiFetch({ path: '/wp/v2/pages', method: 'POST', data: { title: 'Unrelated CSP', status: 'publish', content: '<p>No module here</p>' } }));
        const unrelatedCsp = (await page.request.get(unrelatedPage.link)).headers()['content-security-policy'] || '';
        assert.ok(!/img-src[^;]*example\.test/.test(unrelatedCsp), unrelatedCsp);

        await page.locator('[data-mjr-layout="accordiontable"]').click();
        await save(page);
        const anonymousPreview = new URL('?rest_route=/mod-json-render/v1/preview', site);
        const unauthorized = await guest.request.post(anonymousPreview.href, { data: { id, url: 'https://json-render.invalid/catalog' } });
        assert.equal(unauthorized.status(), 401);
        const publicOutput = await guest.request.get(output.href);
        assert.equal(publicOutput.status(), 200);

        const publicPage = await guest.newPage();
        await publicPage.route((url) => !origins.has(url.origin), (route) => route.abort());
        await publicPage.goto(link, { waitUntil: 'domcontentloaded' });
        const module = publicPage.locator(`[data-js-mod-json-render-container="${id}"]`);
        await module.locator('details > summary').filter({ hasText: 'Vendor: Ada & Co' }).waitFor();
        assert.equal(await module.locator('details').count(), 2);
        assert.ok(await module.locator('details').first().evaluate((element) =>
            getComputedStyle(element).getPropertyValue('--c-accordion--inset-padding-x').trim()));
        await page.getByRole('button', { name: 'Filter source records' }).click();
        await page.getByRole('button', { name: 'Add rule', exact: true }).click();
        await page.locator('.mjr-source-rule').getByLabel('Field').selectOption('/name');
        await page.locator('.mjr-source-rule').getByLabel('Value').fill('Ada & Co');
        await save(page);
        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        await page.getByRole('button', { name: 'Filter source records' }).click();
        assert.equal(await page.locator('.mjr-source-rule').getByLabel('Value').inputValue(), 'Ada & Co');
        const restricted = await (await guest.request.get(output.href)).json();
        assert.ok(restricted.includes('Ada &amp; Co'));
        assert.ok(!restricted.includes('Grace'));
        await page.locator('.mjr-source-rule').getByRole('button', { name: 'Remove rule' }).click();
        await source.fill('https://json-render.invalid/statistics');
        await source.press('Enter');
        await status.filter({ hasText: 'Data loaded.' }).waitFor();
        await page.getByRole('button', { name: 'Interactive results' }).click();
        await page.getByLabel('Enable filters and grouped results').check();
        await page.locator('[id="mjr-filters-%2Fdepartment"]').check();
        await page.locator('[id="mjr-filters-%2Frole"]').check();
        await page.locator('[id="mjr-groups-%2Fdepartment"]').check();
        await page.locator('[id="mjr-groups-%2Frole"]').check();
        await page.locator('#mjr-filters-label-0').fill('Department filter');
        await page.locator('#mjr-filters-label-1').fill('Job filter');
        await page.locator('#mjr-groups-label-0').fill('By department');
        await page.locator('#mjr-groups-label-1').fill('By role');
        await page.locator('#mjr-minimum').fill('2');
        await page.locator('#mjr-add-metric').click();
        await page.locator('#mjr-metric-field-0').selectOption('/age');
        await page.locator('#mjr-metric-label-0').fill('Mean age');
        for (const [index, [operation, label]] of [
            ['min', 'Minimum salary'], ['p10', 'Salary P10'], ['median', 'Median salary'],
            ['mean', 'Mean salary'], ['p90', 'Salary P90'], ['max', 'Maximum salary'],
        ].entries()) {
            const slot = index + 1;
            await page.locator('#mjr-add-metric').click();
            await page.locator('#mjr-metric-field-' + slot).selectOption('/salary');
            await page.locator('#mjr-metric-operation-' + slot).selectOption(operation);
            await page.locator('#mjr-metric-label-' + slot).fill(label);
            await page.locator('#mjr-metric-decimals-' + slot).fill('0');
        }
        await save(page);

        assert.equal((await guest.request.get(output.href)).status(), 404);
        const explorerUrl = new URL('?rest_route=/mod-json-render/v1/explore&id=' + id, site);
        const aggregates = await (await guest.request.get(explorerUrl.href)).json();
        assert.deepEqual(aggregates.rows.map((row) => row[0]), ['Culture', 'Parks']);
        assert.ok(!JSON.stringify(aggregates).includes('Avery'));
        assert.ok(!JSON.stringify(aggregates).includes('private-data'));

        const explorerNavigation = await publicPage.reload({ waitUntil: 'domcontentloaded' });
        await assertInitialStyles(explorerNavigation, ['button', 'field', 'form', 'group', 'select', 'table', 'tabs']);
        const explorer = publicPage.locator('.mjr-explorer');
        await explorer.getByRole('button', { name: 'Mean age' }).waitFor();
        assert.equal(await explorer.locator('.c-select').first().evaluate((element) =>
            getComputedStyle(element).position), 'relative');
        assert.equal(await explorer.locator('.c-tabs__header').evaluate((element) =>
            getComputedStyle(element).display), 'flex');
        assert.ok(await explorer.locator('.c-table').evaluate((element) =>
            getComputedStyle(element).getPropertyValue('--c-table--border').trim()));
        await explorer.getByRole('button', { name: 'Mean age' }).click();
        await explorer.getByRole('button', { name: 'Mean age' }).click();
        assert.match(await explorer.locator('tbody tr').first().innerText(), /Parks/);
        await explorer.locator('.c-select select[data-mjr-filter="0"]').selectOption({ label: 'Culture' }, { force: true });
        await explorer.locator('.c-select select[data-mjr-filter="1"]').selectOption({ label: 'Advisor' }, { force: true });
        await explorer.getByRole('status').filter({ hasText: /^1 group$/ }).waitFor();
        assert.match(await explorer.locator('tbody tr').first().innerText(), /Culture/);
        await explorer.getByLabel('Minimum group size').fill('3');
        await explorer.getByLabel('Minimum group size').press('Tab');
        await explorer.getByText('No results match the selection.').waitFor();
        await explorer.getByRole('button', { name: 'Reset filters' }).click();
        await explorer.getByRole('status').filter({ hasText: /^2 groups$/ }).waitFor();
        await explorer.getByRole('tab', { name: 'By role' }).click();
        await explorer.getByRole('rowheader', { name: 'Advisor' }).waitFor();
        assert.equal(await explorer.getByRole('tab', { name: 'Individual records' }).count(), 0);

        await page.goto(edit.href, { waitUntil: 'domcontentloaded' });
        await openSettings(page);
        await page.getByRole('button', { name: 'Interactive results' }).click();
        assert.equal(await page.locator('#mjr-filters-label-0').inputValue(), 'Department filter');
        assert.equal(await page.locator('#mjr-groups-label-0').inputValue(), 'By department');
        assert.equal(await explorer.locator('.c-select').count(), 2);
        assert.equal(await explorer.locator('.c-tabs').count(), 1);
        assert.equal(await explorer.locator('.c-table').count(), 1);
        await page.getByLabel('Allow individual records').check();
        await save(page);
        await publicPage.reload({ waitUntil: 'domcontentloaded' });
        await explorer.getByRole('tab', { name: 'Individual records' }).click();
        await explorer.getByRole('rowheader', { name: 'Vendor: Avery' }).waitFor();
        assert.ok(!(await explorer.innerText()).includes('private-data'));
        await page.evaluate(() => {
            const block = wp.data.select('core/block-editor').getBlocks()[0];
            const settings = block.attributes.jsonRenderSettings;
            const headings = settings.fieldMap.heading.map((field, i) => i === 0 ? { ...field, formatters: ['upper'] } : { ...field, item: { value: '/age' }, heading: 'Age', prefix: '', suffix: '', formatters: ['number'] });
            wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { jsonRenderSettings: { ...settings, fieldMap: { ...settings.fieldMap, heading: headings } } });
        });
        await save(page);
        await publicPage.reload({ waitUntil: 'domcontentloaded' });
        await explorer.getByRole('tab', { name: 'Individual records' }).click();
        await explorer.getByRole('rowheader', { name: 'Vendor: AVERY' }).waitFor();
        await explorer.getByRole('button', { name: 'Age', exact: true }).click();
        assert.match(await explorer.locator('tbody tr').first().innerText(), /30/);
        const formattedRecordsUrl = new URL(explorerUrl.href); formattedRecordsUrl.searchParams.set('view', 'records');
        const formattedRecords = await (await guest.request.get(formattedRecordsUrl.href)).json();
        assert.equal(formattedRecords.rows[0][1], 30);
        assert.equal(formattedRecords.displayRows[0][0], 'Vendor: AVERY');
        await page.evaluate(() => {
            const block = wp.data.select('core/block-editor').getBlocks()[0];
            const settings = block.attributes.jsonRenderSettings;
            const headings = settings.fieldMap.heading.map((field, i) => i === 0 ? { ...field, formatters: ['trim', 'ucfirst'] } : { ...field, item: { value: '/stats/stock.count' }, heading: 'Stock', suffix: ' units', formatters: [] });
            wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { jsonRenderSettings: { ...settings, fieldMap: { ...settings.fieldMap, heading: headings } } });
        });
        await save(page);
        await publicPage.reload({ waitUntil: 'domcontentloaded' });
        if (process.env.JSON_RENDER_SCREENSHOT) {
            await explorer.getByRole('tab', { name: 'By department' }).click();
            await explorer.getByRole('rowheader', { name: 'Culture' }).waitFor();
            await explorer.screenshot({ path: process.env.JSON_RENDER_SCREENSHOT });
        }
        await page.locator('[data-mjr-layout="card"]').click();
        await page.getByRole('button', { name: 'Images and appearance' }).click();
        await page.locator('#mjr-columns').selectOption('2');
        await save(page);
        const explorerCsp = (await guest.request.get(link)).headers()['content-security-policy'] || '';
        assert.match(explorerCsp, /(?:^|;)\s*img-src[^;]*https:\/\/example\.test(?:\s|;|$)/, explorerCsp);
        await publicPage.reload({ waitUntil: 'domcontentloaded' });
        await explorer.getByRole('tab', { name: 'Individual records' }).click();
        await explorer.locator('.mjr-layout--card .c-card').filter({ hasText: 'Vendor: Avery' }).waitFor();
        assert.equal(await explorer.locator('[data-mjr-record-sort]').evaluate((element) =>
            getComputedStyle(element).position), 'absolute');
        const recordImage = explorer.locator('.mjr-layout--card .c-image').first();
        assert.ok(await recordImage.evaluate((element) =>
            getComputedStyle(element).getPropertyValue('--c-image--font-size-caption').trim()));
        await explorer.locator('.c-select select[data-mjr-filter="0"]').selectOption({ label: 'Culture' }, { force: true });
        await explorer.getByRole('status').filter({ hasText: /^3 records$/ }).waitFor();
        assert.equal(await explorer.locator('.mjr-layout--card').evaluate((node) => node.style.getPropertyValue('--mjr-columns')), '2');
        assert.equal(await explorer.locator('.mjr-layout--card .c-card').count(), 3);
        assert.equal(await explorer.locator('.mjr-layout--card .c-card').filter({ hasText: 'Vendor: Taylor' }).count(), 0);
        await guest.close();
    } finally {
        await browser.close();
    }
});

async function assertInitialStyles(response, components) {
    const html = await response.text();
    const styles = html.match(/<link\b[^>]*rel=['"]stylesheet['"][^>]*>/g) ?? [];
    for (const component of components) {
        assert.ok(styles.some((tag) => tag.includes('/css/components/' + component + '.')),
            `The initial HTML should load ${component}.css`);
    }
}

async function openSettings(page) {
    await dismissGuide(page);
    await page.locator('#mjr-url').waitFor();
}

async function dismissGuide(page) {
    const guide = page.locator('.edit-post-welcome-guide .components-modal__header button');
    if (await guide.isVisible()) await guide.click();
}

async function save(page) {
    await page.evaluate(async () => {
        await wp.data.dispatch('core/editor').savePost();
    });
    await page.waitForFunction(() => {
        const editor = wp.data.select('core/editor');
        return !editor.isSavingPost() && editor.didPostSaveRequestSucceed();
    });
}
