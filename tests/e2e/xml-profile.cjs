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
const artifact = path.join(root, 'artifacts/e2e-xml-profile.json');
function redact(error) {
    let safe = String(error).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED');
    for (const user of Object.values(credentials)) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function report(status, extra = {}) { fs.writeFileSync(artifact, JSON.stringify({ status, results, remoteImportTests: false, officialIapTests: false, xmlFormat: 'explicitly synthetic, not an official Bazaraki template', ...extra }, null, 2)); }
function check(value, name) { results.push({ name, passed: !!value }); report('running'); if (!value) throw new Error(name); }
function waitResponse(page, predicate) { const pending = page.waitForResponse(predicate, { timeout: 90000 }); pending.catch(() => {}); return pending; }
const card = (page, title) => page.locator('.mt-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Explicit disposable installation acknowledgement required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let context;
    let original;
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
        const profile = { version: 'Synthetic browser fixture v1', source: 'urn:stpi:synthetic-browser-fixture', root: 'synthetic_feed', item: 'synthetic_advert', imagesContainer: 'synthetic_images', image: 'synthetic_image', attributesContainer: 'attrs' };
        for (const [key, value] of Object.entries(profile)) await feed.getByLabel(t.xmlProfile[key], { exact: true }).fill(value);
        for (const key of ['externalId', 'category', 'title', 'description', 'price', 'district']) await feed.getByLabel(t.xmlProfile.fields[key], { exact: true }).fill(`synthetic_${key}`);
        await feed.getByRole('button', { name: t.xmlProfile.preview, exact: true }).click();
        check(await feed.locator('.stpi-bazaraki__xml-preview').innerText().then(value => value.includes('<synthetic_feed>') && value.includes('<synthetic_externalId>PRODUCT-ID</synthetic_externalId>') && value.includes('<condition>2</condition>')), 'Structure preview uses entered tag names and clearly fictitious values');
        check(await feed.getByText(t.xmlProfile.previewNotice, { exact: true }).isVisible(), 'Structure preview explicitly distinguishes synthetic structure from import acceptance');
        await feed.getByLabel(t.xmlProfile.confirm, { exact: true }).check();
        check(await feed.getByLabel(t.xmlProfile.confirm, { exact: true }).isChecked(), 'Merchant can explicitly confirm the entered template');
        check(await feed.getByLabel(t.enableDelivery, { exact: true }).isDisabled(), 'Confirmed format alone does not bypass merchant approval, image review and ownership');
        const saved = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/feed') && response.request().method() === 'POST' && response.status() === 200);
        await feed.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        const persistedResponse = await api.get('/api/_action/stpi-bazaraki/configuration/feed?limit=100', { headers });
        const persisted = (await persistedResponse.json()).items.find(row => row.id === original.id);
        check(persisted.settings.xmlContract.root === profile.root && persisted.settings.xmlContractConfirmed === true && /^[a-f0-9]{64}$/.test(persisted.settings.xmlContractConfirmedHash), 'Native persistence binds explicit confirmation to the profile fingerprint');
        check(persisted.enabled === false, 'Saving a template never enables delivery automatically');
        const state = await api.get('/api/_action/stpi-bazaraki/state', { headers });
        check((await state.json()).feeds.find(row => row.id === original.id).contractComplete === true, 'Native state reports readiness for the selected configured feed');
        await page.getByRole('tab', { name: t.overview, exact: true }).click();
        check(await card(page, t.overview).getByRole('button', { name: t.generate, exact: true }).isDisabled(), 'Confirmed template does not bypass the saved feed delivery and merchant-review gates');
        await card(page, t.overview).getByRole('button', { name: t.edit, exact: true }).click();
        check(await feed.getByLabel(t.xmlProfile.confirm, { exact: true }).isChecked(), 'Reopening the persisted profile retains its explicit confirmation');
        if (!(await feed.locator('.stpi-bazaraki__xml-preview').count())) await feed.getByRole('button', { name: t.xmlProfile.preview, exact: true }).click();
        await page.setViewportSize({ width: 1440, height: 1000 });
        await feed.locator('.stpi-bazaraki__xml-profile h3').evaluate(element => element.scrollIntoView({ block: 'center' }));
        await page.screenshot({ path: path.join(root, 'artifacts/xml-profile-top-en-GB.png'), fullPage: false });
        await feed.locator('.stpi-bazaraki__xml-preview').waitFor();
        await feed.locator('.stpi-bazaraki__xml-preview').evaluate(element => element.scrollIntoView({ block: 'center' }));
        await page.screenshot({ path: path.join(root, 'artifacts/xml-profile-preview-en-GB.png'), fullPage: false });
        await page.setViewportSize({ width: 1440, height: 1100 });
        await feed.getByLabel(t.xmlProfile.item, { exact: true }).fill('changed_advert');
        check(!(await feed.getByLabel(t.xmlProfile.confirm, { exact: true }).isChecked()), 'Changing a format field invalidates prior confirmation immediately');
        check(await feed.getByLabel(t.enableDelivery, { exact: true }).isDisabled(), 'A changed unconfirmed format cannot enable delivery');
        await feed.getByLabel(t.xmlProfile.confirm, { exact: true }).check();
        for (const key of ['businessApproved', 'imageReviewed']) await feed.getByLabel(t[key], { exact: true }).check();
        check(await feed.getByLabel(t.enableDelivery, { exact: true }).isDisabled(), 'Two merchant confirmations cannot bypass the missing ownership confirmation');
        await feed.getByLabel(t.ownershipConfirmed, { exact: true }).check();
        check(await feed.getByLabel(t.enableDelivery, { exact: true }).isEnabled(), 'All explicit confirmations make the delivery control available');
        check(!(await feed.getByLabel(t.enableDelivery, { exact: true }).isChecked()), 'Completing review still does not switch delivery on automatically');
        await page.getByRole('tab', { name: t.tools, exact: true }).click();
        check(await card(page, t.prices).getByRole('button', { name: t.preview, exact: true }).isDisabled(), 'Basic pricing preview clearly reflects missing native IAP entitlement');
        check(await card(page, t.templates).getByRole('button', { name: t.preview, exact: true }).isDisabled(), 'Basic text preview clearly reflects missing native IAP entitlement');
        check(runtimeErrors.length === 0, 'Format, review and gating workflow has no browser runtime errors');
        report('passed', { assertions: results.length });
        console.log(`XML profile browser checks passed: ${results.length}`);
    } catch (error) {
        report('failed', { error: redact(error.stack || error) });
        console.error(redact(error.stack || error)); process.exitCode = 1;
    } finally {
        if (original && headers) {
            const payload = Object.fromEntries(['id', 'name', 'accountId', 'salesChannelId', 'languageId', 'productStreamId', 'enabled', 'settings'].map(key => [key, original[key]]));
            const restored = await api.post('/api/_action/stpi-bazaraki/feed', { headers, data: payload }).catch(() => null);
            if (!restored || restored.status() !== 200) { console.error('Restoring the owned synthetic feed failed'); process.exitCode = 1; report('failed', { cleanupFailed: true }); }
        }
        await context?.close(); await api.dispose(); await browser.close();
    }
})().catch(error => { console.error(redact(error.stack || error)); process.exitCode = 1; });
