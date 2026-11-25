import template from './page.html.twig';
import './page.scss';
Shopware.Component.register('stpi-bazaraki-page', {
    template,
    inject: ['acl', 'repositoryFactory'],
    mixins: [Shopware.Mixin.getByName('notification')],
    data() {
        return {
            busy: false,
            onboardingIndex: 0,
            validationFeedId: '',
            previewReviewedFeedId: '',
            generatedFeedId: '',
            job: null,
            jobLoading: false,
            jobSubmitting: false,
            jobPollError: false,
            jobEpoch: 0,
            jobDisposed: false,
            jobPollTimer: null,
            invalidatedJobIds: [],
            tab: 'overview',
            state: { feeds: [] },
            taxonomy: { categories: {}, districts: {} },
            accounts: [],
            locations: [],
            feeds: [],
            mappings: [],
            builds: [],
            products: [],
            productsRequest: 0,
            total: 0,
            page: 1,
            search: '',
            feedId: '',
            report: null,
            preview: null,
            feedUrl: '',
            showXmlPreview: false,
            plans: null,
            listingLoadedKey: '',
            listingRequest: 0,
            listingLoading: false,
            listingLoadError: false,
            account: { name: '', settings: {} },
            location: { name: '', accountId: '', district: '', settings: {} },
            feed: this.defaultFeed(),
            mapping: {
                feedId: '',
                shopwareCategoryId: null,
                bazarakiCategory: '',
                attributes: {},
            },
            mappingValueRows: {},
            mappingCustomFieldIds: {},
            mappingRowId: 0,
            bulkProductIds: [],
            listing: {
                feedId: '',
                productId: null,
                settings: {
                    enabled: true,
                    representative: false,
                    sold: false,
                    category: '',
                    attributes: {},
                },
            },
            priceBase: '100.00',
            pricePercent: '0',
            priceFixed: '0',
            priceRounding: 1,
            priceAdvanced: {},
            priceResult: '',
            titleTemplate: '{{ name }}',
            templateName: '',
            templateManufacturer: '',
            templateProductNumber: '',
            templateDescription: '',
            templateResult: '',
            mediaId: null,
            mediaResult: null,
            costScenario: {
                gross: '100',
                taxRate: '19',
                cost: '50',
                listingFee: '0',
                promotionFee: '0',
            },
            costResult: null,
        };
    },
    computed: {
        availableTabs() {
            const tabs = ['overview'];
            if (this.acl.can('stpi_bazaraki.configure'))
                tabs.push('setup', 'mappings');
            tabs.push('listings');
            if (
                ['prices', 'templates', 'media', 'analytics'].some((right) =>
                    this.acl.can(`stpi_bazaraki.${right}`)
                )
            )
                tabs.push('tools');
            if (this.acl.can('stpi_bazaraki.plans')) tabs.push('plans');
            tabs.push('help');
            return tabs;
        },
        onboardingSteps() {
            const feed = this.selectedFeed;
            const mappings = this.mappings.filter(
                (row) => row.feedId === this.feedId
            );
            const account = this.accounts.find(
                (row) => row.id === feed?.accountId
            );
            const sourceConfigured = (source) =>
                !!source &&
                (source.source === 'static'
                    ? source.value !== '' && source.value !== undefined
                    : ['customField', 'property'].includes(source.source) &&
                      !!source.field);
            const mapped = mappings.length > 0;
            const attributesConfigured =
                mapped &&
                mappings.every((row) =>
                    Object.entries(
                        this.taxonomy.categories[row.bazarakiCategory]
                            ?.attributes || {}
                    )
                        .filter(([, field]) => field.required)
                        .every(([key]) =>
                            sourceConfigured(row.attributes?.[key])
                        )
                );
            const conditionConfigured =
                mapped &&
                mappings.every((row) =>
                    sourceConfigured(row.attributes?.condition)
                );
            const localValid =
                this.validationFeedId === this.feedId &&
                this.report?.selected > 0 &&
                this.report?.valid > 0 &&
                this.report?.invalid === 0;
            const location = this.locations.find(
                (row) =>
                    row.id === feed?.settings?.locationId &&
                    row.accountId === feed?.accountId
            );
            const configured = (value) => (value ? 'configured' : 'todo');
            return [
                {
                    id: 'account',
                    target: 'accounts',
                    status: configured(account),
                    right: 'accounts',
                },
                { id: 'xml', target: 'help', status: 'external' },
                {
                    id: 'company',
                    target: 'feed',
                    status: configured(feed?.settings?.businessApproved),
                    right: 'feeds',
                },
                {
                    id: 'channel',
                    target: 'feed',
                    status: configured(feed?.salesChannelId),
                    right: 'feeds',
                },
                {
                    id: 'language',
                    target: 'feed',
                    status: configured(feed?.languageId),
                    right: 'feeds',
                },
                {
                    id: 'selection',
                    target: 'listings',
                    status: feed?.productStreamId ? 'configured' : 'review',
                    right: 'listings',
                },
                {
                    id: 'condition',
                    target: 'mappings',
                    status: configured(conditionConfigured),
                    right: 'mapping',
                },
                {
                    id: 'category',
                    target: 'mappings',
                    status: configured(mapped),
                    right: 'mapping',
                },
                {
                    id: 'attributes',
                    target: 'mappings',
                    status: configured(attributesConfigured),
                    right: 'mapping',
                },
                {
                    id: 'location',
                    target: 'locations',
                    status: configured(
                        location && this.taxonomy.districts[location.district]
                    ),
                    right: 'locations',
                },
                {
                    id: 'preview',
                    target: 'listings',
                    status:
                        this.previewReviewedFeedId === this.feedId &&
                        !!this.feedId
                            ? 'reviewed'
                            : 'review',
                },
                {
                    id: 'generate',
                    target: 'overview',
                    status: !this.canGenerateFeed
                        ? 'locked'
                        : this.generatedFeedId === this.feedId && !!this.feedId
                          ? 'generated'
                          : 'todo',
                    right: 'generate',
                },
                {
                    id: 'validate',
                    target: 'overview',
                    status: localValid
                        ? 'validated'
                        : this.validationFeedId === this.feedId && !!this.feedId
                          ? 'issues'
                          : 'todo',
                    right: 'generate',
                },
                {
                    id: 'url',
                    target: 'feed',
                    status: this.feedUrl ? 'keyCreated' : 'todo',
                    right: 'secrets',
                },
                { id: 'handoff', target: 'help', status: 'external' },
                { id: 'test', target: 'help', status: 'external' },
                { id: 'result', target: 'help', status: 'external' },
                {
                    id: 'automation',
                    target: 'feed',
                    status: feed?.enabled
                        ? 'enabled'
                        : this.selectedContractComplete
                          ? 'todo'
                          : 'locked',
                    right: 'feeds',
                },
            ];
        },
        onboardingStep() {
            return this.onboardingSteps[this.onboardingIndex];
        },
        onboardingConfiguredCount() {
            return this.onboardingSteps.filter((step) =>
                [
                    'configured',
                    'reviewed',
                    'generated',
                    'validated',
                    'keyCreated',
                    'enabled',
                ].includes(step.status)
            ).length;
        },
        categoryOptions() {
            return Object.entries(this.taxonomy.categories).map(([value]) => ({
                value,
                label: `${this.categoryLabel(value)} (${value})`,
            }));
        },
        districtOptions() {
            return Object.entries(this.taxonomy.districts)
                .map(([value, label]) => ({
                    value,
                    label: `${label} (${value})`,
                }))
                .sort((a, b) => a.label.localeCompare(b.label));
        },
        accountOptions() {
            return this.accounts.map((x) => ({ value: x.id, label: x.name }));
        },
        locationOptions() {
            return this.locations
                .filter((x) => x.accountId === this.feed.accountId)
                .map((x) => ({ value: x.id, label: x.name }));
        },
        listingLocationOptions() {
            return this.locations
                .filter((row) => row.accountId === this.selectedFeed?.accountId)
                .map((row) => ({ value: row.id, label: row.name }));
        },
        canGenerateFeed() {
            return (
                this.selectedContractComplete &&
                this.state.feeds.find((row) => row.id === this.feedId)
                    ?.enabled === true
            );
        },
        selectedContractComplete() {
            return (
                this.state.feeds.find((row) => row.id === this.feedId)
                    ?.contractComplete === true
            );
        },
        advancedPriceFields() {
            return ['cost', 'marginPercent', 'minimum', 'maximum'];
        },
        xmlProfileFields() {
            return [
                'externalId',
                'category',
                'title',
                'description',
                'price',
                'district',
            ];
        },
        xmlProfileComplete() {
            const profile = this.feed.settings.xmlContract;
            return (
                !!profile?.version &&
                !!profile?.source &&
                [
                    'root',
                    'item',
                    'imagesContainer',
                    'image',
                    'attributesContainer',
                ].every((key) => this.validXmlTag(profile[key])) &&
                this.xmlProfileFields.every((key) =>
                    this.validXmlTag(profile.fields?.[key])
                )
            );
        },
        xmlStructurePreview() {
            if (!this.xmlProfileComplete) return '';
            const profile = this.feed.settings.xmlContract;
            const lines = [
                '<?xml version="1.0" encoding="UTF-8"?>',
                `<${profile.root}>`,
                `  <${profile.item}>`,
            ];
            const values = {
                externalId: 'PRODUCT-ID',
                category: 'CATEGORY-ID',
                title: 'Product title',
                description: 'Product description',
                price: '100.00',
                district: 'DISTRICT-ID',
            };
            for (const key of this.xmlProfileFields)
                lines.push(
                    `    <${profile.fields[key]}>${values[key]}</${profile.fields[key]}>`
                );
            lines.push(
                `    <${profile.imagesContainer}>`,
                `      <${profile.image}>https://example.com/image.jpg</${profile.image}>`,
                `    </${profile.imagesContainer}>`,
                `    <${profile.attributesContainer}>`,
                '      <condition>2</condition>',
                `    </${profile.attributesContainer}>`,
                `  </${profile.item}>`,
                `</${profile.root}>`
            );
            return lines.join('\n');
        },
        canEnableFeed() {
            return (
                this.xmlProfileComplete &&
                this.feed.settings.xmlContractConfirmed === true &&
                this.feed.settings.businessApproved === true &&
                this.feed.settings.imageReviewed === true &&
                this.feed.settings.ownershipConfirmed === true
            );
        },
        ruleEditorAllowed() {
            return (
                this.acl.can('stpi_bazaraki.feeds') &&
                ((this.acl.can('stpi_bazaraki.prices') &&
                    this.plans?.features?.['advanced-pricing']) ||
                    (this.acl.can('stpi_bazaraki.templates') &&
                        this.plans?.features?.['listing-optimizer']))
            );
        },
        feedOptions() {
            return this.state.feeds.map((x) => ({
                value: x.id,
                label: x.name,
            }));
        },
        mappingAttributes() {
            return Object.entries(
                this.taxonomy.categories[this.mapping.bazarakiCategory]
                    ?.attributes || {}
            ).map(([key, x]) => ({
                key,
                ...x,
                label: this.translated(`attributes.${key}`, x.label),
            }));
        },
        listingAttributes() {
            return Object.entries(
                this.taxonomy.categories[this.listing.settings.category]
                    ?.attributes || {}
            ).map(([key, x]) => ({
                key,
                ...x,
                label: this.translated(`attributes.${key}`, x.label),
            }));
        },
        productColumns() {
            return ['productNumber', 'title', 'price', 'localState'].map(
                (property) => ({
                    property,
                    label: this.t(
                        property === 'title' ? 'productName' : property
                    ),
                    primary: property === 'productNumber',
                    allowResize: true,
                })
            );
        },
        productRepository() {
            return this.repositoryFactory.create('product');
        },
        mappingSourceOptions() {
            return ['static', 'customField', 'property'].map((value) => ({
                value,
                label: this.t(`mappingSources.${value}`),
            }));
        },
        productCustomFieldCriteria() {
            const criteria = new Shopware.Data.Criteria(1, 100);
            criteria.addFilter(
                Shopware.Data.Criteria.equals(
                    'customFieldSet.relations.entityName',
                    'product'
                )
            );
            return criteria;
        },
        planOptions() {
            return ['professional', 'advanced'];
        },
        listingKey() {
            return this.feedId && this.preview?.productId
                ? `${this.feedId}:${this.preview.productId}`
                : '';
        },
        canSaveListing() {
            return (
                !!this.listingKey &&
                this.listingLoadedKey === this.listingKey &&
                !this.listingLoading &&
                !this.busy &&
                this.acl.can('stpi_bazaraki.listings')
            );
        },
        jobActive() {
            return (
                !!this.job && ['queued', 'running'].includes(this.job.status)
            );
        },
        jobErrorMessage() {
            const code = this.job?.error;
            return typeof code === 'string' &&
                /^[a-z_]{1,100}$/.test(code) &&
                this.$te(`stpi-bazaraki.errors.${code}`)
                ? this.t(`errors.${code}`)
                : this.t('jobs.failedHelp');
        },
        selectedFeed() {
            return this.feeds.find((x) => x.id === this.feedId);
        },
    },
    watch: {
        feedId: {
            flush: 'sync',
            handler() {
                this.invalidateJobTracking();
                this.closePreview();
                ++this.productsRequest;
                this.products = [];
                this.total = 0;
                this.page = 1;
                this.bulkProductIds = [];
                this.report = null;
                this.validationFeedId = '';
                this.previewReviewedFeedId = '';
                this.generatedFeedId = '';
                this.feedUrl = '';
                this.showXmlPreview = false;
                this.newMapping();
                const source = this.feeds.find((row) => row.id === this.feedId);
                this.feed = source ? this.feedForm(source) : this.defaultFeed();
                this.resumeJob();
            },
        },
    },
    created() {
        this.load();
    },
    beforeUnmount() {
        this.jobDisposed = true;
        this.invalidateJobTracking();
    },
    methods: {
        invalidateJobTracking(stale = false) {
            if (
                stale &&
                this.job?.jobId &&
                !this.invalidatedJobIds.includes(this.job.jobId)
            )
                this.invalidatedJobIds.push(this.job.jobId);
            ++this.jobEpoch;
            if (this.jobPollTimer !== null)
                window.clearTimeout(this.jobPollTimer);
            this.jobPollTimer = null;
            this.job = null;
            this.jobLoading = false;
            this.jobSubmitting = false;
            this.jobPollError = false;
        },
        validJob(job, feedId) {
            return (
                job &&
                typeof job.jobId === 'string' &&
                job.jobId.length > 0 &&
                job.jobId.length <= 64 &&
                job.feedId === feedId &&
                ['validate', 'generate'].includes(job.kind) &&
                [
                    'queued',
                    'running',
                    'complete',
                    'failed',
                    'cancelled',
                ].includes(job.status)
            );
        },
        applyJob(job, feedId, epoch, activeOnly = false) {
            if (
                epoch !== this.jobEpoch ||
                feedId !== this.feedId ||
                !this.validJob(job, feedId)
            )
                return false;
            if (activeOnly && !['queued', 'running'].includes(job.status))
                return false;
            const keys = ['processed', 'valid', 'invalid', 'excluded'];
            const progress = keys.every(
                (key) =>
                    Number.isSafeInteger(job.progress?.[key]) &&
                    job.progress[key] >= 0
            )
                ? Object.fromEntries(
                      keys.map((key) => [key, job.progress[key]])
                  )
                : null;
            this.job = { ...job, progress };
            this.jobPollError = false;
            if (
                job.status === 'complete' &&
                job.result &&
                !this.invalidatedJobIds.includes(job.jobId)
            ) {
                this.report = job.result;
                if (
                    job.kind === 'validate' &&
                    Number.isSafeInteger(job.result.selected) &&
                    Number.isSafeInteger(job.result.valid) &&
                    Number.isSafeInteger(job.result.invalid)
                )
                    this.validationFeedId = feedId;
                if (
                    job.kind === 'generate' &&
                    typeof job.result.sha256 === 'string' &&
                    /^[a-f0-9]{64}$/.test(job.result.sha256)
                )
                    this.generatedFeedId = feedId;
            }
            return true;
        },
        scheduleJobPoll(epoch) {
            if (
                this.jobDisposed ||
                epoch !== this.jobEpoch ||
                !this.jobActive ||
                this.jobPollError
            )
                return;
            if (this.jobPollTimer !== null)
                window.clearTimeout(this.jobPollTimer);
            this.jobPollTimer = window.setTimeout(() => {
                this.jobPollTimer = null;
                this.refreshJob(true);
            }, 2000);
        },
        async resumeJob() {
            if (
                this.jobDisposed ||
                !this.feedId ||
                !this.acl.can('stpi_bazaraki.generate')
            )
                return;
            const feedId = this.feedId;
            const epoch = this.jobEpoch;
            this.jobLoading = true;
            try {
                const response = await this.api(`feed/${feedId}/job`);
                if (epoch !== this.jobEpoch || feedId !== this.feedId) return;
                const job = Object.hasOwn(response, 'job')
                    ? response.job
                    : response;
                if (
                    job === null ||
                    (this.validJob(job, feedId) &&
                        !['queued', 'running'].includes(job.status))
                ) {
                    this.job = null;
                    this.jobPollError = false;
                } else if (this.applyJob(job, feedId, epoch, true)) {
                    this.scheduleJobPoll(epoch);
                } else throw new Error('Invalid job response');
            } catch {
                if (epoch === this.jobEpoch && feedId === this.feedId)
                    this.jobPollError = true;
            } finally {
                if (epoch === this.jobEpoch && feedId === this.feedId)
                    this.jobLoading = false;
            }
        },
        async refreshJob(automatic = false) {
            if (
                this.jobDisposed ||
                !this.acl.can('stpi_bazaraki.generate') ||
                this.jobLoading
            )
                return;
            if (!this.job) {
                await this.resumeJob();
                return;
            }
            const feedId = this.feedId;
            const jobId = this.job.jobId;
            const kind = this.job.kind;
            const epoch = this.jobEpoch;
            if (this.jobPollTimer !== null)
                window.clearTimeout(this.jobPollTimer);
            this.jobPollTimer = null;
            this.jobLoading = true;
            try {
                const job = await this.api(`feed/${feedId}/job/${jobId}`);
                if (
                    epoch !== this.jobEpoch ||
                    feedId !== this.feedId ||
                    this.job?.jobId !== jobId
                )
                    return;
                if (
                    !this.validJob(job, feedId) ||
                    job.jobId !== jobId ||
                    job.kind !== kind
                )
                    throw new Error('Invalid job response');
                this.applyJob(job, feedId, epoch);
            } catch (error) {
                if (epoch === this.jobEpoch && feedId === this.feedId) {
                    this.jobPollError = true;
                    if (!automatic) this.error(error);
                }
            } finally {
                if (epoch === this.jobEpoch && feedId === this.feedId) {
                    this.jobLoading = false;
                    this.scheduleJobPoll(epoch);
                }
            }
        },
        async startJob(kind) {
            if (
                this.jobDisposed ||
                !this.feedId ||
                this.jobActive ||
                this.jobSubmitting ||
                !this.acl.can('stpi_bazaraki.generate')
            )
                return;
            const feedId = this.feedId;
            this.invalidateJobTracking();
            const epoch = this.jobEpoch;
            this.report = null;
            this.validationFeedId = '';
            this.generatedFeedId = '';
            this.jobSubmitting = true;
            try {
                const job = await this.api(
                    `feed/${feedId}/${kind}`,
                    {},
                    'post'
                );
                if (epoch !== this.jobEpoch || feedId !== this.feedId) return;
                if (
                    job.kind !== kind ||
                    !this.applyJob(job, feedId, epoch, true)
                )
                    throw new Error('Invalid job response');
                this.scheduleJobPoll(epoch);
            } catch (error) {
                if (epoch === this.jobEpoch && feedId === this.feedId)
                    this.error(error);
            } finally {
                if (epoch === this.jobEpoch && feedId === this.feedId)
                    this.jobSubmitting = false;
            }
        },
        async cancelJob() {
            if (
                this.jobDisposed ||
                !this.jobActive ||
                this.jobLoading ||
                this.job.cancelRequested ||
                !this.acl.can('stpi_bazaraki.generate')
            )
                return;
            const feedId = this.feedId;
            const jobId = this.job.jobId;
            const kind = this.job.kind;
            const epoch = this.jobEpoch;
            this.jobLoading = true;
            try {
                const job = await this.api(
                    `feed/${feedId}/job/${jobId}/cancel`,
                    {},
                    'post'
                );
                if (
                    epoch !== this.jobEpoch ||
                    feedId !== this.feedId ||
                    this.job?.jobId !== jobId
                )
                    return;
                if (
                    !this.validJob(job, feedId) ||
                    job.jobId !== jobId ||
                    job.kind !== kind
                )
                    throw new Error('Invalid job response');
                this.applyJob(job, feedId, epoch);
            } catch (error) {
                if (epoch === this.jobEpoch && feedId === this.feedId) {
                    const code = error?.response?.data?.errors?.[0]?.code;
                    this.jobPollError =
                        code !== 'STPI_BAZARAKI.job_commit_in_progress';
                    this.error(error);
                }
            } finally {
                if (epoch === this.jobEpoch && feedId === this.feedId) {
                    this.jobLoading = false;
                    this.scheduleJobPoll(epoch);
                }
            }
        },
        defaultFeed() {
            return {
                name: '',
                accountId: '',
                salesChannelId: null,
                languageId: null,
                productStreamId: null,
                enabled: false,
                settings: {
                    stockBuffer: 0,
                    locationId: '',
                    variantStrategy: 'representative',
                    removalLimitPercent: 10,
                    rules: [],
                    businessApproved: false,
                    imageReviewed: false,
                    ownershipConfirmed: false,
                    xmlContract: this.emptyXmlContract(),
                    xmlContractConfirmed: false,
                },
            };
        },
        emptyXmlContract() {
            return {
                version: '',
                source: '',
                root: '',
                item: '',
                fields: {
                    externalId: '',
                    category: '',
                    title: '',
                    description: '',
                    price: '',
                    district: '',
                },
                imagesContainer: '',
                image: '',
                attributesContainer: 'attrs',
            };
        },
        validXmlTag(value) {
            return (
                typeof value === 'string' &&
                /^[A-Za-z_][A-Za-z0-9_-]{0,63}$/.test(value)
            );
        },
        invalidateXmlContract() {
            this.feed.settings.xmlContractConfirmed = false;
            delete this.feed.settings.xmlContractConfirmedHash;
            this.showXmlPreview = false;
        },
        newFeed() {
            if (!this.acl.can('stpi_bazaraki.feeds')) return;
            this.feedId = '';
            this.feed = this.defaultFeed();
            this.tab = 'setup';
        },
        async openOnboardingStep() {
            const step = this.onboardingStep;
            if (step.right && !this.acl.can(`stpi_bazaraki.${step.right}`))
                return;
            if (['accounts', 'locations', 'feed'].includes(step.target)) {
                if (this.feedId) this.editFeed(this.feedId);
                this.tab = 'setup';
            } else this.tab = step.target;
            await this.$nextTick();
            this.$refs[`onboarding-${step.target}`]?.$el?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        },
        clone(value) {
            return value === undefined
                ? undefined
                : JSON.parse(JSON.stringify(value));
        },
        activePlan(plan) {
            return Shopware.InAppPurchase.isActive(
                'StPiBazarakiIntegration',
                plan
            );
        },
        translated(key, fallback) {
            return this.$te(`stpi-bazaraki.${key}`) ? this.t(key) : fallback;
        },
        categoryLabel(id) {
            return this.translated(
                `categories.${id}`,
                this.taxonomy.categories[id]?.label || id
            );
        },
        stateLabel(state) {
            return this.translated(`states.${state}`, state);
        },
        t(key) {
            return this.$tc(`stpi-bazaraki.${key}`);
        },
        client() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        async api(path, data = null, method = 'get') {
            const headers = {
                ...{
                    Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
                },
                'Content-Type': 'application/json',
            };
            const url = `_action/stpi-bazaraki/${path}`;
            const response =
                method === 'get'
                    ? await this.client().get(url, { headers })
                    : await this.client().post(url, data || {}, { headers });
            return response.data;
        },
        error(e) {
            const code =
                e?.response?.data?.errors?.[0]?.code?.replace(
                    'STPI_BAZARAKI.',
                    ''
                ) || 'request_failed';
            const key = `stpi-bazaraki.errors.${code.split(':')[0]}`;
            this.createNotificationError({
                title: this.t('error'),
                message: this.$te(key)
                    ? this.$tc(key)
                    : this.t('requestFailed'),
            });
        },
        async work(fn) {
            this.busy = true;
            try {
                await fn();
                return true;
            } catch (e) {
                this.error(e);
                return false;
            } finally {
                this.busy = false;
            }
        },
        async load() {
            this.invalidateJobTracking();
            const initialFeedId = this.feedId;
            this.validationFeedId = '';
            this.generatedFeedId = '';
            this.previewReviewedFeedId = '';
            await this.work(async () => {
                [this.state, this.taxonomy] = await Promise.all([
                    this.api('state'),
                    this.api('taxonomy'),
                ]);
                if (this.acl.can('stpi_bazaraki.configure')) {
                    const result = await Promise.all(
                        ['account', 'location', 'feed', 'mapping'].map((x) =>
                            this.api(`configuration/${x}?limit=100`)
                        )
                    );
                    [this.accounts, this.locations, this.feeds, this.mappings] =
                        result.map((x) => x.items);
                }
                if (!this.feedId && this.state.feeds.length)
                    this.feedId = this.state.feeds[0].id;
                if (this.acl.can('stpi_bazaraki.plans'))
                    this.plans = await this.api('plans');
            });
            if (this.feedId === initialFeedId) this.resumeJob();
        },
        async save(resource, data) {
            if (resource === 'override' && !this.canSaveListing) return;
            this.invalidateJobTracking(true);
            this.validationFeedId = '';
            this.generatedFeedId = '';
            const saved = await this.work(async () => {
                const payload = this.clone(data);
                if (resource === 'mapping') {
                    payload.feedId = this.feedId;
                    this.applyMappingValues(payload);
                }
                if (resource === 'override') payload.feedId = this.feedId;
                if (resource === 'feed') {
                    delete payload.settings.xmlContractConfirmedHash;
                    if (!payload.settings.rules?.length)
                        delete payload.settings.rules;
                    if (!payload.settings.locationId)
                        delete payload.settings.locationId;
                    const profile = payload.settings.xmlContract;
                    if (
                        profile &&
                        !profile.source &&
                        !profile.version &&
                        !profile.root &&
                        !profile.item &&
                        !profile.imagesContainer &&
                        !profile.image &&
                        this.xmlProfileFields.every(
                            (key) => !profile.fields[key]
                        )
                    ) {
                        delete payload.settings.xmlContract;
                        delete payload.settings.xmlContractConfirmed;
                        delete payload.settings.xmlContractConfirmedHash;
                    }
                    if (payload.settings.priceRule)
                        this.cleanPriceRule(payload.settings.priceRule);
                    for (const rule of payload.settings.rules || []) {
                        if (rule.priceRule) this.cleanPriceRule(rule.priceRule);
                        for (const key of [
                            'categoryId',
                            'locationId',
                            'titleTemplate',
                            'descriptionTemplate',
                        ])
                            if (!rule[key]) delete rule[key];
                    }
                }
                if (resource === 'override') {
                    if (!payload.settings.category)
                        delete payload.settings.category;
                    for (const key of [
                        'title',
                        'description',
                        'price',
                        'locationId',
                    ])
                        if (!payload.settings[key])
                            delete payload.settings[key];
                }
                const result = await this.api(resource, payload, 'post');
                data.id = result.id;
                if (resource === 'feed') this.feedId = result.id;
                this.createNotificationSuccess({
                    title: this.t('saved'),
                    message: this.t('localSaved'),
                });
            });
            if (resource === 'override' && !saved) {
                this.listingLoadedKey = '';
                this.listingLoadError = true;
            }
            await this.load();
        },
        newAccount() {
            this.account = { name: '', settings: {} };
        },
        editAccount(row) {
            this.account = Object.fromEntries(
                ['id', 'name', 'settings'].map((key) => [
                    key,
                    this.clone(row[key]),
                ])
            );
        },
        newLocation() {
            this.location = {
                name: '',
                accountId: '',
                district: '',
                settings: {},
            };
        },
        editLocation(row) {
            this.location = Object.fromEntries(
                ['id', 'name', 'accountId', 'district', 'settings'].map(
                    (key) => [key, this.clone(row[key])]
                )
            );
        },
        feedForm(source) {
            const form = Object.fromEntries(
                [
                    'id',
                    'name',
                    'accountId',
                    'salesChannelId',
                    'languageId',
                    'productStreamId',
                    'enabled',
                    'settings',
                ].map((key) => [key, this.clone(source[key])])
            );
            form.settings = {
                ...this.defaultFeed().settings,
                ...form.settings,
            };
            form.settings.rules = (form.settings.rules || []).map((rule) => ({
                ...rule,
            }));
            form.settings.xmlContract = {
                ...this.emptyXmlContract(),
                ...form.settings.xmlContract,
                fields: {
                    ...this.emptyXmlContract().fields,
                    ...form.settings.xmlContract?.fields,
                },
            };
            return form;
        },
        editFeed(id) {
            const source = this.feeds.find((row) => row.id === id);
            if (!source) return;
            this.feedId = id;
            this.feed = this.feedForm(source);
            this.tab = 'setup';
        },
        addRule() {
            if (
                !this.ruleEditorAllowed ||
                this.feed.settings.rules.length >= 200
            )
                return;
            this.feed.settings.rules.push({
                id: Shopware.Utils.createId(),
                priority: 0,
            });
        },
        removeRule(id) {
            if (!this.ruleEditorAllowed) return;
            this.feed.settings.rules = this.feed.settings.rules.filter(
                (row) => row.id !== id
            );
        },
        toggleRulePricing(rule, active) {
            if (
                !this.acl.can('stpi_bazaraki.prices') ||
                !this.plans?.features?.['advanced-pricing']
            )
                return;
            if (active)
                rule.priceRule = { percent: '0', fixed: '0', stepCents: 1 };
            else delete rule.priceRule;
        },
        async editMapping(row) {
            this.mapping = Object.fromEntries(
                [
                    'id',
                    'feedId',
                    'shopwareCategoryId',
                    'bazarakiCategory',
                    'attributes',
                ].map((key) => [key, this.clone(row[key])])
            );
            this.mapping.attributes = { ...this.mapping.attributes };
            this.mappingValueRows = {};
            this.mappingCustomFieldIds = {};
            const mapping = this.mapping;
            for (const [key, source] of Object.entries(mapping.attributes)) {
                this.mappingValueRows[key] = Object.entries(
                    source.values || {}
                ).map(([sourceValue, target]) => ({
                    id: ++this.mappingRowId,
                    source: sourceValue,
                    target,
                }));
            }
            await this.work(async () => {
                const names = Object.values(mapping.attributes)
                    .filter((source) => source.source === 'customField')
                    .map((source) => source.field);
                if (!names.length) return;
                const criteria = new Shopware.Data.Criteria(1, 100);
                criteria.addFilter(
                    Shopware.Data.Criteria.equalsAny('name', names)
                );
                const fields = await this.repositoryFactory
                    .create('custom_field')
                    .search(criteria, Shopware.Context.api);
                if (mapping !== this.mapping) return;
                for (const [key, source] of Object.entries(
                    mapping.attributes
                )) {
                    if (source.source === 'customField')
                        this.mappingCustomFieldIds[key] =
                            fields.find((field) => field.name === source.field)
                                ?.id || null;
                }
            });
        },
        newMapping() {
            this.mapping = {
                feedId: this.feedId,
                shopwareCategoryId: null,
                bazarakiCategory: '',
                attributes: {},
            };
            this.mappingValueRows = {};
            this.mappingCustomFieldIds = {};
        },
        attributeOptions(field) {
            return Object.entries(field.values || {}).map(([value, label]) => ({
                value,
                label: this.translated(`values.${field.key}.${value}`, label),
            }));
        },
        changeCategory() {
            this.mapping.attributes = {};
            this.mappingValueRows = {};
            this.mappingCustomFieldIds = {};
        },
        setAttribute(key, value) {
            this.mapping.attributes[key] = {
                source: 'static',
                value: value || '',
            };
        },
        setMappingSource(key, source) {
            if ((this.mapping.attributes[key]?.source || 'static') === source)
                return;
            this.mapping.attributes[key] =
                source === 'static'
                    ? { source, value: '' }
                    : { source, field: '' };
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
                const field = await this.repositoryFactory
                    .create('custom_field')
                    .get(id, Shopware.Context.api);
                if (
                    mapping === this.mapping &&
                    this.mappingCustomFieldIds[key] === id
                )
                    this.setMappingField(key, field.name);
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
            criteria.addFilter(
                Shopware.Data.Criteria.equals(
                    'groupId',
                    this.mapping.attributes[key]?.field ||
                        '00000000000000000000000000000000'
                )
            );
            return criteria;
        },
        addMappingValue(key) {
            this.mappingValueRows[key] ||= [];
            if (this.mappingValueRows[key].length < 500)
                this.mappingValueRows[key].push({
                    id: ++this.mappingRowId,
                    source: '',
                    target: '',
                });
        },
        removeMappingValue(key, id) {
            this.mappingValueRows[key] = (
                this.mappingValueRows[key] || []
            ).filter((row) => row.id !== id);
        },
        applyMappingValues(payload) {
            for (const [key, source] of Object.entries(payload.attributes)) {
                if (source.source === 'static') continue;
                const rows = this.mappingValueRows[key];
                if (!rows) continue;
                if (!rows.length) {
                    delete source.values;
                    continue;
                }
                const values = Object.create(null);
                const allowed =
                    this.taxonomy.categories[payload.bazarakiCategory]
                        ?.attributes[key]?.values;
                for (const row of rows) {
                    if (
                        !row.source ||
                        !row.target ||
                        row.source.length > 255 ||
                        row.target.length > 255 ||
                        Object.hasOwn(values, row.source) ||
                        (allowed && !Object.hasOwn(allowed, row.target))
                    ) {
                        throw {
                            response: {
                                data: {
                                    errors: [
                                        {
                                            code: 'STPI_BAZARAKI.invalid_value_mapping',
                                        },
                                    ],
                                },
                            },
                        };
                    }
                    values[row.source] = row.target;
                }
                source.values = values;
            }
        },
        async updateProductSelection(settings) {
            if (
                !this.feedId ||
                !this.acl.can('stpi_bazaraki.listings') ||
                !this.bulkProductIds.length ||
                this.bulkProductIds.length > 100
            )
                return;
            this.invalidateJobTracking(true);
            this.validationFeedId = '';
            this.generatedFeedId = '';
            this.previewReviewedFeedId = '';
            await this.work(async () => {
                const result = await this.api(
                    `feed/${this.feedId}/selection`,
                    { productIds: [...this.bulkProductIds], settings },
                    'post'
                );
                this.createNotificationSuccess({
                    title: this.t('saved'),
                    message: `${result.updated} ${this.t('bulkUpdated')}`,
                });
                this.bulkProductIds = [];
            });
            await this.loadProducts();
            this.resumeJob();
        },
        async loadProducts() {
            if (!this.feedId) return;
            const feedId = this.feedId;
            const request = ++this.productsRequest;
            await this.work(async () => {
                const data = await this.api(
                    `feed/${feedId}/products?page=${this.page}&limit=25&search=${encodeURIComponent(this.search)}`
                );
                if (feedId !== this.feedId || request !== this.productsRequest)
                    return;
                this.products = data.items;
                this.total = data.total;
            });
        },
        async validate() {
            await this.startJob('validate');
        },
        async generate() {
            if (!this.canGenerateFeed) return;
            await this.startJob('generate');
        },
        async token() {
            if (!this.feedId || this.feed.id !== this.feedId) return;
            const feedId = this.feedId;
            await this.work(async () => {
                const data = await this.api(`feed/${feedId}/token`, {}, 'post');
                if (feedId !== this.feedId) return;
                this.feedUrl = `${window.location.origin}${Shopware.Context.api.basePath || ''}/stpi-bazaraki/feed/${feedId}/${data.token}.xml`;
            });
        },
        closePreview() {
            ++this.listingRequest;
            this.preview = null;
            this.listingLoadedKey = '';
            this.listingLoading = false;
            this.listingLoadError = false;
            this.listing = {
                feedId: '',
                productId: null,
                settings: {
                    enabled: false,
                    representative: false,
                    sold: false,
                    category: '',
                    attributes: {},
                },
            };
        },
        async inspect(row) {
            row = row?.item || row;
            if (!row?.productId || !this.feedId) return;
            const feedId = this.feedId;
            const request = ++this.listingRequest;
            this.preview = row;
            this.previewReviewedFeedId = feedId;
            this.listingLoadedKey = '';
            this.listingLoadError = false;
            this.listing = {
                feedId,
                productId: row.productId,
                settings: {
                    enabled: false,
                    representative: false,
                    sold: false,
                    category: '',
                    attributes: {},
                },
            };
            if (!this.acl.can('stpi_bazaraki.configure')) return;
            this.listingLoading = true;
            try {
                const saved = await this.api(
                    `feed/${feedId}/override/${row.productId}`
                );
                if (
                    request !== this.listingRequest ||
                    `${feedId}:${row.productId}` !== this.listingKey
                )
                    return;
                this.listing = saved.id
                    ? {
                          id: saved.id,
                          feedId,
                          productId: row.productId,
                          settings: {
                              attributes: {},
                              ...this.clone(saved.settings),
                          },
                      }
                    : {
                          feedId,
                          productId: row.productId,
                          settings: {
                              enabled: true,
                              representative: false,
                              sold: false,
                              category: row.category || '',
                              attributes: { ...row.attributes },
                          },
                      };
                this.listing.settings.attributes = {
                    ...this.listing.settings.attributes,
                };
                this.listingLoadedKey = `${feedId}:${row.productId}`;
            } catch (error) {
                if (request === this.listingRequest) {
                    this.listingLoadError = true;
                    this.error(error);
                }
            } finally {
                if (request === this.listingRequest)
                    this.listingLoading = false;
            }
        },
        async exportReport() {
            if (!this.feedId) return;
            await this.work(async () => {
                const response = await this.client().get(
                    `_action/stpi-bazaraki/feed/${this.feedId}/report`,
                    {
                        headers: {
                            Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
                        },
                        responseType: 'blob',
                    }
                );
                const url = URL.createObjectURL(
                    new Blob([response.data], { type: 'text/csv' })
                );
                const anchor = document.createElement('a');
                anchor.href = url;
                anchor.download = 'bazaraki-local-report.csv';
                anchor.click();
                URL.revokeObjectURL(url);
            });
        },
        cleanPriceRule(rule) {
            for (const key of this.advancedPriceFields)
                if (rule[key] === '' || rule[key] === null) delete rule[key];
            return rule;
        },
        togglePricing(active) {
            if (active)
                this.feed.settings.priceRule = {
                    percent: '0',
                    fixed: '0',
                    stepCents: 1,
                };
            else delete this.feed.settings.priceRule;
        },
        async optimizeMedia() {
            if (!this.mediaId) return;
            await this.work(async () => {
                this.mediaResult = await this.api(
                    `media/${this.mediaId}/optimize`,
                    {},
                    'post'
                );
            });
        },
        async calculateCosts() {
            await this.work(async () => {
                this.costResult = await this.api(
                    'profitability',
                    this.costScenario,
                    'post'
                );
            });
        },
        async pricePreview() {
            await this.work(async () => {
                const data = await this.api(
                    'price-preview',
                    {
                        base: this.priceBase,
                        rule: {
                            percent: this.pricePercent,
                            fixed: this.priceFixed,
                            stepCents: this.priceRounding,
                            ...this.cleanPriceRule({ ...this.priceAdvanced }),
                        },
                    },
                    'post'
                );
                this.priceResult = data.price;
            });
        },
        async templatePreview() {
            await this.work(async () => {
                const data = await this.api(
                    'template-preview',
                    {
                        template: this.titleTemplate,
                        variables: {
                            name: this.templateName,
                            manufacturer: this.templateManufacturer,
                            productNumber: this.templateProductNumber,
                            description: this.templateDescription,
                        },
                    },
                    'post'
                );
                this.templateResult = data.text;
            });
        },
        purchase(identifier) {
            if (
                !this.acl.can('stpi_bazaraki.purchase') ||
                !this.plans?.checkoutCatalogRegistered ||
                Shopware.InAppPurchase.isActive(
                    'StPiBazarakiIntegration',
                    identifier
                )
            )
                return;
            Shopware.Store.get('inAppPurchaseCheckout').request(
                { identifier },
                'StPiBazarakiIntegration'
            );
        },
        async refreshLicense() {
            if (!this.plans?.nativeRefreshAvailable) return;
            await this.work(async () => {
                await this.client().post(
                    '_action/in-app-purchases/refresh',
                    {},
                    {
                        headers: {
                            Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
                        },
                    }
                );
                this.plans = await this.api('plans');
            });
        },
    },
});
