const { chromium, request } = require('playwright');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtures = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtures, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtures, 'bazaraki-test-fixtures.json')));
const results = [];
const snippets = locale => JSON.parse(fs.readFileSync(path.join(root, `src/Resources/app/administration/src/module/stpi-bazaraki/snippet/${locale}.json`)))['stpi-bazaraki'];
function check(value, name) { results.push({ name, passed: !!value }); fs.writeFileSync(path.join(root, 'artifacts/e2e-extended.json'), JSON.stringify({status:'running',results},null,2)); if (!value) throw new Error(name); }
function responseWait(page, predicate) { const pending=page.waitForResponse(predicate,{timeout:90000}); pending.catch(()=>{}); return pending; }
function redact(message) { let text = String(message).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED'); for (const user of Object.values(credentials)) text = text.split(user.password).join('REDACTED'); return text; }
async function dismissUpdate(page) {
    const title = page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first();
    if (!(await title.isVisible().catch(() => false))) return;
    const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
    const close = alert.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
    if (await close.count()) await close.click();
    else await alert.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
}
async function login(browser, user) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
    const page = await context.newPage(); page.setDefaultTimeout(60000);
    await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), () => dismissUpdate(page));
    await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await page.locator('input[name="sw-field--username"]').fill(user.username);
    await page.locator('input[name="sw-field--password"]').fill(user.password);
    const reloaded = responseWait(page, r => r.request().isNavigationRequest() && new URL(r.url()).pathname.replace(/\/$/, '').endsWith('/admin') && r.status() === 200, { timeout: 90000 });
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await reloaded; await page.locator('.sw-admin-menu').waitFor({ timeout: 90000 });
    return { context, page };
}
async function plugin(page, withPlans) {
    const ready = responseWait(page, r => r.url().endsWith(`/api/_action/stpi-bazaraki/${withPlans ? 'plans' : 'state'}`) && r.status() === 200, { timeout: 90000 });
    await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 }); await ready;
}
async function screenshot(page, name) { await dismissUpdate(page); await page.screenshot({ path: path.join(root, 'store/assets/screenshots', name), fullPage: true }); }
(async () => {
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base });
    let englishId;
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Extended native OAuth login');
        const token = (await oauth.json()).access_token;
        const headers = { Authorization: `Bearer ${token}` };
        const localeId = async code => {
            const response = await api.post('/api/search/locale', { headers, data: { limit: 1, filter: [{ type: 'equals', field: 'code', value: code }] } });
            check(response.status() === 200, `Native locale lookup ${code}`);
            const rows = (await response.json()).data; if (!rows.length) throw new Error(`Locale unavailable: ${code}`); return rows[0].id;
        };
        englishId = await localeId('en-GB');
        const setLocale = async id => {
            const verified = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'user-verified', username: credentials.admin.username, password: credentials.admin.password } });
            if (verified.status() !== 200) throw new Error('Native synthetic password reverification failed');
            const verifiedToken = (await verified.json()).access_token;
            const response = await api.patch('/api/_info/me', { headers: { Authorization: `Bearer ${verifiedToken}` }, data: { localeId: id } });
            if (response.status() >= 300) { const error = await response.json(); throw new Error(`Native locale profile update HTTP ${response.status()}: ${(error.errors || []).map(x => x.code + ': ' + x.detail).join('; ')}`); }
            check(true, 'Own synthetic locale saved through native profile API');
        };
        try {
            for (const locale of ['de-DE', 'el-GR']) {
                await setLocale(await localeId(locale));
                const { context, page } = await login(browser, credentials.admin);
                try {
                    const t = snippets(locale); await plugin(page, true);
                    await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
                    check(await page.getByText(t.contractNotice, { exact: true }).isVisible(), `${locale} real translated merchant XML notice`);
                    await screenshot(page, `dashboard-${locale}.png`);
                    await page.getByRole('tab', { name: t.mappings, exact: true }).click();
                    await page.getByRole('button').filter({ hasText: t.categories['263'] }).first().click();
                    check(await page.getByText(`${t.attributes.condition} *`, { exact: true }).isVisible(), `${locale} category-specific required attribute translated`);
                    await screenshot(page, `mapping-${locale}.png`);
                    await page.getByRole('tab', { name: t.listings, exact: true }).click();
                    await page.getByRole('button', { name: t.loadProducts, exact: true }).click();
                    await page.getByText('Synthetic laptop', { exact: true }).first().waitFor();
                    check(await page.getByText(t.states.invalid, { exact: true }).isVisible(), `${locale} local listing state translated`);
                    await screenshot(page, `listings-${locale}.png`);
                    await page.getByRole('tab', { name: t.plans, exact: true }).click();
                    check(await page.getByRole('button', { name: t.professional, exact: true }).isDisabled(), `${locale} unregistered purchase remains disabled`);
                    await screenshot(page, `plans-${locale}.png`);
                } finally { await context.close(); }
            }
        } finally { if (englishId) await setLocale(englishId); }
        {
            const t = snippets('en-GB'); const { context, page } = await login(browser, credentials.viewer);
            try {
                await plugin(page, false); await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
                check(await page.getByRole('tab', { name: t.setup, exact: true }).count() === 0, 'Viewer cannot see configuration tab');
                check(await page.getByRole('tab', { name: t.plans, exact: true }).count() === 0, 'Viewer cannot see account/purchase tab');
                check(await page.getByRole('button', { name: t.generate, exact: true }).count() === 0, 'Viewer cannot see generation action');
                await page.getByRole('tab', { name: t.listings, exact: true }).click();
                await page.getByRole('button', { name: t.loadProducts, exact: true }).click();
                await page.getByText('Synthetic laptop', { exact: true }).first().waitFor();
                check(await page.getByRole('button', { name: t.export, exact: true }).count() === 0, 'Viewer cannot export local report');
                await screenshot(page, 'viewer-en-GB.png');
            } finally { await context.close(); }
        }
        {
            const t = snippets('en-GB'); const { context, page } = await login(browser, credentials.admin);
            try {
                await page.goto(`${base}/admin#/sw/product/detail/${fixture.productId}/stpi-bazaraki`, { waitUntil: 'domcontentloaded', timeout: 90000 });
                await page.getByRole('heading', { name: t.title, exact: true }).waitFor({ timeout: 90000 });
                const field = page.getByLabel(t.feed, { exact: true });
                const loaded = responseWait(page, r => r.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && r.status() === 200, { timeout: 90000 });
                console.log(JSON.stringify({productFeedControl:await field.evaluate(el=>({tag:el.tagName,role:el.getAttribute('role')}))}));
                if ((await field.evaluate(el => el.tagName)) === 'SELECT') await field.selectOption(fixture.feedId);
                else { await field.click(); await page.getByText('Synthetic local validation feed', { exact: true }).click(); }
                await loaded;
                const card = page.locator('.mt-card').filter({ has: page.getByRole('heading', { name: t.title, exact: true }) });
                await card.locator('.mt-loader').waitFor({ state: 'hidden' });
                await card.getByLabel(t.include, { exact: true }).check();
                const saved = responseWait(page, r => r.url().endsWith('/api/_action/stpi-bazaraki/override') && r.request().method() === 'POST' && r.status() === 200, { timeout: 90000 });
                await card.getByRole('button', { name: t.save, exact: true }).click(); await saved;
                const persisted = await api.get(`/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`.replace(/^\//, '/api/'), { headers });
                check(persisted.status() === 200 && (await persisted.json()).settings.enabled === true, 'Product-detail configuration round trip through native UI and actual DAL');
                await screenshot(page, 'product-detail-en-GB.png');
            } catch (error) { await page.screenshot({path:path.join(root,'artifacts/product-detail-failure.png'),fullPage:true}).catch(()=>{}); console.log(JSON.stringify({productDetailText:(await page.locator('body').innerText()).slice(-3500)})); throw error; } finally { await context.close(); }
        }
    } finally { await api.dispose(); await browser.close(); }
})().then(() => {
    fs.writeFileSync(path.join(root, 'artifacts/e2e-extended.json'), JSON.stringify({ status: 'passed', results, remoteImportTests: false, officialIapTests: false }, null, 2));
    console.log(JSON.stringify({ status: 'passed', checks: results.length }));
}).catch(error => {
    fs.writeFileSync(path.join(root, 'artifacts/e2e-extended.json'), JSON.stringify({ status: 'failed', error: redact(error.message), results }, null, 2));
    console.error(redact(error.message)); process.exit(1);
});
