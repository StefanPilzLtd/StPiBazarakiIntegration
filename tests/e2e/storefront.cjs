const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const base = process.env.BAZARAKI_BASE_URL || 'http://app:8000';
const fixtureDir = process.env.BAZARAKI_FIXTURE_DIR || '/fixtures';
const mode = process.env.BAZARAKI_STOREFRONT_MODE;
if (!['inactive', 'active'].includes(mode)) throw new Error('Explicit isolated regression mode required');
const fixture = JSON.parse(fs.readFileSync(path.join(fixtureDir, 'bazaraki-test-fixtures.json')));
const results = [];
const snapshots = {};
function check(condition, name) { results.push({ name, passed: !!condition }); if (!condition) throw new Error(name); }
(async () => {
    const browser = await chromium.launch({ headless: false });
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
    const page = await context.newPage(); page.setDefaultTimeout(60000);
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    async function navigate(route, name) {
        const response = await page.goto(base + route, { waitUntil: 'domcontentloaded', timeout: 90000 });
        check(response && response.status() === 200, `${name}: native page returns 200`);
        await page.locator('main').waitFor();
        const html = await page.content();
        check(!/stpi-bazaraki\/feed\/|tokenHash|Bearer\s+eyJ/.test(html), `${name}: no plugin feed secret or authorization in HTML`);
        return response;
    }
    try {
        await navigate('/', 'Home');
        const cookies = page.getByRole('button', { name: 'Only technically required', exact: true });
        if (await cookies.isVisible()) await cookies.click();
        snapshots.homeHeading = (await page.locator('h1').innerText()).trim();
        await navigate('/detail/' + fixture.productId, 'Product');
        snapshots.productHeading = (await page.locator('h1').innerText()).trim();
        check(snapshots.productHeading === 'Synthetic laptop', 'Product: native selected product renders');
        const canonical = await page.locator('link[rel="canonical"]').getAttribute('href');
        check(!!canonical && new URL(canonical).pathname !== '/', 'Product: canonical SEO URL present');
        snapshots.canonicalPath = new URL(canonical).pathname;
        snapshots.productPrice = (await page.locator('.product-detail-price').innerText()).replace(/\s+/g, ' ').trim();
        check(snapshots.productPrice.includes('110.00'), 'Product: native gross price is unchanged');
        const added = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname.includes('/checkout/line-item/add'), { timeout: 90000 });
        await page.getByRole('button', { name: 'Add to shopping cart', exact: true }).click();
        const addedResponse = await added;
        check(addedResponse.status() >= 200 && addedResponse.status() < 400, 'Cart: native add-to-cart POST succeeds');
        await navigate('/checkout/cart', 'Cart');
        await page.locator('.line-item').filter({ hasText: 'Synthetic laptop' }).waitFor();
        snapshots.cartProductCount = await page.locator('.line-item').filter({ hasText: 'Synthetic laptop' }).count();
        check(snapshots.cartProductCount === 1, 'Cart: exactly one synthetic product is rendered');
        check((await page.locator('main').innerText()).includes('110.00'), 'Cart: native product price remains unchanged');
        await navigate('/checkout/confirm', 'Checkout entry');
        snapshots.checkoutPath = new URL(page.url()).pathname;
        check(await page.locator('form.register-form').isVisible(), 'Checkout entry: native registration form available');
        check(!new URL(page.url()).pathname.includes('finish'), 'Checkout entry: no order was placed');
        await navigate('/account/login', 'Account login');
        check(await page.locator('input[name="username"]').isVisible(), 'Account login: native email field available');
        check(await page.locator('#loginPassword').isVisible(), 'Account login: native password field available');
        await navigate('/account/recover', 'Password recovery');
        check(await page.locator('#recoverMail').isVisible(), 'Password recovery: native form available without sending mail');
        await navigate('/', 'Anonymous repeated home request');
        check((await page.locator('h1').innerText()).trim() === snapshots.homeHeading, 'Repeated home: heading stable');
        await navigate('/navigation/' + fixture.categoryId, 'Category listing');
        snapshots.categoryProductPresent = await page.locator('.product-box').filter({ hasText: 'Synthetic laptop' }).count() > 0;
        check(snapshots.categoryProductPresent, 'Category: native product card remains visible');
        await navigate('/search?search=Synthetic%20laptop', 'Product search');
        snapshots.searchProductPresent = await page.locator('.product-box').filter({ hasText: 'Synthetic laptop' }).count() > 0;
        check(snapshots.searchProductPresent, 'Search: native product card remains visible');
        check(errors.length === 0, `No browser page errors (${errors.length})`);
        if (mode === 'active') {
            const baseline = JSON.parse(fs.readFileSync(path.join(root, 'artifacts/storefront-inactive.json')));
            check(baseline.status === 'passed', 'Comparison: inactive baseline passed');
            check(JSON.stringify(snapshots) === JSON.stringify(baseline.snapshots), 'Comparison: headings, gross price, canonical URL, cart, category and search results unchanged with active plugin');
        }
    } finally { await context.close(); await browser.close(); }
})().then(() => {
    fs.writeFileSync(path.join(root, `artifacts/storefront-${mode}.json`), JSON.stringify({ status: 'passed', mode, results, snapshots, orderSubmitted: false, accountCreated: false, mailSent: false, scope: 'isolated native storefront smoke comparison; not complete checkout/payment/cache-proxy regression' }, null, 2));
    console.log(JSON.stringify({ status: 'passed', mode, checks: results.length }));
}).catch(error => {
    fs.writeFileSync(path.join(root, `artifacts/storefront-${mode}.json`), JSON.stringify({ status: 'failed', mode, error: error.message, results, snapshots }, null, 2));
    console.error(error.message); process.exit(1);
});
