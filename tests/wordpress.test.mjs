import assert from 'node:assert/strict';
import test from 'node:test';
import { chromium } from 'playwright';

const { JSON_RENDER_SITE: site, JSON_RENDER_LOGIN: login, JSON_RENDER_ADMIN: admin,
    JSON_RENDER_USER: user, JSON_RENDER_PASSWORD: password } = process.env;

test('maps API fields, publishes ten layouts and exposes configurable interactive results', { timeout: 320000 }, async () => {
    assert.ok(site && login && admin && user && password, 'Configure the disposable test site as documented in README.md.');
    const browser = await chromium.launch({ channel: process.env.JSON_RENDER_BROWSER_CHANNEL });
    const page = await browser.newPage();
    page.setDefaultTimeout(20000);
    page.on("pageerror", e => console.log(e.stack.slice(0,350)));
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
        await page.addStyleTag({ content: ".components-modal__screen-overlay:has(.edit-post-welcome-guide){display:none!important}" });
        await source.waitFor();
        await page.evaluate(() => wp.data.dispatch("core/preferences").set("core/edit-post", "welcomeGuide", false));
        await page.keyboard.press("Escape");
        const status = page.locator('.interface-interface-skeleton__sidebar .components-notice');
        await source.fill('https://json-render.invalid/error');
        await page.getByRole('button', { name: 'Load data', exact: true }).click();
        await status.filter({ hasText: 'Could not load a JSON object or array from this URL.' }).waitFor();
        await source.fill('https://json-render.invalid/catalog');
        await source.press('Enter');
        await status.filter({ hasText: 'Data loaded.' }).waitFor();

        await page.locator('[data-mjr-layout="card"]').click();
        const fields = page.locator('.mjr-mapping');
        assert.equal(await fields.count(), 0);
        const add = async name => {
            await page.getByRole('button', { name: 'Add data', exact: true }).click();
            const combo = page.locator('.mjr-content input[role=combobox]').last();
            await combo.fill(name);
            await page.locator(".mjr-content [role=option]").first().waitFor();
            await page.locator(".mjr-content [role=option]").first().click();
            await fields.last().locator('.mjr-query-row').waitFor();
        };
        await add('name');
        await add('note');
        await fields.last().locator('.mjr-actions button').first().click();
        assert.match(await fields.first().innerText(), /note/);
        await fields.first().locator('.mjr-actions button').nth(1).click();
        await add('updated');
        await fields.last().locator('.mjr-mapping-line select').selectOption('metadata');
        await fields.last().locator('.mjr-formatters summary').click();
        await fields.last().getByLabel('Add formatter', { exact: true }).selectOption('datetime');
        await add('fee');
        const formatting = fields.last().locator('.mjr-formatters');
        await formatting.locator('summary').click();
        const picker = formatting.getByLabel('Add formatter', { exact: true });
        await picker.selectOption('replace');
        await formatting.getByLabel('Exact value').fill('ingenavgift');
        await formatting.getByLabel('Replace with').fill('gratis');
        await picker.selectOption('ucfirst');
        assert.equal(await formatting.locator('select').count(), 1);
        await add('image');
        await fields.last().locator('.mjr-mapping-line select').selectOption('image');
        await page.evaluate(() => wp.data.dispatch('core/editor').editPost({title:'Catalog', status:'publish'}));
        await save(page);
        const id = await page.evaluate(() => wp.data.select('core/editor').getCurrentPostId());
        const output = new URL('?rest_route=/mod-json-render/v1/get&id=' + id + '&html=1', site);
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

        const publicPage = await guest.newPage();
        for (const [view, component] of Object.entries(componentByLayout)) {
            const layout = ({ accordion: 'list', accordiontable: 'table' })[view] || view;
            await page.locator('[data-mjr-layout="' + layout + '"]').click();
            if (layout !== view) await page.getByLabel('Expandable rows').check();
            await save(page);
            await assertInitialStyles(await guest.request.get(link), [component]);
            const result = await guest.request.get(output.href);
            assert.equal(result.status(), 200);
            const html = await result.json();
            assert.match(html, /Ada &amp; Co/);
            assert.match(html, /Grace/);
            assert.doesNotMatch(html, /<em>Plain text<\/em>|javascript:alert/);
            if (view === 'card') {
                assert.match(html, /https:\/\/example.test\/ada.jpg/);
                assert.doesNotMatch(html, /mjr-layout__details/);
                assert.match(html, /2025-01-02 01:04/);
                assert.match(html, /Gratis/);
                assert.match(html, /Ingenavgift idag/);
                const csp = (await guest.request.get(link)).headers()['content-security-policy'] || '';
                assert.match(csp, /img-src[^;]*https:\/\/example\.test/);
                assert.doesNotMatch(csp, /connect-src[^;]*example\.test/);
            }
        }
        await source.fill('https://json-render.invalid/statistics');
        await source.press('Enter');
        await status.filter({ hasText: 'Data loaded.' }).waitFor();
        await checkArchives(page, publicPage, link, output);
        await guest.close();
    } catch (error) {
        console.log((await page.locator('body').innerText()).slice(-800));
        throw error;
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


async function save(page) {
    await page.evaluate(async () => {
        await wp.data.dispatch('core/editor').savePost();
    });
    await page.waitForFunction(() => {
        const editor = wp.data.select('core/editor');
        return !editor.isSavingPost() && editor.didPostSaveRequestSucceed();
    });
}

async function checkArchives(page, publicPage, link, output) {
    const original = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings);
    const set = settings => page.evaluate(settings => {
        const block = wp.data.select('core/block-editor').getBlocks()[0];
        wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { jsonRenderSettings: settings });
    }, settings);
    const settings = { ...original, view: 'card', fieldMap: { ...original.fieldMap,
        fields: [{ role: 'heading', heading: 'Name', item: { value: '/name' } }] },
        archive: { mode: 'client', search: true, pagination: true, pageSize: 2,
            filters: [{ path: '/department', label: 'Department' }], presets: [{ label: 'All', value: '' }, { label: 'Find Jordan', value: 'Jordan' }, { label: 'Parks', value: 'Parks', filterPath: '/department' }] } };
    await set({ ...settings, explorer: { enabled: true, allowRows: true, minimum: 5 } });
    await save(page);
    assert.equal((await publicPage.request.get(output.href)).status(), 404);
    assert.equal((await publicPage.request.get(output.href.replace('/get&', '/explore&'))).status(), 404);
    assert.doesNotMatch(await (await publicPage.request.get(link)).text(), /Avery|Jordan|private-data/);
    await set(settings);
    await page.getByRole('button', { name: 'Search and filters' }).click();
    assert.ok(await page.getByRole('radio', { name: 'Client', exact: true }).isChecked());
    await save(page);
    let requests = 0;
    publicPage.on('request', request => { if (decodeURIComponent(request.url()).includes('/v1/explore')) requests++; });
    publicPage.setDefaultTimeout(7500);
    await publicPage.goto(link, { waitUntil: 'load' });
    const archive = publicPage.locator('[data-mjr-archive]');
    const status = archive.locator('[role=status]');
    const cards = archive.locator('.mjr-layout__item:visible');
    const next = archive.locator('[data-js-pagination-next]');
    const search = archive.locator('input[data-mjr-param]');
    const filter = archive.locator('select[data-mjr-param]');
    try {
        await status.filter({ hasText: '7 records' }).waitFor();
        assert.equal(await cards.count(), 2);
        await next.click();
        await cards.filter({ hasText: 'Morgan' }).waitFor();
        await archive.locator('[data-js-pagination-index="3"] .c-button').click();
        await cards.filter({ hasText: 'Reese' }).waitFor();
        await filter.selectOption({ label: 'Culture' }, { force: true });
        await status.filter({ hasText: '3 records' }).waitFor();
        await search.fill('Jordan');
        await status.filter({ hasText: '1 record' }).waitFor();
        await search.fill('[');
        await status.filter({ hasText: 'No results' }).waitFor();
        await archive.locator('[data-mjr-reset]').click();
        await archive.getByRole('tab', { name: 'Find Jordan' }).click();
        await cards.filter({ hasText: 'Jordan' }).waitFor();
        assert.equal(await cards.count(), 1);
        await publicPage.setViewportSize({ width: 390, height: 900 });
        await archive.getByRole('tab', { name: 'Find Jordan' }).press('ArrowRight');
        const parks = archive.getByRole('tab', { name: 'Parks', exact: true });
        assert.equal(await parks.getAttribute('aria-selected'), 'true');
        assert.ok(await parks.evaluate(tab => {
            const parent = tab.parentElement.getBoundingClientRect();
            const rect = tab.getBoundingClientRect();
            return rect.left >= parent.left - 1 && rect.right <= parent.right + 1;
        }));
        assert.ok(await archive.evaluate(node => node.scrollWidth <= node.clientWidth));
        await status.filter({ hasText: '3 records' }).waitFor();
        await cards.filter({ hasText: 'Taylor' }).waitFor();
        assert.equal(requests, 0);
        if (process.env.JSON_RENDER_CLIENT_SCREENSHOT) await archive.screenshot({ path: process.env.JSON_RENDER_CLIENT_SCREENSHOT, animations: 'disabled' });
        await publicPage.setViewportSize({ width: 1280, height: 900 });
        await page.getByRole('radio', { name: 'Backend', exact: true }).check();
        await page.getByRole('button', { name: 'Add parameter' }).click();
        await page.getByLabel('API key name', { exact: true }).fill('dept');
        await page.getByLabel('Visitor label').fill('Department');
        await page.getByLabel('API value').first().fill('Parks');
        await page.locator('.mjr-option').first().getByLabel('Label', { exact: true }).fill('Parks and gardens');
        await page.getByRole('button', { name: 'Add option', exact: true }).click();
        await page.getByLabel('API value').last().fill('Culture');
        const settingsPanel = page.locator('.mjr-archive-options');
        await settingsPanel.getByRole('button', { name: 'Move up', exact: true }).click();
        assert.match(await settingsPanel.locator('.mjr-query-toggle').first().innerText(), /Department/);
        await settingsPanel.getByRole('button', { name: 'Move down', exact: true }).click();
        if (process.env.JSON_RENDER_ADMIN_SCREENSHOT) {
            const options = settingsPanel.locator('.mjr-query-row');
            await options.evaluate(node => node.scrollIntoView({ block: 'center' }));
            await options.screenshot({ path: process.env.JSON_RENDER_ADMIN_SCREENSHOT });
        }
        await page.locator('.mjr-query-toggle').filter({ hasText: 'Advanced' }).click();
        await page.getByLabel('Page or offset key').fill('page');
        await page.getByLabel('Page size key').fill('limit');
        const backend = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.jsonRenderSettings);
        assert.equal(backend.archive.parameters[0].key, 'q');
        await set({ ...backend, archive: { ...backend.archive, totalPath: '/total',
            presets: [{ label: 'All' }, { label: 'By department', parameters: [{ key: 'groupBy', value: 'department' }] }] } });
        await save(page);
        await publicPage.reload({ waitUntil: 'load' });
        await status.filter({ hasText: '7 records' }).waitFor();
        assert.equal(await cards.count(), 2);
        await next.click();
        await cards.filter({ hasText: 'Morgan' }).waitFor();
        await archive.locator('[data-js-pagination-index="3"] .c-button').click();
        await cards.filter({ hasText: 'Reese' }).waitFor();
        await publicPage.route(url => decodeURIComponent(url.href).includes('/v1/explore'), route =>
            route.fulfill({ status: 502, json: { code: 'source_error' } }), { times: 1 });
        await search.fill('Avery');
        await archive.getByRole('button', { name: 'Try again' }).click();
        assert.equal(await search.inputValue(), 'Avery');
        await cards.filter({ hasText: 'Avery' }).waitFor();
        assert.equal(await cards.count(), 1);
        await search.fill('');
        await filter.selectOption({ label: 'Parks and gardens' }, { force: true });
        await status.filter({ hasText: '3 records' }).waitFor();
        await cards.filter({ hasText: 'Taylor' }).waitFor();
        await archive.locator('[data-mjr-reset]').click();
        await archive.getByRole('tab', { name: 'By department' }).click();
        await cards.filter({ hasText: 'Grouped by API' }).waitFor();
        if (process.env.JSON_RENDER_BACKEND_SCREENSHOT) await archive.screenshot({ path: process.env.JSON_RENDER_BACKEND_SCREENSHOT });
        assert.ok(requests >= 5);
    } catch (error) {
        console.log((await publicPage.locator('body').innerText()).slice(0,800), await archive.count(), requests);
        throw error;
    }
    await set(original);
    await save(page);
    publicPage.setDefaultTimeout(20000);
}
