import detailTab from './tab.html.twig';
import template from './product.html.twig';
Shopware.Component.override('sw-product-detail', {
    template: detailTab,
    computed: {
        productDetailTabs() {
            const tabs = this.$super('productDetailTabs');
            if (this.acl.can('stpi_bazaraki.viewer'))
                tabs.push({
                    name: 'sw.product.detail.stpiBazaraki',
                    label: this.$tc('stpi-bazaraki.title'),
                    onClick: () =>
                        this.$router.push({
                            name: 'sw.product.detail.stpiBazaraki',
                            params: { id: this.$route.params.id },
                        }),
                });
            return tabs;
        },
    },
});
Shopware.Component.register('stpi-bazaraki-product', {
    template,
    inject: ['acl'],
    mixins: [Shopware.Mixin.getByName('notification')],
    data() {
        return {
            feeds: [],
            feedId: '',
            taxonomy: { categories: {} },
            savedId: null,
            busy: false,
            saving: false,
            loadedKey: '',
            loadRequest: 0,
            loadError: false,
            settings: {
                enabled: false,
                representative: false,
                sold: false,
                category: '',
                attributes: {},
            },
        };
    },
    computed: {
        editorKey() {
            return this.feedId && this.$route.params.id
                ? `${this.feedId}:${this.$route.params.id}`
                : '';
        },
        canEdit() {
            return (
                !!this.editorKey &&
                this.loadedKey === this.editorKey &&
                !this.busy &&
                !this.saving &&
                this.acl.can('stpi_bazaraki.listings')
            );
        },
        categories() {
            return Object.entries(this.taxonomy.categories).map(
                ([value, row]) => ({
                    value,
                    label: this.translated(`categories.${value}`, row.label),
                })
            );
        },
        attributes() {
            return Object.entries(
                this.taxonomy.categories[this.settings.category]?.attributes ||
                    {}
            ).map(([key, row]) => ({
                key,
                ...row,
                label: this.translated(`attributes.${key}`, row.label),
            }));
        },
    },
    watch: {
        feedId: {
            flush: 'sync',
            handler() {
                this.load();
            },
        },
        '$route.params.id': {
            flush: 'sync',
            handler() {
                this.load();
            },
        },
    },
    async created() {
        try {
            const [state, taxonomy] = await Promise.all([
                this.api('state'),
                this.api('taxonomy'),
            ]);
            this.feeds = state.feeds.map((x) => ({
                value: x.id,
                label: x.name,
            }));
            this.taxonomy = taxonomy;
        } catch {
            this.createNotificationError({
                title: this.t('error'),
                message: this.t('requestFailed'),
            });
        }
    },
    methods: {
        translated(key, fallback) {
            return this.$te(`stpi-bazaraki.${key}`) ? this.t(key) : fallback;
        },
        t(key) {
            return this.$tc(`stpi-bazaraki.${key}`);
        },
        options(field) {
            return Object.entries(field.values || {}).map(([value, label]) => ({
                value,
                label: this.translated(`values.${field.key}.${value}`, label),
            }));
        },
        async api(path, data) {
            const client = Shopware.Application.getContainer('init').httpClient;
            const headers = {
                Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
            };
            const response = data
                ? await client.post(`_action/stpi-bazaraki/${path}`, data, {
                      headers,
                  })
                : await client.get(`_action/stpi-bazaraki/${path}`, {
                      headers,
                  });
            return response.data;
        },
        async load() {
            const request = ++this.loadRequest;
            const key = this.editorKey;
            const feedId = this.feedId;
            const productId = this.$route.params.id;
            this.loadedKey = '';
            this.savedId = null;
            this.loadError = false;
            this.settings = {
                enabled: false,
                representative: false,
                sold: false,
                category: '',
                attributes: {},
            };
            this.busy = false;
            if (!key || !this.acl.can('stpi_bazaraki.configure')) return;
            this.busy = true;
            try {
                const data = await this.api(
                    `feed/${feedId}/override/${productId}`
                );
                if (request !== this.loadRequest || key !== this.editorKey)
                    return;
                this.savedId = data.id || null;
                this.settings = {
                    enabled: false,
                    representative: false,
                    sold: false,
                    category: '',
                    attributes: {},
                    ...data.settings,
                };
                this.loadedKey = key;
            } catch {
                if (request === this.loadRequest) {
                    this.loadError = true;
                    this.createNotificationError({
                        title: this.t('error'),
                        message: this.t('editorLoadError'),
                    });
                }
            } finally {
                if (request === this.loadRequest) this.busy = false;
            }
        },
        async save() {
            if (!this.canEdit) return;
            const key = this.editorKey;
            const request = this.loadRequest;
            const settings = JSON.parse(JSON.stringify(this.settings));
            if (!settings.category) delete settings.category;
            const payload = {
                feedId: this.feedId,
                productId: this.$route.params.id,
                settings,
            };
            if (this.savedId) payload.id = this.savedId;
            this.saving = true;
            try {
                const data = await this.api('override', payload);
                if (key === this.editorKey && request === this.loadRequest)
                    this.savedId = data.id;
                this.createNotificationSuccess({
                    title: this.t('saved'),
                    message: this.t('localSaved'),
                });
            } catch {
                if (key === this.editorKey && request === this.loadRequest) {
                    this.loadedKey = '';
                    this.savedId = null;
                    this.loadError = true;
                }
                this.createNotificationError({
                    title: this.t('error'),
                    message: this.t('requestFailed'),
                });
            } finally {
                this.saving = false;
            }
        },
    },
});
