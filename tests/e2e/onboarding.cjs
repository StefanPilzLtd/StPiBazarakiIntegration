const { chromium, request } = require('playwright');
const fs = require('fs');
const path = require('path');
const { isDeepStrictEqual } = require('util');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const t = JSON.parse(fs.readFileSync(path.join(root, 'src/Resources/app/administration/src/module/stpi-bazaraki/snippet/en-GB.json')))['stpi-bazaraki'];
const results = [];
const artifact = path.join(root, 'artifacts/e2e-onboarding.json');
function redact(error) {
    let safe = String(error).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED');
    for (const user of Object.values(credentials)) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function report(status, extra = {}) { fs.writeFileSync(artifact, JSON.stringify({ status, results, remoteImportTests: false, officialIapTests: false, ...extra }, null, 2)); }
function check(value, name) { results.push({ name, passed: !!value }); report('running'); if (!value) throw new Error(name); }
function waitResponse(page, predicate) { const pending = page.waitForResponse(predicate, { timeout: 90000 }); pending.catch(() => {}); return pending; }
const card = (page, title) => page.locator('.mt-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
async function login(browser, user) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'en-GB' });
    const page = await context.newPage(); page.setDefaultTimeout(60000);
    page.on('pageerror', error => console.error(`Native administration runtime error: ${redact(error.message)}`));
    await page.addLocatorHandler(page.locator('.sw-notifications').getByText(/new Shopware version|neue Shopware|νέα.*έκδοση/i).first(), async () => {
        const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
        const close = alert.getByRole('button', { name: /close|schließen|κλείσιμο/i }).first();
        if (await close.count()) await close.click();
        else await alert.getByRole('button', { name: /^(Cancel|Abbrechen|Ακύρωση)$/i }).click();
    });
    await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await page.locator('input[name="sw-field--username"]').fill(user.username);
    await page.locator('input[name="sw-field--password"]').fill(user.password);
    const reload = waitResponse(page, response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200);
    await page.getByRole('button', { name: 'Log in', exact: true }).click(); await reload;
    await page.locator('.sw-admin-menu').waitFor({ timeout: 90000 });
    const loaded = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/${user === credentials.admin ? 'plans' : 'state'}`) && response.status() === 200);
    await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 }); await loaded;
    await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
    return { context, page };
}
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Explicit disposable BAZARAKI_TEST_INSTALLATION=1 acknowledgement is required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let admin;
    let viewer;
    let activePage;
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Native synthetic administrator OAuth succeeds');
        const headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        const readFeeds = async () => {
            const response = await api.get('/api/_action/stpi-bazaraki/configuration/feed?limit=100', { headers });
            if (response.status() !== 200) throw new Error(`Read feed configuration: HTTP ${response.status()}`);
            return (await response.json()).items;
        };
        const originalRows = await readFeeds();
        const original = originalRows.find(row => row.id === fixture.feedId);
        check(original && original.enabled === false && original.name === 'Synthetic local validation feed', 'Only the exact disabled synthetic feed is used');
        admin = await login(browser, credentials.admin); activePage = admin.page;
        const page = admin.page;
        const errors = []; page.on('pageerror', error => errors.push(error.message));
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        const wizard = card(page, t.onboarding);
        await wizard.getByText(t.wizard.intro, { exact: true }).waitFor();
        check(await wizard.locator('[data-onboarding-step]').count() === 18, 'Guided setup exposes all eighteen independent steps');
        check(await wizard.getByRole('button', { name: t.wizard.back, exact: true }).isDisabled(), 'First step prevents navigating before the beginning');
        await wizard.getByRole('button', { name: t.wizard.continue, exact: true }).click();
        check(await wizard.locator('[data-onboarding-step="xml"]').getAttribute('aria-current') === 'step', 'Next moves to XML approval without saving or marking completion');
        await wizard.getByRole('button', { name: t.wizard.back, exact: true }).click();
        check(await wizard.locator('[data-onboarding-step="account"]').getAttribute('aria-current') === 'step', 'Previous returns to the account step');
        for (const id of ['xml', 'handoff', 'test', 'result']) {
            const step = wizard.locator(`[data-onboarding-step="${id}"]`);
            await step.click();
            check((await step.locator('small').innerText()) === t.wizard.status.external, `${id} remains awaiting external confirmation`);
            check(await wizard.getByText(t.wizard.steps[id].body, { exact: true }).isVisible(), `${id} explains its actual external prerequisite`);
        }
        check((await wizard.locator('[data-onboarding-step="company"] small').innerText()) === t.wizard.status.todo, 'Merchant approval remains unconfirmed until explicitly recorded by the merchant');
        check((await wizard.locator('[data-onboarding-step="channel"] small').innerText()) === t.wizard.status.configured, 'Saved channel is labelled local configuration rather than platform approval');
        for (const id of ['generate', 'automation']) check((await wizard.locator(`[data-onboarding-step="${id}"] small`).innerText()) === t.wizard.status.locked, `${id} remains blocked by official prerequisites`);
        await wizard.locator('[data-onboarding-step="attributes"]').click();
        await wizard.getByRole('button', { name: t.wizard.open, exact: true }).click();
        check(await card(page, t.mappings).getByLabel(t.bazarakiCategory, { exact: true }).isVisible(), 'Attribute task opens the native category and attribute form');
        check(await wizard.locator('[data-onboarding-step="attributes"]').getAttribute('aria-current') === 'step', 'Step selection survives navigation to its form');
        await wizard.locator('[data-onboarding-step="preview"]').click();
        await wizard.getByRole('button', { name: t.wizard.open, exact: true }).click();
        check(await card(page, t.listings).getByRole('button', { name: t.loadProducts, exact: true }).isVisible(), 'Preview task opens actual product listings without loading or editing automatically');
        await wizard.locator('[data-onboarding-step="validate"]').click();
        await wizard.getByRole('button', { name: t.wizard.open, exact: true }).click();
        const overview = card(page, t.overview);
        const validated = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/validate`) && response.status() === 202);
        const completed = waitResponse(page, async response => response.url().includes(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/job/`) && response.status() === 200 && (await response.json()).status === 'complete');
        await overview.getByRole('button', { name: t.validate, exact: true }).click();
        check((await (await validated).json()).status === 'queued', 'Validation is accepted as a background job without a completed result');
        const actualReport = (await (await completed).json()).result;
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        const expected = actualReport.selected > 0 && actualReport.valid > 0 && actualReport.invalid === 0 ? t.wizard.status.validated : t.wizard.status.issues;
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === expected, 'Validation milestone follows the real native response and is explicitly local');
        check((await wizard.locator('[data-onboarding-step="test"] small').innerText()) === t.wizard.status.external, 'Local validation does not complete the controlled Bazaraki import');
        await wizard.locator('[data-onboarding-step="channel"]').click();
        await wizard.getByRole('button', { name: t.wizard.open, exact: true }).click();
        const feedCard = card(page, t.feed);
        check(await feedCard.getByLabel(t.name, { exact: true }).inputValue() === original.name, 'Opening a feed step loads the selected saved feed for editing');
        const saved = waitResponse(page, response => response.url().endsWith('/api/_action/stpi-bazaraki/feed') && response.request().method() === 'POST' && response.status() === 200);
        await feedCard.getByRole('button', { name: t.save, exact: true }).click();
        check((await (await saved).json()).id === original.id, 'Saving the existing feed keeps its persisted identity');
        await feedCard.getByText(t.editingFeed, { exact: true }).waitFor();
        await feedCard.getByRole('button', { name: t.newFeed, exact: true }).click();
        check(await feedCard.getByLabel(t.name, { exact: true }).inputValue() === '' && await feedCard.getByText(t.creatingFeed, { exact: true }).isVisible(), 'New feed clears old identity and visibly switches to create mode');
        check(await feedCard.getByLabel(t.stockBuffer, { exact: true }).inputValue() === '0' && await feedCard.getByLabel(t.removalLimit, { exact: true }).inputValue() === '10', 'New feed restores Basic stock buffer and removal defaults');
        check(await feedCard.getByRole('button', { name: t.save, exact: true }).isDisabled(), 'Blank new feed cannot accidentally save over the previous feed');
        check(await wizard.getByLabel(t.wizard.feed, { exact: true }).inputValue() === '', 'New feed also clears the selected persisted feed context');
        check(await feedCard.getByRole('button', { name: t.rotateToken, exact: true }).isDisabled(), 'New feed cannot rotate the previous feed key');
        check((await wizard.locator('[data-onboarding-step="company"] small').innerText()) === t.wizard.status.todo, 'Merchant approval remains unconfirmed until explicitly recorded by the merchant');
        check((await wizard.locator('[data-onboarding-step="channel"] small').innerText()) === t.wizard.status.todo, 'New feed wizard no longer presents previous saved channel as configured');
        const rows = await readFeeds();
        const after = rows.find(row => row.id === original.id);
        const fields = ['id', 'name', 'accountId', 'salesChannelId', 'languageId', 'productStreamId', 'enabled', 'settings'];
        const expectedSettings = { ...original.settings, businessApproved: false, imageReviewed: false, ownershipConfirmed: false };
        check(fields.filter(field => field !== 'settings').every(field => JSON.stringify(after[field]) === JSON.stringify(original[field])) && isDeepStrictEqual(after.settings, expectedSettings) && rows.length === originalRows.length, 'Existing actual feed data stays unchanged apart from explicit unchecked review defaults, and no extra feed is created');
        check(errors.length === 0, 'Guided setup produces no browser runtime errors');
        viewer = await login(browser, credentials.viewer); activePage = viewer.page;
        check(await viewer.page.getByRole('tab', { name: t.setup, exact: true }).count() === 0 && await viewer.page.locator('[data-onboarding-step]').count() === 0, 'Viewer role cannot access setup or guided configuration');
        const deniedOauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.viewer.username, password: credentials.viewer.password } });
        check(deniedOauth.status() === 200, 'Native viewer OAuth succeeds');
        check((await api.get('/api/_action/stpi-bazaraki/configuration/feed?limit=100', { headers: { Authorization: `Bearer ${(await deniedOauth.json()).access_token}` } })).status() === 403, 'Server denies configuration independently of hidden setup UI');
        report('passed', { assertions: results.length });
        console.log(`Guided onboarding browser checks passed: ${results.length}`);
    } catch (error) {
        report('failed', { error: redact(error.stack || error) });
        console.error(redact(error.stack || error)); process.exitCode = 1;
        // No screenshot: administration state may contain confidential feed URLs.
        if (activePage) await activePage.close().catch(() => {});
    } finally {
        await admin?.context.close(); await viewer?.context.close(); await api.dispose(); await browser.close();
    }
})().catch(error => { console.error(redact(error.stack || error)); process.exitCode = 1; });
