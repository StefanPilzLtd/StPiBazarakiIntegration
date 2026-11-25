// Actual native HTTP verification after removing the disposable synthetic provider.
const { request } = require('playwright');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
(async () => {
    if (process.env.BAZARAKI_TEST_INSTALLATION !== '1') throw new Error('Disposable installation acknowledgement required');
    const credentials = JSON.parse(fs.readFileSync(path.join(process.env.BAZARAKI_FIXTURE_DIR || '/fixtures', 'bazaraki-test-credentials.json')));
    const api = await request.newContext({ baseURL: process.env.BAZARAKI_BASE_URL || 'http://app:8000', timeout: 90000 });
    const results = [];
    function check(passed, name) { results.push({ passed: !!passed, name }); if (!passed) throw new Error(name); }
    try {
        const oauth = await api.post('/api/oauth/token', { data: { grant_type: 'password', client_id: 'administration', scope: 'write', username: credentials.admin.username, password: credentials.admin.password } });
        check(oauth.status() === 200, 'Native owned synthetic administrator login after provider cleanup');
        const headers = { Authorization: `Bearer ${(await oauth.json()).access_token}` };
        const plans = await api.get('/api/_action/stpi-bazaraki/plans', { headers });
        const state = await plans.json();
        check(plans.status() === 200 && state.tier === 'basic' && state.features['advanced-pricing'] === false && state.features['listing-optimizer'] === false, 'Original native Shopware Basic entitlements restored');
        for (const [endpoint, data] of [['price-preview', { base: '100', rule: { percent: '10' } }], ['template-preview', { template: '{{ name }}', variables: { name: 'Synthetic sample' } }]]) {
            check((await api.post(`/api/_action/stpi-bazaraki/${endpoint}`, { headers, data })).status() === 403, `Native ${endpoint} denied after synthetic provider removal`);
        }
        fs.writeFileSync(path.join(root, 'artifacts/e2e-native-entitlement-reset.json'), JSON.stringify({ status: 'passed', results, officialPurchases: false, syntheticProviderRemoved: true }, null, 2));
        console.log(`Native entitlement reset checks passed: ${results.length}`);
    } catch (error) {
        fs.writeFileSync(path.join(root, 'artifacts/e2e-native-entitlement-reset.json'), JSON.stringify({ status: 'failed', results, error: error.message }, null, 2));
        throw error;
    } finally { await api.dispose(); }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
