const { chromium, request } = require('playwright');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const t = JSON.parse(fs.readFileSync(path.join(root, 'src/Resources/app/administration/src/module/stpi-bazaraki/snippet/en-GB.json')))['stpi-bazaraki'];
const artifact = path.join(root, 'artifacts/e2e-mapping-bulk.json');
const results = [];
const id = () => crypto.randomBytes(16).toString('hex');
const entity = row => row?.attributes ? { id: row.id, ...row.attributes } : row;

function redact(message) {
    let safe = String(message).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED');
    for (const user of Object.values(credentials)) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function progress(status, extra = {}) {
    fs.writeFileSync(artifact, JSON.stringify({ status, results, remoteImportTests: false, officialIapTests: false, ...extra }, null, 2));
}
function check(condition, name) {
    results.push({ name, passed: !!condition });
    progress('running');
    if (!condition) throw new Error(name);
}
function responseWait(page, predicate) {
    const promise = page.waitForResponse(predicate, { timeout: 90000 });
    promise.catch(() => {});
    return promise;
}
async function dismissUpdate(page) {
    const notification = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
    if (!(await notification.isVisible().catch(() => false))) return;
    const close = notification.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
    if (await close.count()) await close.click();
    else await notification.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
}
async function login(browser, user) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
    const page = await context.newPage();
    page.setDefaultTimeout(60000);
    await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), () => dismissUpdate(page));
    await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await page.locator('input[name="sw-field--username"]').fill(user.username);
    await page.locator('input[name="sw-field--password"]').fill(user.password);
    const reloaded = responseWait(page, response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200);
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await reloaded;
    await page.locator('.sw-admin-menu').waitFor({ timeout: 90000 });
    const ready = responseWait(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/${user === credentials.admin ? 'plans' : 'state'}`) && response.status() === 200);
    await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await ready;
    await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
    return { context, page };
}
async function chooseValue(page, control, value, label) {
    if ((await control.evaluate(element => element.tagName)) === 'SELECT') await control.selectOption(value);
    else {
        await control.click();
        await page.getByText(label, { exact: true }).last().click();
    }
}
async function chooseEntity(page, label, search, resultLabel) {
    const input = page.getByLabel(label, { exact: true });
    // Native single selects hide the search input while collapsed. Open the
    // visible selection surface first, just as a merchant does.
    await page.locator('.sw-select').filter({ has: input }).locator('.sw-select__selection').click();
    await input.fill(search);
    await page.locator('.sw-select-result-list').getByText(resultLabel, { exact: true }).last().click();
}

(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Explicit disposable BAZARAKI_TEST_INSTALLATION=1 acknowledgement is required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let headers;
    let originalMapping;
    let originalCustomFields;
    let productRead = false;
    let customSetCreated = false;
    let page;
    const customSetId = id();
    const customFieldId = id();
    const customName = `bz_browser_condition_${customFieldId.slice(-12)}`;
    const sourceValue = 'merchant-browser-new';
    const call = async (endpoint, method = 'GET', data) => api.fetch(`/api/${endpoint}`, { method, headers, data });
    const successful = async (response, name) => {
        if (response.status() >= 300) {
            const body = await response.json().catch(() => ({}));
            throw new Error(`${name}: HTTP ${response.status()} ${(body.errors || []).map(error => `${error.code}: ${error.detail}`).join('; ')}`);
        }
        return response;
    };
    const mappingPayload = mapping => Object.fromEntries(['id', 'feedId', 'shopwareCategoryId', 'bazarakiCategory', 'attributes'].map(key => [key, mapping[key]]));
    const readMapping = async () => {
        const response = await successful(await call('_action/stpi-bazaraki/configuration/mapping?limit=100'), 'Read actual mapping configuration');
        const row = (await response.json()).items.find(item => item.id === fixture.mappingId);
        if (!row) throw new Error('Native fixture mapping was not found');
        return row;
    };
    const readOverride = async () => {
        const response = await successful(await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`), 'Read actual product selection');
        return (await response.json()).settings;
    };
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Native administration OAuth setup succeeds');
        headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        originalMapping = await readMapping();
        check(originalMapping.attributes.condition.source === 'static' && originalMapping.attributes.condition.value === '2', 'Fixture starts with static new-condition mapping');
        const nativeProduct = entity((await (await successful(await call(`product/${fixture.productId}`), 'Read synthetic native product')).json()).data);
        originalCustomFields = nativeProduct.customFields ?? null;
        productRead = true;
        await successful(await call('custom-field-set', 'POST', {
            id: customSetId, name: `bz_browser_set_${customSetId.slice(-12)}`, active: true, global: true,
            config: { label: { 'en-GB': 'Synthetic browser mapping' } },
            relations: [{ id: id(), entityName: 'product' }],
            customFields: [{ id: customFieldId, name: customName, type: 'text', active: true, config: { componentName: 'mt-text-field', customFieldType: 'text', label: { 'en-GB': 'Synthetic browser condition' } } }],
        }), 'Create product-related synthetic custom field set');
        customSetCreated = true;
        await successful(await call(`product/${fixture.productId}`, 'PATCH', { customFields: { ...(originalCustomFields || {}), [customName]: sourceValue } }), 'Assign native product custom-field value');
        check(true, 'Synthetic custom field and product data created through real native API');
        const admin = await login(browser, credentials.admin);
        page = admin.page;
        try {
            await page.getByRole('tab', { name: t.mappings, exact: true }).click();
            await page.getByRole('button').filter({ hasText: `${t.categories['263']} · ${fixture.categoryId}` }).click();
            const condition = page.locator('fieldset').filter({ has: page.locator('legend', { hasText: new RegExp(`^${t.attributes.condition} \\*$`) }) });
            await chooseValue(page, condition.getByLabel(`${t.mappingSource}: ${t.attributes.condition}`, { exact: true }), 'customField', t.mappingSources.customField);
            await chooseEntity(page, `${t.mappingCustomField}: ${t.attributes.condition}`, customName, customName);
            await condition.getByText(`${t.mappingSavedField}: ${customName}`, { exact: true }).waitFor();
            await condition.getByRole('button', { name: t.mappingAddValue, exact: true }).click();
            await condition.getByLabel(t.mappingSourceValue, { exact: true }).fill(sourceValue);
            await chooseValue(page, condition.getByLabel(t.mappingTargetValue, { exact: true }), '2', t.values.condition['2']);
            const mappingSaved = responseWait(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/mapping') && response.request().method() === 'POST' && response.status() === 200);
            await page.getByRole('button', { name: t.save, exact: true }).click();
            await mappingSaved;
            const savedMapping = await readMapping();
            check(savedMapping.attributes.condition.source === 'customField' && savedMapping.attributes.condition.field === customName && savedMapping.attributes.condition.values[sourceValue] === '2', 'Native mapping UI persists custom-field source and allowed value translation');
            const products = await successful(await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/products?limit=25`), 'Read native mapped products');
            check((await products.json()).items.find(item => item.productId === fixture.productId)?.attributes.condition === '2', 'Actual ProductCatalog resolves UI custom-field mapping to taxonomy condition 2');
            await page.screenshot({ path: path.join(root, 'artifacts/mapping-custom-field-native.png'), fullPage: true });
            await page.getByRole('tab', { name: t.listings, exact: true }).click();
            const chooseProduct = async () => {
                const input = page.getByLabel(t.bulkProducts, { exact: true });
                await input.click();
                await input.fill(nativeProduct.productNumber);
                await page.locator('.sw-select-result-list').getByText(nativeProduct.name || nativeProduct.translated?.name, { exact: true }).last().click();
                await input.press('Escape');
            };
            const batch = async (buttonLabel, expected, name) => {
                await chooseProduct();
                const saved = responseWait(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/selection`) && response.request().method() === 'POST' && response.status() === 200);
                await page.getByRole('button', { name: buttonLabel, exact: true }).click();
                const response = await saved;
                check((await response.json()).updated === 1, `${name}: actual batch endpoint updates selected product`);
                const settings = await readOverride();
                check(Object.entries(expected).every(([key, value]) => settings[key] === value), `${name}: actual saved local flags match`);
            };
            await batch(t.bulkExclude, { enabled: false }, 'Native product batch exclusion');
            await batch(t.bulkInclude, { enabled: true, sold: false }, 'Native product batch opt-in');
            await batch(t.bulkSold, { enabled: true, sold: true }, 'Native product batch sold action');
            await batch(t.bulkInclude, { enabled: true, sold: false }, 'Native product batch restore');
            await page.screenshot({ path: path.join(root, 'artifacts/listings-bulk-native.png'), fullPage: true });
        } catch (error) {
            await page.screenshot({ path: path.join(root, 'artifacts/mapping-bulk-failure.png'), fullPage: true }).catch(() => {});
            throw error;
        } finally { await admin.context.close(); page = null; }
        const viewer = await login(browser, credentials.viewer);
        page = viewer.page;
        try {
            await page.getByRole('tab', { name: t.listings, exact: true }).click();
            check(await page.getByLabel(t.bulkProducts, { exact: true }).count() === 0, 'Viewer cannot see product batch selection');
            for (const label of [t.bulkInclude, t.bulkExclude, t.bulkSold]) check(await page.getByRole('button', { name: label, exact: true }).count() === 0, `Viewer cannot see batch action: ${label}`);
        } finally { await viewer.context.close(); page = null; }
    } catch (error) {
        if (page) await page.screenshot({ path: path.join(root, 'artifacts/mapping-bulk-failure.png'), fullPage: true }).catch(() => {});
        throw error;
    } finally {
        const cleanupErrors = [];
        const cleanup = async (name, task) => { try { await task(); } catch (error) { cleanupErrors.push(`${name}: ${redact(error.message)}`); } };
        if (headers) {
            if (originalMapping) await cleanup('Restore static mapping', async () => successful(await call('_action/stpi-bazaraki/mapping', 'POST', mappingPayload(originalMapping)), 'Restore original mapping'));
            if (productRead) await cleanup('Restore native product custom fields', async () => {
                await successful(await call(`product/${fixture.productId}`, 'PATCH', { customFields: null }), 'Clear synthetic custom field value');
                if (originalCustomFields !== null) await successful(await call(`product/${fixture.productId}`, 'PATCH', { customFields: originalCustomFields }), 'Restore original product custom fields');
            });
            if (customSetCreated) await cleanup('Delete synthetic field set', async () => successful(await call(`custom-field-set/${customSetId}`, 'DELETE'), 'Delete synthetic custom field set'));
            await cleanup('Restore local product selection', async () => successful(await call(`_action/stpi-bazaraki/feed/${fixture.feedId}/selection`, 'POST', { productIds: [fixture.productId], settings: { enabled: true, sold: false } }), 'Restore local selection'));
        }
        await api.dispose();
        await browser.close();
        if (cleanupErrors.length) throw new Error(`Cleanup failed: ${cleanupErrors.join('; ')}`);
        if (headers) check(true, 'Original mapping/custom fields restored, synthetic field set removed, local selection restored');
    }
})().then(() => {
    progress('passed');
    console.log(JSON.stringify({ status: 'passed', checks: results.length }));
}).catch(error => {
    progress('failed', { error: redact(error.message) });
    console.error(redact(error.message));
    process.exit(1);
});
