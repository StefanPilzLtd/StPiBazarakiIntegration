const { chromium, request } = require('playwright');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const credentials = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-credentials.json')));
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const snippets = JSON.parse(fs.readFileSync(path.join(root, 'src/Resources/app/administration/src/module/stpi-bazaraki/snippet/en-GB.json')));
const t = snippets['stpi-bazaraki'];
const labels = snippets['sw-privileges'].additional_permissions.stpi_bazaraki;
const results = [];
const artifact = path.join(root, 'artifacts/e2e-editors-acl.json');
const randomId = () => crypto.randomBytes(16).toString('hex');
const restricted = { username: `bz-editor-${randomId().slice(-12)}`, password: crypto.randomBytes(20).toString('hex') };
function redact(error) {
    let safe = String(error).replace(/Bearer\s+[\w.-]+/g, 'Bearer REDACTED');
    for (const user of [...Object.values(credentials), restricted]) safe = safe.split(user.password).join('REDACTED');
    return safe;
}
function report(status, extra = {}) { fs.writeFileSync(artifact, JSON.stringify({ status, results, remoteImportTests: false, officialIapTests: false, ...extra }, null, 2)); }
function check(value, name) { results.push({ name, passed: !!value }); report('running'); if (!value) throw new Error(name); }
function waitResponse(page, predicate) { const pending = page.waitForResponse(predicate, { timeout: 90000 }); pending.catch(() => {}); return pending; }
async function dismissUpdate(page) {
    const alert = page.locator('.sw-notifications .sw-notification__alert').filter({ hasText: /new Shopware version|neue Shopware|νέα.*έκδοση/i }).first();
    if (!(await alert.isVisible().catch(() => false))) return;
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
    const reload = waitResponse(page, response => response.request().isNavigationRequest() && new URL(response.url()).pathname.replace(/\/$/, '').endsWith('/admin') && response.status() === 200);
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await reload; await page.locator('.sw-admin-menu').waitFor({ timeout: 90000 });
    return { context, page };
}
async function plugin(page, plans) {
    const loaded = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/${plans ? 'plans' : 'state'}`) && response.status() === 200);
    await page.goto(`${base}/admin#/stpi/bazaraki/index`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await loaded; await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
}
const card = (page, title) => page.locator('.mt-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
async function waitEnabled(page, button) { await page.waitForFunction(element => !element.disabled, await button.elementHandle(), { timeout: 60000 }); }
async function chooseFeed(page) {
    const field = card(page, t.title).getByLabel(t.feed, { exact: true });
    const loaded = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && response.status() === 200);
    if ((await field.evaluate(element => element.tagName)) === 'SELECT') await field.selectOption(fixture.feedId);
    else { await field.click(); await page.getByText('Synthetic local validation feed', { exact: true }).click(); }
    await loaded;
}
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Explicit disposable BAZARAKI_TEST_INSTALLATION=1 acknowledgement is required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let headers;
    let account;
    let location;
    let roleCreated = false;
    let userCreated = false;
    let admin;
    let editor;
    let activePage;
    const roleId = randomId();
    const userId = randomId();
    const cleanupManifest = path.join(root, 'artifacts/editors-acl-cleanup.json');
    // Non-secret disposable IDs allow recovery if the browser container is interrupted.
    fs.writeFileSync(cleanupManifest, JSON.stringify({ roleId, userId, username: restricted.username }, null, 2));
    const successful = async (response, name) => {
        if (response.status() >= 300) {
            const data = await response.json().catch(() => ({}));
            throw new Error(`${name}: HTTP ${response.status()} ${(data.errors || []).map(error => error.code + ': ' + error.detail).join('; ')}`);
        }
        return response;
    };
    const call = (endpoint, method = 'GET', data, auth = headers) => api.fetch(`/api/${endpoint}`, { method, headers: auth, data });
    const writeRole = async privileges => successful(await call(`acl-role/${roleId}`, 'PATCH', { privileges }), 'Change synthetic native role');
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'user-verified', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Native admin password reverification succeeds for temporary test-role setup');
        headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        // Recover only fixtures with this script's exact synthetic naming scheme
        // if an earlier disposable browser container was interrupted.
        const staleUsers = await successful(await call('search/user', 'POST', { limit: 100, filter: [{ type: 'equals', field: 'firstName', value: 'Bazaraki' }, { type: 'equals', field: 'lastName', value: 'Synthetic restricted editor' }] }), 'Find interrupted synthetic editor users');
        for (const row of (await staleUsers.json()).data) {
            const user = row.attributes ? { id: row.id, ...row.attributes } : row;
            if (/^bz-editor-[a-f0-9]{12}$/.test(user.username)) await successful(await call(`user/${user.id}`, 'DELETE'), 'Remove interrupted synthetic user');
        }
        const staleRoles = await successful(await call('search/acl-role', 'POST', { limit: 100, filter: [{ type: 'contains', field: 'name', value: 'Bazaraki synthetic restricted editor ' }] }), 'Find interrupted synthetic editor roles');
        for (const row of (await staleRoles.json()).data) {
            const role = row.attributes ? { id: row.id, ...row.attributes } : row;
            if (/^Bazaraki synthetic restricted editor [a-f0-9]{8}$/.test(role.name)) await successful(await call(`acl-role/${role.id}`, 'DELETE'), 'Remove interrupted synthetic role');
        }
        check(true, 'Earlier interrupted fixtures recovered using exact synthetic user and role names');
        admin = await login(browser, credentials.admin); activePage = admin.page;
        await plugin(admin.page, true);
        const rightNames = Object.keys(labels).filter(name => name !== 'label');
        const expanded = await admin.page.evaluate(rights => Object.fromEntries(rights.map(right => [right, Shopware.Service('privileges').getPrivilegesForAdminPrivilegeKeys([`stpi_bazaraki.${right}`])])), rightNames);
        for (const right of ['accounts', 'locations', 'feeds', 'mapping', 'listings', 'secrets', 'prices', 'templates']) check(expanded[right].includes('stpi_bazaraki.configure'), `${right} expands required read-only configuration dependency`);
        for (const right of ['purchase', 'prices', 'templates', 'media', 'analytics']) check(expanded[right].includes('stpi_bazaraki.plans'), `${right} expands required read-only entitlement dependency`);
        check(!expanded.configure.includes('stpi_bazaraki.accounts') && !expanded.configure.includes('stpi_bazaraki.purchase') && !expanded.configure.includes('stpi_bazaraki.secrets'), 'Configuration dependency grants no merchant, purchase or secret write action');
        const coreProduct = await admin.page.evaluate(() => Shopware.Service('privileges').getPrivilegesForAdminPrivilegeKeys(['product.viewer']));
        const editorPrivileges = [...new Set([...coreProduct, ...expanded.listings])];
        await successful(await call('acl-role', 'POST', { id: roleId, name: `Bazaraki synthetic restricted editor ${roleId.slice(-8)}`, privileges: editorPrivileges }), 'Create restricted native ACL role'); roleCreated = true;
        const locales = await successful(await call('search/locale', 'POST', { limit: 1, filter: [{ type: 'equals', field: 'code', value: 'en-GB' }] }), 'Find English user locale');
        const localeId = (await locales.json()).data[0].id;
        await successful(await call('user', 'POST', { id: userId, username: restricted.username, password: restricted.password, firstName: 'Bazaraki', lastName: 'Synthetic restricted editor', email: `${restricted.username}@example.invalid`, active: true, admin: false, localeId, aclRoles: [{ id: roleId }] }), 'Create restricted native test user'); userCreated = true;
        await admin.page.goto(`${base}/admin#/sw/users/permissions/role.detail/${roleId}/general`, { waitUntil: 'domcontentloaded', timeout: 90000 });
        await admin.page.getByLabel(labels.viewer, { exact: true }).waitFor();
        for (const right of rightNames) check(await admin.page.getByLabel(labels[right], { exact: true }).count() === 1, `Native role form exposes individually labelled ${right} permission`);
        await plugin(admin.page, true);
        const accounts = await successful(await call('_action/stpi-bazaraki/configuration/account?limit=100'), 'Read synthetic merchant');
        account = (await accounts.json()).items.find(row => row.id === fixture.accountId);
        const locations = await successful(await call('_action/stpi-bazaraki/configuration/location?limit=100'), 'Read synthetic location');
        location = (await locations.json()).items.find(row => row.id === fixture.locationId);
        if (!account || !location) throw new Error('Disposable account/location fixtures missing');
        await admin.page.getByRole('tab', { name: t.setup, exact: true }).click();
        const accountCard = card(admin.page, t.accounts);
        await accountCard.getByRole('button', { name: `${t.edit} · ${account.name}`, exact: true }).click();
        check(await accountCard.getByLabel(t.name, { exact: true }).inputValue() === account.name, 'Account Edit loads selected existing account');
        const renamedAccount = `${account.name} browser edit`;
        await accountCard.getByLabel(t.name, { exact: true }).fill(renamedAccount);
        let saved = waitResponse(admin.page, response => response.url().endsWith('/api/_action/stpi-bazaraki/account') && response.request().method() === 'POST' && response.status() === 200);
        await accountCard.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        check((await (await successful(await call('_action/stpi-bazaraki/configuration/account?limit=100'), 'Read updated account')).json()).items.find(row => row.id === account.id)?.name === renamedAccount, 'Account Edit updates the same actual DAL record');
        await accountCard.getByRole('button', { name: t.newAccount, exact: true }).click();
        check(await accountCard.getByLabel(t.name, { exact: true }).inputValue() === '' && await accountCard.getByText(t.creatingAccount, { exact: true }).isVisible(), 'New account clears old identity and visibly enters create mode');
        const locationCard = card(admin.page, t.locations);
        await locationCard.getByRole('button').filter({ hasText: `${t.edit} · ${location.name} —` }).click();
        check(await locationCard.getByLabel(t.name, { exact: true }).inputValue() === location.name, 'Location Edit loads selected existing location');
        const renamedLocation = `${location.name} browser edit`;
        await locationCard.getByLabel(t.name, { exact: true }).fill(renamedLocation);
        saved = waitResponse(admin.page, response => response.url().endsWith('/api/_action/stpi-bazaraki/location') && response.request().method() === 'POST' && response.status() === 200);
        await locationCard.getByRole('button', { name: t.save, exact: true }).click(); await saved;
        check((await (await successful(await call('_action/stpi-bazaraki/configuration/location?limit=100'), 'Read updated location')).json()).items.find(row => row.id === location.id)?.name === renamedLocation, 'Location Edit updates the same actual DAL record');
        await locationCard.getByRole('button', { name: t.newLocation, exact: true }).click();
        check(await locationCard.getByLabel(t.name, { exact: true }).inputValue() === '' && await locationCard.getByText(t.creatingLocation, { exact: true }).isVisible(), 'New location clears old identity and visibly enters create mode');
        editor = await login(browser, restricted); activePage = editor.page;
        await plugin(editor.page, false);
        check(await editor.page.getByRole('tab', { name: t.setup, exact: true }).isVisible(), 'Restricted listing editor can read required configuration');
        check(await editor.page.getByRole('tab', { name: t.plans, exact: true }).count() === 0, 'Restricted listing editor gains no plan or purchase access');
        const editorOauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: restricted.username, password: restricted.password } });
        await successful(editorOauth, 'Restricted native OAuth');
        const editorHeaders = { Authorization: `Bearer ${(await editorOauth.json()).access_token}` };
        for (const endpoint of ['account', 'location', 'feed', `feed/${fixture.feedId}/token`]) check((await call(`_action/stpi-bazaraki/${endpoint}`, 'POST', {}, editorHeaders)).status() === 403, `Restricted editor cannot write ${endpoint}`);
        await editor.page.goto(`${base}/admin#/sw/product/detail/${fixture.productId}/stpi-bazaraki`, { waitUntil: 'domcontentloaded', timeout: 90000 });
        await editor.page.getByRole('heading', { name: t.title, exact: true }).waitFor();
        await chooseFeed(editor.page);
        const productCard = card(editor.page, t.title);
        await productCard.locator('.mt-loader').waitFor({ state: 'hidden' });
        await waitEnabled(editor.page, productCard.getByRole('button', { name: t.save, exact: true }));
        check(await productCard.getByRole('button', { name: t.save, exact: true }).isEnabled(), 'Restricted editor loads actual override and can edit product');
        const revokedRead = editorPrivileges.filter(privilege => privilege !== 'stpi_bazaraki.configure');
        await writeRole(revokedRead);
        let denied = waitResponse(editor.page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && response.status() === 403);
        await productCard.getByRole('button', { name: t.refresh, exact: true }).click(); await denied;
        await productCard.getByText(t.editorLoadError, { exact: true }).waitFor();
        check(await productCard.getByRole('button', { name: t.save, exact: true }).isDisabled() && !(await productCard.getByLabel(t.include, { exact: true }).isChecked()), 'Real read-permission revocation clears prior product settings and locks Save');
        await writeRole(editorPrivileges);
        let reloaded = waitResponse(editor.page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && response.status() === 200);
        await productCard.getByRole('button', { name: t.refresh, exact: true }).click(); await reloaded;
        await waitEnabled(editor.page, productCard.getByRole('button', { name: t.save, exact: true }));
        check(await productCard.getByRole('button', { name: t.save, exact: true }).isEnabled(), 'Product editor recovers only after successful current override reload');
        await writeRole(editorPrivileges.filter(privilege => privilege !== 'stpi_bazaraki.listings'));
        denied = waitResponse(editor.page, response => response.url().endsWith('/api/_action/stpi-bazaraki/override') && response.request().method() === 'POST' && response.status() === 403);
        await productCard.getByRole('button', { name: t.save, exact: true }).click(); await denied;
        check(await productCard.getByRole('button', { name: t.save, exact: true }).isDisabled(), 'Real write-permission revocation locks product editor until reload');
        await writeRole(editorPrivileges);
        await plugin(editor.page, false);
        await editor.page.getByRole('tab', { name: t.listings, exact: true }).click();
        await editor.page.getByRole('button', { name: t.loadProducts, exact: true }).click();
        await editor.page.getByText('Synthetic laptop', { exact: true }).first().click();
        const modal = editor.page.locator('.sw-modal');
        await modal.getByRole('button', { name: t.save, exact: true }).waitFor();
        await waitEnabled(editor.page, modal.getByRole('button', { name: t.save, exact: true }));
        await writeRole(revokedRead);
        denied = waitResponse(editor.page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && response.status() === 403);
        await modal.getByRole('button', { name: t.refresh, exact: true }).click(); await denied;
        await modal.getByText(t.editorLoadError, { exact: true }).waitFor();
        check(await modal.getByRole('button', { name: t.save, exact: true }).isDisabled() && !(await modal.getByLabel(t.include, { exact: true }).isChecked()), 'Listing modal clears old settings and locks Save after actual HTTP read failure');
        await writeRole(editorPrivileges);
        reloaded = waitResponse(editor.page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/override/${fixture.productId}`) && response.status() === 200);
        await modal.getByRole('button', { name: t.refresh, exact: true }).click(); await reloaded;
        await waitEnabled(editor.page, modal.getByRole('button', { name: t.save, exact: true }));
        check(await modal.getByRole('button', { name: t.save, exact: true }).isEnabled(), 'Listing modal recovers after a successful current reload');
        await editor.page.screenshot({ path: path.join(root, 'artifacts/restricted-editor-native.png'), fullPage: true });
    } catch (error) {
        if (activePage) {
            await activePage.screenshot({ path: path.join(root, 'artifacts/editors-acl-failure.png'), fullPage: true, timeout: 10000 }).catch(() => {});
            console.error(JSON.stringify({ url: activePage.url(), body: redact((await activePage.locator('body').innerText({ timeout: 5000 }).catch(() => '')).slice(-4500)) }));
        }
        throw error;
    } finally {
        const failures = [];
        const cleanup = async (name, task) => { try { await task(); } catch (error) { failures.push(`${name}: ${redact(error.message)}`); } };
        if (headers) {
            if (account) await cleanup('Restore account', async () => successful(await call('_action/stpi-bazaraki/account', 'POST', { id: account.id, name: account.name, settings: account.settings }), 'Restore account'));
            if (location) await cleanup('Restore location', async () => successful(await call('_action/stpi-bazaraki/location', 'POST', { id: location.id, name: location.name, accountId: location.accountId, district: location.district, settings: location.settings }), 'Restore location'));
            if (userCreated) await cleanup('Remove temporary native user', async () => successful(await call(`user/${userId}`, 'DELETE'), 'Delete user'));
            if (roleCreated) await cleanup('Remove temporary native role', async () => successful(await call(`acl-role/${roleId}`, 'DELETE'), 'Delete role'));
        }
        if (editor) await editor.context.close();
        if (admin) await admin.context.close();
        await api.dispose(); await browser.close();
        if (failures.length) throw new Error(`Cleanup failed: ${failures.join('; ')}`);
        fs.rmSync(cleanupManifest, { force: true });
        if (headers) check(true, 'Native synthetic user/role removed and merchant/location names restored');
    }
})().then(() => { report('passed'); console.log(JSON.stringify({ status: 'passed', checks: results.length })); }).catch(error => { report('failed', { error: redact(error.message) }); console.error(redact(error.message)); process.exit(1); });
