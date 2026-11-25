const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const TARGET_URL = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const pluginRoot = path.resolve(__dirname, '../..');
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json'), 'utf8'));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json'), 'utf8'));
const results = [];
function redact(message) {
    let safe = String(message).replace(/Bearer\s+[A-Za-z0-9._~-]+/g, 'Bearer REDACTED').replace(/(stpi-bazaraki\/feed\/[a-f0-9]{32}\/)[a-f0-9]{64}/g, '$1REDACTED');
    for (const user of Object.values(credentials)) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function check(condition, name) { results.push({ name, passed: !!condition }); fs.mkdirSync(path.join(pluginRoot, 'artifacts'), { recursive: true }); fs.writeFileSync(path.join(pluginRoot, 'artifacts/e2e.json'), JSON.stringify({ status: 'running', results, remoteImportTests: false }, null, 2)); if (!condition) throw new Error(name); }
(async () => {
    const browser = await chromium.launch({ headless: false });
    let activePage;
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
        context.request.setTimeout?.(180000);
        const page = await context.newPage();
        activePage = page;
        await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), async () => {
            const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
            const close = alert.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
            if (await close.count()) await close.click();
            else await alert.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
        });
        page.setDefaultTimeout(60000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const tokenFor = async (user) => {
            const response = await context.request.post(`${TARGET_URL}/api/oauth/token`, { timeout: 180000, data: { grant_type: 'password', client_id: 'administration', scopes: 'write', username: user.username, password: user.password } });
            check(response.status() === 200, 'Synthetic OAuth login');
            return (await response.json()).access_token;
        };
        const token = await tokenFor(credentials.admin);
        const viewer = await tokenFor(credentials.viewer);
        const call = async (endpoint, method = 'GET', data = undefined, auth = token) => context.request.fetch(`${TARGET_URL}/api/${endpoint}`, { timeout: 180000, method, data, headers: auth ? { Authorization: `Bearer ${auth}` } : {} });
        check((await call('_action/stpi-bazaraki/state', 'GET', undefined, null)).status() === 401, 'Unauthenticated API denied');
        check((await call('_action/stpi-bazaraki/state', 'GET', undefined, viewer)).status() === 200, 'Viewer can read dashboard');
        for (const [endpoint, method] of [['configuration/feed', 'GET'], [`feed/${fixture.feedId}/token`, 'POST'], ['account', 'POST'], ['plans', 'GET']]) {
            check((await call(`_action/stpi-bazaraki/${endpoint}`, method, method === 'POST' ? {} : undefined, viewer)).status() === 403, `Viewer denied ${endpoint}`);
        }
        check((await call('_action/stpi-bazaraki/price-preview', 'POST', { base: '100', rule: { percent: '10' } })).status() === 403, 'Real Core Basic entitlement denies pricing');
        check((await call(`_action/stpi-bazaraki/media/${'a'.repeat(32)}/optimize`, 'POST', {})).status() === 403, 'Real Core Basic entitlement denies media optimization');
        check((await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/generate`, 'POST', {})).status() === 409, 'Disabled feed cannot generate');
        const rotate1 = await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/token`, 'POST', {});
        check(rotate1.status() === 200, 'Admin can rotate feed token');
        const first = (await rotate1.json()).token;
        const rotate2 = await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/token`, 'POST', {});
        const second = (await rotate2.json()).token;
        check((await context.request.get(`${TARGET_URL}/stpi-bazaraki/feed/${fixture.feedId}/${first}.xml`)).status() === 404, 'Old feed token revoked over HTTP');
        check((await context.request.get(`${TARGET_URL}/stpi-bazaraki/feed/${fixture.feedId}/${second}.xml`)).status() === 503, 'Disabled feed never returns empty successful XML');
        const oversized = await call('_action/stpi-bazaraki/account', 'POST', { name: 'x'.repeat(140000), settings: {} });
        check(oversized.status() === 413, 'Oversized request rejected');
        const generic = await call('stpi-bz-feed', 'POST', { id: 'b'.repeat(32), accountId: fixture.accountId, name: 'Bypass', salesChannelId: fixture.salesChannelId, languageId: fixture.languageId, enabled: true, settings: {} });
        check(generic.status() >= 400 && generic.status() < 500, 'Generic DAL HTTP bypass rejected');
        const csv = await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/report`);
        const csvText = await csv.text();
        check(csv.status() === 200 && csv.headers()['content-type'].startsWith('text/csv') && csvText.includes('product_number'), 'Real local CSV diagnostics stream successfully');
        check(!csvText.includes(first) && !csvText.includes(second) && !csvText.includes('token_hash'), 'CSV diagnostics contain no feed secrets');
        await page.goto(`${TARGET_URL}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
        await page.locator('input[name="sw-field--username"]').fill(credentials.admin.username);
        await page.locator('input[name="sw-field--password"]').fill(credentials.admin.password);
        const nativeReload = page.waitForResponse(response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200, { timeout: 90000 });
        nativeReload.catch(() => {});
        await page.getByRole('button', { name: 'Log in', exact: true }).click();
        await nativeReload;
        await page.locator('.sw-admin-menu').waitFor({ timeout: 90000 });
        check(true, 'Native administration reload completes after real UI login');
        const pageReady = page.waitForResponse(response => response.url().endsWith('/api/_action/stpi-bazaraki/plans') && response.status() === 200, { timeout: 90000 });
        pageReady.catch(() => {});
        await page.goto(`${TARGET_URL}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 });
        await pageReady;
        await page.getByRole('heading', { name: 'Bazaraki Listing Manager', exact: true }).waitFor({ timeout: 90000 });
        check(await page.getByText('Manage Bazaraki Business XML data from Shopware.', { exact: false }).isVisible(), 'Business XML merchant workflow is visible');
        const shots = path.join(pluginRoot, 'store/assets/screenshots'); fs.mkdirSync(shots, { recursive: true });
        await page.screenshot({ path: path.join(shots, 'dashboard-en-GB.png'), fullPage: true });
        await page.getByText('Categories & attributes', { exact: true }).click();
        await page.getByText('Required fields are marked', { exact: false }).waitFor();
        await page.screenshot({ path: path.join(shots, 'mapping-en-GB.png'), fullPage: true });
        await page.getByText('Products & listings', { exact: true }).click();
        await page.getByRole('button', { name: 'Load products', exact: true }).click();
        await page.getByText('Synthetic laptop', { exact: true }).first().waitFor();
        check(await page.getByText('Synthetic laptop', { exact: true }).first().isVisible(), 'Selected products render through real API');
        await page.screenshot({ path: path.join(shots, 'listings-en-GB.png'), fullPage: true });
        await page.getByText('Plans & add-ons', { exact: true }).click();
        await page.getByText('Paid offers are not yet registered', { exact: false }).waitFor();
        check(await page.getByRole('button', { name: 'Professional', exact: true }).isDisabled(), 'Unregistered purchase is disabled');
        await page.screenshot({ path: path.join(shots, 'plans-en-GB.png'), fullPage: true });
        check(errors.length === 0, `No browser page errors: ${errors.join('; ')}`);
        await context.close();
    } catch (error) {
        if (activePage && !activePage.isClosed()) await activePage.screenshot({ path: path.join(pluginRoot, 'artifacts/main-browser-failure.png'), fullPage: true }).catch(() => {});
        throw error;
    } finally { await browser.close(); }
})().then(() => {
    fs.mkdirSync(path.join(pluginRoot, 'artifacts'), { recursive: true });
    fs.writeFileSync(path.join(pluginRoot, 'artifacts/e2e.json'), JSON.stringify({ status: 'passed', results, remoteImportTests: false }, null, 2));
    console.log(JSON.stringify({ status: 'passed', checks: results.length }));
}).catch(error => {
    fs.mkdirSync(path.join(pluginRoot, 'artifacts'), { recursive: true });
    fs.writeFileSync(path.join(pluginRoot, 'artifacts/e2e.json'), JSON.stringify({ status: 'failed', error: redact(error.message), results: JSON.parse(redact(JSON.stringify(results))) }, null, 2));
    console.error(redact(error.message)); process.exit(1);
});
