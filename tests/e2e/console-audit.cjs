const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const t = JSON.parse(fs.readFileSync(path.join(root, 'src/Resources/app/administration/src/module/stpi-bazaraki/snippet/en-GB.json')))['stpi-bazaraki'];
const artifact = path.join(root, 'artifacts/admin-console-audit.json');
const events = [];
const scopes = [];
let currentScope = 'startup';
const started = Date.now();
function redact(value) {
    let text = String(value)
        .replace(/Bearer\s+[A-Za-z0-9._~+/-]+=*/gi, 'Bearer REDACTED')
        .replace(/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\b/g, 'REDACTED_JWT')
        .replace(/(stpi-bazaraki\/feed\/[a-f0-9]{32}\/)[a-f0-9]{64}/gi, '$1REDACTED')
        .replace(/([?&](?:token|key|access_token|secret|password)=)[^&#\s]+/gi, '$1REDACTED');
    for (const user of Object.values(credentials)) {
        for (const key of ['username', 'password']) if (user[key]) text = text.split(user[key]).join('REDACTED');
    }
    return text.slice(0, 8000);
}
function safeUrl(raw) {
    try { const url = new URL(raw); return redact(url.origin + url.pathname); }
    catch { return redact(raw); }
}
function append(type, details) {
    const location = details.url || details.location?.url || '';
    const attribution = /stpi[-/]bazaraki|stpibazarakiintegration/i.test(location) ? 'plugin-resource-or-api' : /stpi-bazaraki|StPiBazaraki/.test(details.message || '') ? 'plugin-mentioned-in-message' : /\/bundles\/administration\/|\/api\/|\/admin/.test(location) ? 'native-core-resource-or-api' : 'unattributed';
    events.push({ scope: currentScope, elapsedMs: Date.now() - started, type, attribution, ...details });
}
function report(status, extra = {}) {
    fs.mkdirSync(path.dirname(artifact), { recursive: true });
    const counts = Object.fromEntries(['console.warn', 'console.error', 'pageerror', 'requestfailed', 'httpError'].map(type => [type, events.filter(event => event.type === type).length]));
    fs.writeFileSync(artifact, JSON.stringify({ status, date: '2026-11-25', scope: 'Bounded native Administration audit in one synthetic en-GB admin context; one-second observation after each ready view; intentional browser teardown excluded. No claim about other locales, premium runtime, long-running sessions, Storefront, or every possible browser warning.', environment: { shopware: '6.7.16.2', php: '8.4.19', playwright: '1.58.0', chromium: '145.0.7632.6', mode: 'host headless' }, scopes, counts, events, configurationSaved: false, feedKeyRotated: false, purchaseTriggered: false, syntheticIapProvider: false, officialImport: false, ...extra }, null, 2));
}
function waitResponse(page, predicate) { const pending = page.waitForResponse(predicate, { timeout: 90000 }); pending.catch(() => {}); return pending; }
async function observe(name, action) {
    currentScope = name;
    const before = events.length;
    await action();
    // Deliberately bounded collection window; native Admin background polling remains active.
    await new Promise(resolve => setTimeout(resolve, 1000));
    scopes.push({ name, completed: true, observationMs: 1000, recordedEvents: events.length - before });
    report('running');
}
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Disposable installation acknowledgement required');
    const browser = await chromium.launch({ headless: false });
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
    const page = await context.newPage(); page.setDefaultTimeout(60000);
    page.on('console', message => {
        if (['warning', 'error'].includes(message.type())) append(message.type() === 'warning' ? 'console.warn' : 'console.error', { message: redact(message.text()), location: { ...message.location(), url: safeUrl(message.location().url) } });
    });
    page.on('pageerror', error => append('pageerror', { message: redact(error.stack || error.message) }));
    page.on('requestfailed', request => append('requestfailed', { method: request.method(), url: safeUrl(request.url()), error: redact(request.failure()?.errorText || 'unknown') }));
    page.on('response', response => { if (response.status() >= 400) append('httpError', { status: response.status(), method: response.request().method(), url: safeUrl(response.url()) }); });
    await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), async () => {
        const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
        const close = alert.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
        if (await close.count()) await close.click(); else await alert.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
    });
    try {
        await observe('native-login', async () => {
            await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
            await page.locator('input[name="sw-field--username"]').fill(credentials.admin.username);
            await page.locator('input[name="sw-field--password"]').fill(credentials.admin.password);
            const reload = waitResponse(page, response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200);
            await page.getByRole('button', { name: 'Log in', exact: true }).click(); await reload;
            await page.locator('.sw-admin-menu').waitFor();
        });
        await observe('native-core-dashboard', async () => {
            await page.goto(`${base}/admin#/sw/dashboard/index`, { waitUntil: 'domcontentloaded', timeout: 90000 });
            await page.locator('.sw-dashboard').waitFor();
        });
        await observe('plugin-overview', async () => {
            const ready = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/plans') && response.status() === 200);
            await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 }); await ready;
            await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
        });
        await observe('plugin-setup-xml-format-and-rules', async () => {
            await page.getByRole('tab', { name: t.setup, exact: true }).click();
            await page.getByRole('heading', { name: t.xmlProfile.title, exact: true }).waitFor();
            await page.getByRole('heading', { name: t.rules.title, exact: true }).waitFor();
            // Unsaved synthetic form values exercise all XML widgets and the structural preview.
            const profile = { version: 'Synthetic console audit', source: 'urn:stpi:synthetic-console-audit', root: 'synthetic_feed', item: 'synthetic_advert', imagesContainer: 'synthetic_images', image: 'synthetic_image', attributesContainer: 'attrs' };
            for (const [key, value] of Object.entries(profile)) await page.getByLabel(t.xmlProfile[key], { exact: true }).fill(value);
            for (const key of ['externalId', 'category', 'title', 'description', 'price', 'district']) await page.getByLabel(t.xmlProfile.fields[key], { exact: true }).fill(`synthetic_${key}`);
            await page.getByRole('button', { name: t.xmlProfile.preview, exact: true }).click();
            await page.locator('.stpi-bazaraki__xml-preview').waitFor();
        });
        await observe('plugin-plans-native-basic', async () => {
            await page.getByRole('tab', { name: t.plans, exact: true }).click();
            await page.getByText(t.iapNotice, { exact: true }).waitFor();
        });
        await observe('native-product-detail-plugin-tab', async () => {
            await page.goto(`${base}/admin#/sw/product/detail/${fixture.productId}/stpi-bazaraki`, { waitUntil: 'domcontentloaded', timeout: 90000 });
            await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
            await page.getByLabel(t.feed, { exact: true }).waitFor();
        });
        report(events.length ? 'findings' : 'passed');
        console.log(JSON.stringify({ status: events.length ? 'findings' : 'passed', scopes: scopes.length, events: events.length }));
    } catch (error) { report('failed', { error: redact(error.stack || error) }); throw new Error(redact(error.message)); }
    finally { await context.close(); await browser.close(); }
})().catch(error => { console.error(redact(error.message)); process.exitCode = 1; });
