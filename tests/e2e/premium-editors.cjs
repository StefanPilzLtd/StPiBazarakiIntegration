const { chromium, request } = require('playwright');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const t = JSON.parse(fs.readFileSync(path.join(root, 'src/Resources/app/administration/src/module/stpi-bazaraki/snippet/en-GB.json')))['stpi-bazaraki'];
const results = [];
const artifact = path.join(root, 'artifacts/e2e-premium-editors.json');
function redact(error) {
    let safe = String(error).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED');
    for (const user of Object.values(credentials)) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function report(status, extra = {}) { fs.writeFileSync(artifact, JSON.stringify({ status, results, remoteImportTests: false, officialIapTests: false, syntheticIapProvider: true, officialPurchases: false, ...extra }, null, 2)); }
function check(value, name) { results.push({ name, passed: !!value }); report('running'); if (!value) throw new Error(name); }
function waitResponse(page, predicate) { const pending = page.waitForResponse(predicate, { timeout: 90000 }); pending.catch(() => {}); return pending; }
const card = (page, title) => page.locator('.mt-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Explicit disposable installation acknowledgement required');
    if (process.env.BAZARAKI_SYNTHETIC_PURCHASES !== '1') throw new Error('Explicit synthetic purchase-provider acknowledgement required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let context;
    let original;
    let originalOverride;
    let headers;
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Native synthetic administrator OAuth succeeds');
        headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        const feeds = await api.get('/api/_action/stpi-bazaraki/configuration/feed?limit=100', { headers });
        check(feeds.status() === 200, 'Native feed configuration can be read');
        original = (await feeds.json()).items.find(row => row.id === fixture.feedId);
        check(original && original.enabled === false && original.name === 'Synthetic local validation feed', 'Only the disabled owned synthetic feed is used');
        context = await browser.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'en-GB' });
        const page = await context.newPage(); page.setDefaultTimeout(60000);
        const runtimeErrors = [];
        page.on('pageerror', error => runtimeErrors.push(redact(error.message)));
        await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), async () => {
            const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
            const close = alert.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
            if (await close.count()) await close.click();
            else await alert.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
        });
        await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
        await page.locator('input[name="sw-field--username"]').fill(credentials.admin.username);
        await page.locator('input[name="sw-field--password"]').fill(credentials.admin.password);
        const reload = waitResponse(page, response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200);
        await page.getByRole('button', { name: 'Log in', exact: true }).click(); await reload;
        await page.locator('.sw-admin-menu').waitFor();
        const loaded = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/plans') && response.status() === 200);
        await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 }); await loaded;
        await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        const feed = card(page, t.feed);
        check(await feed.getByLabel(t.name, { exact: true }).inputValue() === original.name, 'Selected feed loads the matching saved form immediately');
        check(await feed.getByLabel(t.enableDelivery, { exact: true }).isDisabled(), 'Delivery cannot be enabled without confirmed XML and merchant review');
        check(await feed.getByRole('button', { name: t.xmlProfile.preview, exact: true }).isDisabled(), 'An incomplete format cannot show a misleading XML preview');
        const plans = await api.get('/api/_action/stpi-bazaraki/plans', { headers });
        const plan = await plans.json();
        check(plan.tier === 'advanced' && plan.features['advanced-pricing'] && plan.features['listing-optimizer'], 'Only the explicitly synthetic temporary provider enables premium UI coverage');
        const overrideResponse = await api.get(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`, { headers });
        originalOverride = await overrideResponse.json();
        check(overrideResponse.status() === 200 && originalOverride.id, 'Original synthetic product override is captured for exact restoration');
        const locations = await api.get('/api/_action/stpi-bazaraki/configuration/location?limit=100', { headers });
        const location = (await locations.json()).items.find(row => row.id === fixture.locationId);
        check(location?.accountId === original.accountId, 'Rule scope uses the owned merchant location');
        await feed.getByRole('button', { name: t.rules.add, exact: true }).click();
        let rule = feed.locator('.stpi-bazaraki__rule');
        check(await rule.count() === 1, 'Add rule opens a bounded native rule editor');
        await rule.getByLabel(t.rules.priority, { exact: true }).fill('7');
        const locationControl = rule.getByLabel(t.rules.location, { exact: true });
        if ((await locationControl.evaluate(element => element.tagName)) === 'SELECT') await locationControl.selectOption(location.id);
        else { await locationControl.click(); await page.getByText(location.name, { exact: true }).last().click(); }
        await rule.getByLabel(t.rules.usePriceRule, { exact: true }).check();
        await rule.getByLabel(t.percent, { exact: true }).fill('10');
        await rule.getByLabel(t.fixed, { exact: true }).fill('2');
        await rule.getByLabel(t.titleTemplateLabel, { exact: true }).fill('Synthetic {{ name }}');
        let saved = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/feed') && response.request().method() === 'POST' && response.status() === 200);
        await feed.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        const readFeed = async () => (await (await api.get('/api/_action/stpi-bazaraki/configuration/feed?limit=100', { headers })).json()).items.find(row => row.id === original.id);
        const persisted = await readFeed();
        const ruleId = persisted.settings.rules?.[0]?.id;
        check(persisted.settings.rules?.length === 1 && /^[a-f0-9]{32}$/.test(ruleId) && persisted.settings.rules[0].priority === 7 && persisted.settings.rules[0].locationId === location.id && persisted.settings.rules[0].priceRule.percent === '10', 'Native rule save persists identity, scope, priority and price action');
        const products = await api.get(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/products?limit=25`, { headers });
        const selected = (await products.json()).items.find(row => row.productId === fixture.productId);
        check(selected?.title.startsWith('Synthetic Synthetic laptop'), 'Actual ProductCatalog applies the saved location title rule');
        await page.getByRole('tab', { name: t.overview, exact: true }).click();
        await card(page, t.overview).getByRole('button', { name: t.edit, exact: true }).click();
        rule = feed.locator('.stpi-bazaraki__rule');
        check(await rule.getByLabel(t.rules.priority, { exact: true }).inputValue() === '7', 'Reopening the feed loads the existing rule for editing');
        await rule.getByLabel(t.rules.priority, { exact: true }).fill('8');
        saved = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/feed') && response.request().method() === 'POST' && response.status() === 200);
        await feed.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        const updated = await readFeed();
        check(updated.settings.rules.length === 1 && updated.settings.rules[0].id === ruleId && updated.settings.rules[0].priority === 8, 'Editing updates the same saved rule without duplication');
        await rule.getByRole('button', { name: t.rules.remove, exact: true }).click();
        saved = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/feed') && response.request().method() === 'POST' && response.status() === 200);
        await feed.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        check((await readFeed()).settings.rules?.length === 0 || !(await readFeed()).settings.rules, 'Removing the rule clears the actual persisted rule set');
        await page.getByRole('tab', { name: t.tools, exact: true }).click();
        const priceCard = card(page, t.prices);
        await priceCard.getByLabel(t.basePrice, { exact: true }).fill('100');
        await priceCard.getByLabel(t.percent, { exact: true }).fill('10');
        await priceCard.getByLabel(t.fixed, { exact: true }).fill('2');
        await priceCard.getByLabel(t.pricingLimits.cost, { exact: true }).fill('90');
        await priceCard.getByLabel(t.pricingLimits.marginPercent, { exact: true }).fill('25');
        await priceCard.getByLabel(t.pricingLimits.minimum, { exact: true }).fill('100');
        await priceCard.getByLabel(t.pricingLimits.maximum, { exact: true }).fill('200');
        await priceCard.getByLabel(t.roundingCents, { exact: true }).fill('50');
        const calculated = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/price-preview') && response.status() === 200);
        await priceCard.getByRole('button', { name: t.preview, exact: true }).click();
        check((await (await calculated).json()).price === '120.00', 'Native price preview enforces margin, rounding and price bounds from actual UI fields');
        const templateCard = card(page, t.templates);
        await templateCard.getByLabel(t.template, { exact: true }).fill('{{ manufacturer }} {{ name }} {{ productNumber }}');
        await templateCard.getByLabel(t.productName, { exact: true }).fill('Sample laptop');
        await templateCard.getByLabel(t.templateManufacturer, { exact: true }).fill('Sample maker');
        await templateCard.getByLabel(t.productNumber, { exact: true }).fill('SKU-123');
        const rendered = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/template-preview') && response.status() === 200);
        await templateCard.getByRole('button', { name: t.preview, exact: true }).click();
        check((await (await rendered).json()).text === 'Sample maker Sample laptop SKU-123', 'Native template preview uses supported manufacturer/name/product-number variables');
        await page.getByRole('tab', { name: t.listings, exact: true }).click();
        await page.getByRole('button', { name: t.loadProducts, exact: true }).click();
        await page.getByText('Synthetic laptop', { exact: true }).first().click();
        const modal = page.locator('.sw-modal');
        await modal.getByRole('button', { name: t.save, exact: true }).waitFor();
        await modal.getByLabel(t.overrideTitle, { exact: true }).fill('Product override title');
        await modal.getByLabel(t.overrideDescription, { exact: true }).fill('Product override description');
        await modal.getByLabel(t.overridePrice, { exact: true }).fill('40.23');
        const overridden = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/override') && response.request().method() === 'POST' && response.status() === 200);
        await modal.getByRole('button', { name: t.save, exact: true }).click(); await overridden;
        const actualOverride = await api.get(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`, { headers });
        const override = await actualOverride.json();
        check(override.id === originalOverride.id && override.settings.title === 'Product override title' && override.settings.description === 'Product override description' && override.settings.price === '40.23', 'Native product override editor updates the existing saved title, description and gross price');
        const actualProducts = await api.get(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/products?limit=25`, { headers });
        const finalProduct = (await actualProducts.json()).items.find(row => row.productId === fixture.productId);
        check(finalProduct.title === 'Product override title' && finalProduct.description === 'Product override description' && finalProduct.price === '40.23', 'Actual ProductCatalog uses the explicit product overrides');
        check(runtimeErrors.length === 0, 'Premium rule, price, template and product override workflows have no browser runtime errors');
        report('passed', { assertions: results.length });
        console.log(`Synthetic premium editor browser checks passed: ${results.length}`);
    } catch (error) {
        report('failed', { error: redact(error.stack || error) });
        console.error(redact(error.stack || error)); process.exitCode = 1;
    } finally {
        if (originalOverride?.id && headers) {
            const restored = await api.post('/api/_action/stpi-bazaraki/override', { headers, data: { id: originalOverride.id, feedId: fixture.feedId, productId: fixture.productId, settings: originalOverride.settings } }).catch(() => null);
            if (!restored || restored.status() !== 200) { console.error('Restoring original product overrides failed'); process.exitCode = 1; report('failed', { cleanupFailed: true }); }
        }
        if (original && headers) {
            const payload = Object.fromEntries(['id', 'name', 'accountId', 'salesChannelId', 'languageId', 'productStreamId', 'enabled', 'settings'].map(key => [key, original[key]]));
            const restored = await api.post('/api/_action/stpi-bazaraki/feed', { headers, data: payload }).catch(() => null);
            if (!restored || restored.status() !== 200) { console.error('Restoring the owned synthetic feed failed'); process.exitCode = 1; report('failed', { cleanupFailed: true }); }
        }
        await context?.close(); await api.dispose(); await browser.close();
    }
})().catch(error => { console.error(redact(error.stack || error)); process.exitCode = 1; });
