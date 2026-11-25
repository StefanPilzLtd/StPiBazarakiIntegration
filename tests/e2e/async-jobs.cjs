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
const artifact = path.join(root, 'artifacts/e2e-async-jobs.json');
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
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1' || process.env.BAZARAKI_ASYNC_MANUAL_WORKER !== '1') throw new Error('Explicit disposable installation and initially stopped manual worker acknowledgements are required');
    const browser = await chromium.launch({ headless: false });
    const api = await request.newContext({ baseURL: base, timeout: 180000 });
    let admin;
    let viewer;
    let headers;
    let latestJobId;
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Real native admin OAuth succeeds');
        headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        const call = (endpoint, method = 'GET', data, auth = headers) => api.fetch(`/api/_action/stpi-bazaraki/${endpoint}`, { method, data, headers: auth });
        const readJob = async (jobId) => {
            const response = await call(`feed/${fixture.feedId}/job/${jobId}`);
            if (response.status() !== 200) throw new Error(`Read synthetic job: HTTP ${response.status()}`);
            return response.json();
        };
        const feeds = await call('configuration/feed?limit=100');
        const feed = (await feeds.json()).items.find(row => row.id === fixture.feedId);
        check(feeds.status() === 200 && feed?.enabled === false && feed.name === 'Synthetic local validation feed', 'Only exact disabled synthetic local feed is used');
        const initial = await call(`feed/${fixture.feedId}/job`);
        check(initial.status() === 200 && (await initial.json()).job === null, 'No other active synthetic job exists before deterministic queued tests');
        admin = await login(browser, credentials.admin);
        const page = admin.page;
        const errors = []; page.on('pageerror', error => errors.push(error.message));
        const overview = card(page, t.overview);
        const accepted = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/validate`) && response.status() === 202);
        await overview.getByRole('button', { name: t.validate, exact: true }).click();
        const acceptedBody = await (await accepted).json(); latestJobId = acceptedBody.jobId;
        check(acceptedBody.status === 'queued' && acceptedBody.kind === 'validate' && !acceptedBody.result, 'Actual HTTP 202 accepts a queued validation without a result');
        const panel = card(page, t.jobs.title);
        await panel.locator('[data-job-status="queued"]').waitFor();
        check(await panel.getByText(t.jobs.queuedHelp, { exact: true }).isVisible(), 'Waiting UI explains the missing or busy worker honestly');
        check(!(await panel.innerText()).includes(latestJobId), 'Merchant processing display contains no raw job identifier');
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        const wizard = card(page, t.onboarding);
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === t.wizard.status.todo, 'Accepted queued job is not a completed local validation milestone');
        check(await card(page, t.accounts).getByLabel(t.name, { exact: true }).isEnabled(), 'Queued job keeps the configuration interface responsive');
        await page.reload({ waitUntil: 'domcontentloaded', timeout: 90000 });
        await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
        await card(page, t.jobs.title).locator('[data-job-status="queued"]').waitFor();
        check((await readJob(latestJobId)).status === 'queued', 'Reload resumes the same persisted queued job while no worker is running');
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        await wizard.locator('[data-onboarding-step="channel"]').click();
        await wizard.getByRole('button', { name: t.wizard.open, exact: true }).click();
        await card(page, t.feed).getByRole('button', { name: t.newFeed, exact: true }).click();
        check(await page.locator('[data-job-status]').count() === 0, 'New feed clears the old job display and invalidates polling context');
        check((await readJob(latestJobId)).status === 'queued', 'Leaving the feed does not silently cancel its backend job');
        await page.getByRole('tab', { name: t.overview, exact: true }).click();
        const feedSelect = overview.getByLabel(t.feed, { exact: true });
        if ((await feedSelect.evaluate(element => element.tagName)) === 'SELECT') await feedSelect.selectOption(fixture.feedId);
        else { await feedSelect.click(); await page.getByText(feed.name, { exact: true }).click(); }
        await panel.locator('[data-job-status="queued"]').waitFor();
        check(true, 'Returning to the selected persisted feed resumes its active native job');
        const cancelled = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/job/${latestJobId}/cancel`) && response.status() === 202);
        await panel.getByRole('button', { name: t.jobs.cancel, exact: true }).click();
        const cancellation = await (await cancelled).json();
        check(cancellation.cancelRequested === true || cancellation.status === 'cancelled', 'Explicit cancel is acknowledged by the native backend');
        if (cancellation.status !== 'cancelled') {
            report('running', { phase: 'cancellation_worker_required', jobId: latestJobId });
            console.log('ASYNC_JOB_PHASE cancellation_worker_required');
        }
        await panel.locator('[data-job-status="cancelled"]').waitFor({ timeout: 180000 });
        check((await readJob(latestJobId)).status === 'cancelled', 'Actual cancellation reaches persisted terminal state without a successful result');
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === t.wizard.status.todo, 'Cancellation never marks local validation complete');
        const viewerOauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.viewer.username, password: credentials.viewer.password } });
        check(viewerOauth.status() === 200, 'Actual restricted viewer OAuth succeeds');
        const viewerHeaders = { Authorization: `Bearer ${(await viewerOauth.json()).access_token}` };
        for (const [endpoint, method] of [[`feed/${fixture.feedId}/job`, 'GET'], [`feed/${fixture.feedId}/job/${latestJobId}`, 'GET'], [`feed/${fixture.feedId}/job/${latestJobId}/cancel`, 'POST'], [`feed/${fixture.feedId}/validate`, 'POST']]) check((await call(endpoint, method, method === 'POST' ? {} : undefined, viewerHeaders)).status() === 403, `Viewer is denied native ${method} ${endpoint.split('/').at(-1)}`);
        viewer = await login(browser, credentials.viewer);
        check(await viewer.page.getByRole('heading', { name: t.jobs.title, exact: true }).count() === 0 && await viewer.page.getByRole('button', { name: t.jobs.cancel, exact: true }).count() === 0, 'Viewer receives no job status or cancellation controls');
        await viewer.context.close(); viewer = null;
        await page.getByRole('tab', { name: t.overview, exact: true }).click();
        const secondAccepted = waitResponse(page, response => response.url().endsWith(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/validate`) && response.status() === 202);
        await overview.getByRole('button', { name: t.validate, exact: true }).click();
        const second = await (await secondAccepted).json(); latestJobId = second.jobId;
        check(second.status === 'queued', 'A new validation is independently queued after cancellation');
        await panel.locator('[data-job-status="queued"]').waitFor();
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === t.wizard.status.todo, 'Second acceptance also leaves the milestone pending');
        report('running', { phase: 'worker_required', jobId: latestJobId });
        console.log('ASYNC_JOB_PHASE worker_required');
        await panel.locator('[data-job-status="complete"]').waitFor({ timeout: 240000 });
        const complete = await readJob(latestJobId);
        check(complete.status === 'complete' && complete.kind === 'validate' && Number.isSafeInteger(complete.result?.selected), 'Real native Messenger worker persists the completed local validation result');
        check(complete.progress.processed === complete.result.selected, 'Actual progress count matches the number of validated products');
        const expected = complete.result.selected > 0 && complete.result.valid > 0 && complete.result.invalid === 0 ? t.wizard.status.validated : t.wizard.status.issues;
        await wizard.getByText(expected, { exact: true }).first().waitFor();
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === expected, 'Only the matching completed worker result changes the local milestone');
        check((await wizard.locator('[data-onboarding-step="test"] small').innerText()) === t.wizard.status.external, 'Completed local background validation is no Bazaraki test import');
        check(await panel.getByText(t.jobs.completeHelp, { exact: true }).isVisible(), 'Completion remains explicitly local in the merchant interface');
        await page.reload({ waitUntil: 'domcontentloaded', timeout: 90000 });
        await page.getByRole('heading', { name: t.title, exact: true }).waitFor();
        await page.getByRole('tab', { name: t.setup, exact: true }).click();
        check((await wizard.locator('[data-onboarding-step="validate"] small').innerText()) === t.wizard.status.todo, 'Reload does not reuse an old completed job as a fresh validation');
        check(errors.length === 0, 'Async job interface produces no browser runtime errors');
        report('passed', { assertions: results.length, phase: 'complete' });
        console.log(`Native async processing browser checks passed: ${results.length}`);
    } catch (error) {
        report('failed', { error: redact(error.stack || error) });
        console.error(redact(error.stack || error)); process.exitCode = 1;
    } finally {
        if (headers && latestJobId) {
            const response = await api.get(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/job/${latestJobId}`, { headers }).catch(() => null);
            const job = response?.status() === 200 ? await response.json() : null;
            if (job && ['queued', 'running'].includes(job.status)) await api.post(`/api/_action/stpi-bazaraki/feed/${fixture.feedId}/job/${latestJobId}/cancel`, { headers, data: {} }).catch(() => {});
        }
        await admin?.context.close(); await viewer?.context.close(); await api.dispose(); await browser.close();
    }
})().catch(error => { console.error(redact(error.stack || error)); process.exitCode = 1; });
