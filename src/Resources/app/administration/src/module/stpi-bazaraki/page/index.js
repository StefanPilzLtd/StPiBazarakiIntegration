import template from './page.html.twig';
import './page.scss';
Shopware.Component.register('stpi-bazaraki-page', {
    template,
    inject: ['acl', 'repositoryFactory'],
    mixins: [Shopware.Mixin.getByName('notification')],
    data() {
        return {
            busy: false, tab: 'overview', state: { feeds: [] }, taxonomy: { categories: {}, districts: {} },
            accounts: [], locations: [], feeds: [], mappings: [], builds: [], products: [], total: 0, page: 1, search: '',
            feedId: '', report: null, preview: null, feedUrl: '', plans: null,
            account: { name: '', settings: {} }, location: { name: '', accountId: '', district: '', settings: {} },
            feed: { name: '', accountId: '', salesChannelId: null, languageId: null, productStreamId: null, enabled: false, settings: { stockBuffer: 0, locationId: '', variantStrategy: 'representative', removalLimitPercent: 10 } },
            mapping: { feedId: '', shopwareCategoryId: null, bazarakiCategory: '', attributes: {} },
            mappingValueRows: {}, mappingCustomFieldIds: {}, mappingRowId: 0, bulkProductIds: [],
            listing: { feedId: '', productId: null, settings: { enabled: true, representative: false, sold: false, category: '', attributes: {} } },
            priceBase: '100.00', pricePercent: '0', priceFixed: '0', priceResult: '',
            titleTemplate: '{{ name }}', templateName: '', templateResult: '',
            mediaId: null, mediaResult: null, costScenario: { gross: '100', taxRate: '19', cost: '50', listingFee: '0', promotionFee: '0' }, costResult: null,
        };
    },
    computed: {
        availableTabs() {
            const tabs = ['overview'];
            if (this.acl.can('stpi_bazaraki.configure')) tabs.push('setup', 'mappings');
            tabs.push('listings');
            if (['prices', 'templates', 'media', 'analytics'].some(right => this.acl.can(`stpi_bazaraki.${right}`))) tabs.push('tools');
            if (this.acl.can('stpi_bazaraki.plans')) tabs.push('plans');
            tabs.push('help');
            return tabs;
        },
        categoryOptions() { return Object.entries(this.taxonomy.categories).map(([value]) => ({ value, label: `${this.categoryLabel(value)} (${value})` })); },
        districtOptions() { return Object.entries(this.taxonomy.districts).map(([value, label]) => ({ value, label: `${label} (${value})` })).sort((a, b) => a.label.localeCompare(b.label)); },
        accountOptions() { return this.accounts.map((x) => ({ value: x.id, label: x.name })); },
        locationOptions() { return this.locations.filter((x) => x.accountId === this.feed.accountId).map((x) => ({ value: x.id, label: x.name })); },
        feedOptions() { return this.state.feeds.map((x) => ({ value: x.id, label: x.name })); },
        mappingAttributes() { return Object.entries(this.taxonomy.categories[this.mapping.bazarakiCategory]?.attributes || {}).map(([key, x]) => ({ key, ...x, label: this.translated(`attributes.${key}`, x.label) })); },
        listingAttributes() { return Object.entries(this.taxonomy.categories[this.listing.settings.category]?.attributes || {}).map(([key, x]) => ({ key, ...x, label: this.translated(`attributes.${key}`, x.label) })); },
        productColumns() { return ['productNumber', 'title', 'price', 'localState'].map((property) => ({ property, label: this.t(property === 'title' ? 'productName' : property), primary: property === 'productNumber', allowResize: true })); },
        productRepository() { return this.repositoryFactory.create('product'); },
        mappingSourceOptions() { return ['static', 'customField', 'property'].map(value => ({ value, label: this.t(`mappingSources.${value}`) })); },
        productCustomFieldCriteria() {
            const criteria = new Shopware.Data.Criteria(1, 100);
            criteria.addFilter(Shopware.Data.Criteria.equals('customFieldSet.relations.entityName', 'product'));
            return criteria;
        },
        planOptions() { return ['professional', 'advanced']; },
        selectedFeed() { return this.feeds.find((x) => x.id === this.feedId); },
    },
    created() { this.load(); },
    methods: {
        clone(value) { return value === undefined ? undefined : JSON.parse(JSON.stringify(value)); },
        activePlan(plan) { return Shopware.InAppPurchase.isActive('StPiBazarakiIntegration', plan); },
        translated(key, fallback) { return this.$te(`stpi-bazaraki.${key}`) ? this.t(key) : fallback; },
        categoryLabel(id) { return this.translated(`categories.${id}`, this.taxonomy.categories[id]?.label || id); },
        stateLabel(state) { return this.translated(`states.${state}`, state); },
        t(key) { return this.$tc(`stpi-bazaraki.${key}`); },
        client() { return Shopware.Application.getContainer('init').httpClient; },
        async api(path, data = null, method = 'get') {
            const headers = { ...{ Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` }, 'Content-Type': 'application/json' };
            const url = `_action/stpi-bazaraki/${path}`;
            const response = method === 'get' ? await this.client().get(url, { headers }) : await this.client().post(url, data || {}, { headers });
            return response.data;
        },
        error(e) {
            const code = e?.response?.data?.errors?.[0]?.code?.replace('STPI_BAZARAKI.', '') || 'request_failed';
            const key = `stpi-bazaraki.errors.${code.split(':')[0]}`;
            this.createNotificationError({ title: this.t('error'), message: this.$te(key) ? this.$tc(key) : this.t('requestFailed') });
        },
        async work(fn) { this.busy = true; try { await fn(); } catch (e) { this.error(e); } finally { this.busy = false; } },
        async load() {
            await this.work(async () => {
                [this.state, this.taxonomy] = await Promise.all([this.api('state'), this.api('taxonomy')]);
                if (this.acl.can('stpi_bazaraki.configure')) {
                    const result = await Promise.all(['account', 'location', 'feed', 'mapping'].map((x) => this.api(`configuration/${x}?limit=100`)));
                    [this.accounts, this.locations, this.feeds, this.mappings] = result.map((x) => x.items);
                }
                if (!this.feedId && this.state.feeds.length) this.feedId = this.state.feeds[0].id;
                if (this.acl.can('stpi_bazaraki.plans')) this.plans = await this.api('plans');
            });
        },
        async save(resource, data) {
            await this.work(async () => {
                const payload = this.clone(data);
                if (resource === 'mapping') {
                    payload.feedId = this.feedId;
                    this.applyMappingValues(payload);
                }
                if (resource === 'override') payload.feedId = this.feedId;
                if (resource === 'feed' && !payload.settings.locationId) delete payload.settings.locationId;
                if (resource === 'override') {
                    if (!payload.settings.category) delete payload.settings.category;
                    for (const key of ['title', 'description', 'price', 'locationId']) if (!payload.settings[key]) delete payload.settings[key];
                }
                const result = await this.api(resource, payload, 'post');
                data.id = result.id;
                if (resource === 'feed') this.feedId = result.id;
                this.createNotificationSuccess({ title: this.t('saved'), message: this.t('localSaved') });
            });
            await this.load();
        },
        editFeed(id) {
            const source = this.feeds.find((x) => x.id === id);
            if (!source) return;
            this.feed = Object.fromEntries(['id', 'name', 'accountId', 'salesChannelId', 'languageId', 'productStreamId', 'enabled', 'settings'].map((key) => [key, this.clone(source[key])]));
            this.tab = 'setup';
        },
        async editMapping(row) {
            this.mapping = Object.fromEntries(['id', 'feedId', 'shopwareCategoryId', 'bazarakiCategory', 'attributes'].map((key) => [key, this.clone(row[key])]));
            this.mapping.attributes ||= {};
            this.mappingValueRows = {};
            this.mappingCustomFieldIds = {};
            const mapping = this.mapping;
            for (const [key, source] of Object.entries(mapping.attributes)) {
                this.mappingValueRows[key] = Object.entries(source.values || {}).map(([sourceValue, target]) => ({ id: ++this.mappingRowId, source: sourceValue, target }));
            }
            await this.work(async () => {
                const names = Object.values(mapping.attributes).filter(source => source.source === 'customField').map(source => source.field);
                if (!names.length) return;
                const criteria = new Shopware.Data.Criteria(1, 100);
                criteria.addFilter(Shopware.Data.Criteria.equalsAny('name', names));
                const fields = await this.repositoryFactory.create('custom_field').search(criteria, Shopware.Context.api);
                if (mapping !== this.mapping) return;
                for (const [key, source] of Object.entries(mapping.attributes)) {
                    if (source.source === 'customField') this.mappingCustomFieldIds[key] = fields.find(field => field.name === source.field)?.id || null;
                }
            });
        },
        newMapping() {
            this.mapping = { feedId: this.feedId, shopwareCategoryId: null, bazarakiCategory: '', attributes: {} };
            this.mappingValueRows = {};
            this.mappingCustomFieldIds = {};
        },
        attributeOptions(field) { return Object.entries(field.values || {}).map(([value, label]) => ({ value, label: this.translated(`values.${field.key}.${value}`, label) })); },
        changeCategory() { this.mapping.attributes = {}; this.mappingValueRows = {}; this.mappingCustomFieldIds = {}; },
        setAttribute(key, value) { this.mapping.attributes[key] = { source: 'static', value: value || '' }; },
        setMappingSource(key, source) {
            if ((this.mapping.attributes[key]?.source || 'static') === source) return;
            this.mapping.attributes[key] = source === 'static' ? { source, value: '' } : { source, field: '' };
            this.mappingValueRows[key] = [];
            this.mappingCustomFieldIds[key] = null;
        },
        async selectCustomField(key, id) {
            if (id && this.mappingCustomFieldIds[key] === id) return;
            const mapping = this.mapping;
            this.mappingCustomFieldIds[key] = id;
            this.setMappingField(key, '');
            if (!id) return;
            await this.work(async () => {
                const field = await this.repositoryFactory.create('custom_field').get(id, Shopware.Context.api);
                if (mapping === this.mapping && this.mappingCustomFieldIds[key] === id) this.setMappingField(key, field.name);
            });
        },
        setMappingField(key, field) {
            const source = this.mapping.attributes[key];
            if (!source || source.field === field) return;
            source.field = field || '';
            delete source.values;
            this.mappingValueRows[key] = [];
        },
        propertyOptionCriteria(key) {
            const criteria = new Shopware.Data.Criteria(1, 100);
            criteria.addFilter(Shopware.Data.Criteria.equals('groupId', this.mapping.attributes[key]?.field || '00000000000000000000000000000000'));
            return criteria;
        },
        addMappingValue(key) {
            this.mappingValueRows[key] ||= [];
            if (this.mappingValueRows[key].length < 500) this.mappingValueRows[key].push({ id: ++this.mappingRowId, source: '', target: '' });
        },
        removeMappingValue(key, id) { this.mappingValueRows[key] = (this.mappingValueRows[key] || []).filter(row => row.id !== id); },
        applyMappingValues(payload) {
            for (const [key, source] of Object.entries(payload.attributes)) {
                if (source.source === 'static') continue;
                const rows = this.mappingValueRows[key];
                if (!rows) continue;
                if (!rows.length) { delete source.values; continue; }
                const values = Object.create(null);
                const allowed = this.taxonomy.categories[payload.bazarakiCategory]?.attributes[key]?.values;
                for (const row of rows) {
                    if (!row.source || !row.target || row.source.length > 255 || row.target.length > 255 || Object.hasOwn(values, row.source) || (allowed && !Object.hasOwn(allowed, row.target))) {
                        throw { response: { data: { errors: [{ code: 'STPI_BAZARAKI.invalid_value_mapping' }] } } };
                    }
                    values[row.source] = row.target;
                }
                source.values = values;
            }
        },
        async updateProductSelection(settings) {
            if (!this.feedId || !this.acl.can('stpi_bazaraki.listings') || !this.bulkProductIds.length || this.bulkProductIds.length > 100) return;
            await this.work(async () => {
                const result = await this.api(`feed/${this.feedId}/selection`, { productIds: [...this.bulkProductIds], settings }, 'post');
                this.createNotificationSuccess({ title: this.t('saved'), message: `${result.updated} ${this.t('bulkUpdated')}` });
                this.bulkProductIds = [];
            });
            await this.loadProducts();
        },
        async loadProducts() {
            if (!this.feedId) return;
            await this.work(async () => { const data = await this.api(`feed/${this.feedId}/products?page=${this.page}&limit=25&search=${encodeURIComponent(this.search)}`); this.products = data.items; this.total = data.total; });
        },
        async validate() { if (!this.feedId) return; await this.work(async () => { this.report = await this.api(`feed/${this.feedId}/validate`, {}, 'post'); }); },
        async generate() { if (!this.feedId) return; await this.work(async () => { this.report = await this.api(`feed/${this.feedId}/generate`, {}, 'post'); }); },
        async token() {
            if (!this.feedId) return;
            await this.work(async () => { const data = await this.api(`feed/${this.feedId}/token`, {}, 'post'); this.feedUrl = `${window.location.origin}${Shopware.Context.api.basePath || ''}/stpi-bazaraki/feed/${this.feedId}/${data.token}.xml`; });
        },
        async inspect(row) {
            row = row?.item || row;
            if (!row?.productId) return;
            this.preview = row;
            if (this.acl.can('stpi_bazaraki.configure')) {
                await this.work(async () => {
                    const saved = await this.api(`feed/${this.feedId}/override/${row.productId}`);
                    this.listing = saved.id ? { id: saved.id, feedId: this.feedId, productId: row.productId, settings: { attributes: {}, ...this.clone(saved.settings) } } : { feedId: this.feedId, productId: row.productId, settings: { enabled: true, representative: false, sold: false, category: row.category || '', attributes: { ...row.attributes } } };
                });
            }
        },
        async exportReport() {
            if (!this.feedId) return;
            await this.work(async () => {
                const response = await this.client().get(`_action/stpi-bazaraki/feed/${this.feedId}/report`, { headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` }, responseType: 'blob' });
                const url = URL.createObjectURL(new Blob([response.data], { type: 'text/csv' }));
                const anchor = document.createElement('a'); anchor.href = url; anchor.download = 'bazaraki-local-report.csv'; anchor.click(); URL.revokeObjectURL(url);
            });
        },
        togglePricing(active) { if (active) this.feed.settings.priceRule = { percent: '0', fixed: '0', stepCents: 1 }; else delete this.feed.settings.priceRule; },
        async optimizeMedia() { if (!this.mediaId) return; await this.work(async () => { this.mediaResult = await this.api(`media/${this.mediaId}/optimize`, {}, 'post'); }); },
        async calculateCosts() { await this.work(async () => { this.costResult = await this.api('profitability', this.costScenario, 'post'); }); },
        async pricePreview() { await this.work(async () => { const data = await this.api('price-preview', { base: this.priceBase, rule: { percent: this.pricePercent, fixed: this.priceFixed } }, 'post'); this.priceResult = data.price; }); },
        async templatePreview() { await this.work(async () => { const data = await this.api('template-preview', { template: this.titleTemplate, variables: { name: this.templateName } }, 'post'); this.templateResult = data.text; }); },
        purchase(identifier) {
            if (!this.acl.can('stpi_bazaraki.purchase') || !this.plans?.checkoutCatalogRegistered || Shopware.InAppPurchase.isActive('StPiBazarakiIntegration', identifier)) return;
            Shopware.Store.get('inAppPurchaseCheckout').request({ identifier }, 'StPiBazarakiIntegration');
        },
        async refreshLicense() {
            if (!this.plans?.nativeRefreshAvailable) return;
            await this.work(async () => { await this.client().post('_action/in-app-purchases/refresh', {}, { headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` } }); this.plans = await this.api('plans'); });
        },
    },
});
