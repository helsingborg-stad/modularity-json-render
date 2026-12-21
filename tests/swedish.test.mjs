import assert from 'node:assert/strict';
import test from 'node:test';
import { chromium } from 'playwright';
const { JSON_RENDER_SITE: site, JSON_RENDER_LOGIN: login, JSON_RENDER_ADMIN: admin, JSON_RENDER_USER: user, JSON_RENDER_PASSWORD: password } = process.env;
test('Swedish editor maps fields in one list and switches filtering modes', { timeout: 90000 }, async () => {
    const browser = await chromium.launch({ channel: process.env.JSON_RENDER_BROWSER_CHANNEL });
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    page.setDefaultTimeout(20000);
    const origins = new Set([site, login, admin].map((value) => new URL(value).origin));
    await page.route((url) => !origins.has(url.origin), (route) => route.abort());
    try {
        const target = new URL('post-new.php?post_type=mod-json-render&is_thickbox=true&is_inline=true', admin);
        const url = new URL(login); url.searchParams.set('redirect_to', target.href);
        await page.goto(url.href, { waitUntil: 'networkidle' }); await page.locator('#user_login').fill(user); await page.locator('#user_pass').fill(password);
        await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('#wp-submit').click()]);
        await page.goto(target.href, { waitUntil: 'domcontentloaded' });
        await page.addStyleTag({ content: ".components-modal__screen-overlay:has(.edit-post-welcome-guide){display:none!important}" });
        await page.locator("#mjr-url").waitFor();
        await page.evaluate(() => wp.data.dispatch("core/preferences").set("core/edit-post", "welcomeGuide", false));
        await page.keyboard.press("Escape");
        await page.locator('#mjr-url').fill('https://json-render.invalid/catalog');
        await page.locator('#mjr-url').press('Enter');
        await page.locator('[data-mjr-layout="table"]').click();
        await page.getByLabel('Expanderbara rader').check();
        const content = page.locator('.mjr-content');
        for (const key of ['name', 'fee']) {
            await content.locator('button[aria-label="Lägg till data"]').click();
            await content.locator('input[role=combobox]').last().fill(key);
            await content.locator('[role=option]').first().click();
        }
        assert.equal(await content.locator('.mjr-mapping').count(), 2);
        await content.getByText('Formatera', { exact: true }).click();
        const picker = content.getByLabel('Lägg till formatering', { exact: true });
        await picker.selectOption({ label: 'Ersätt värde' });
        await content.getByLabel('Exakt värde').fill('ingenavgift');
        await content.getByLabel('Ersätt med').fill('Gratis');
        await picker.selectOption('trim');
        await content.locator('.mjr-format-line').last().locator('button').first().click();
        assert.match(await content.locator('.mjr-format-line').last().innerText(), /Ersätt värde/);
        assert.equal(await content.getByLabel('Ersätt med').inputValue(), 'Gratis');
        assert.equal(await content.locator('.mjr-query-row select').count(), 1);
        if (process.env.JSON_RENDER_MAPPING) await content.locator('.mjr-mapping').last().screenshot({path: process.env.JSON_RENDER_MAPPING});
        assert.ok(await content.evaluate(el => el.scrollWidth <= el.clientWidth), await content.evaluate(el =>
            [...el.querySelectorAll('*')].filter(n => n.getBoundingClientRect().right > el.getBoundingClientRect().right)
                .map(n => n.tagName + '.' + n.className).slice(0, 5).join(', ')));
        await page.locator("button").filter({hasText:"Sökning och filter"}).click();
        assert.ok(await page.getByRole('radio', { name: 'Klient', includeHidden: true }).isChecked());
        await page.getByRole('radio', { name: 'Backend', includeHidden: true }).check();
        assert.ok(await page.getByRole('radio', { name: 'Backend', includeHidden: true }).isChecked());
    } finally {
        await browser.close();
    }
});
