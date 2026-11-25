import './product';
import './page';
const rights = [
    'viewer',
    'configure',
    'accounts',
    'locations',
    'feeds',
    'mapping',
    'listings',
    'generate',
    'secrets',
    'plans',
    'purchase',
    'prices',
    'templates',
    'media',
    'analytics',
    'export',
];
const configurationRights = [
    'accounts',
    'locations',
    'feeds',
    'mapping',
    'listings',
    'secrets',
    'prices',
    'templates',
];
const planRights = ['purchase', 'prices', 'templates', 'media', 'analytics'];
const entityReads = {
    configure: [
        'sales_channel:read',
        'language:read',
        'product_stream:read',
        'category:read',
        'product:read',
        'custom_field:read',
        'custom_field_set:read',
        'custom_field_set_relation:read',
        'property_group:read',
        'property_group_option:read',
    ],
    listings: ['product:read'],
    media: ['media:read', 'media:create', 'media:update'],
};
Shopware.Service('privileges').addPrivilegeMappingEntry({
    // Custom action names need the native additional-permissions switches. The
    // standard permission grid only renders viewer/editor/creator/deleter.
    category: 'additional_permissions',
    parent: 'catalogues',
    key: 'stpi_bazaraki',
    roles: Object.fromEntries(
        rights.map((right) => [
            right,
            {
                privileges: [
                    `stpi_bazaraki.${right}`,
                    ...(entityReads[right] || []),
                ],
                dependencies: [
                    ...(right === 'viewer' ? [] : ['stpi_bazaraki.viewer']),
                    ...(configurationRights.includes(right)
                        ? ['stpi_bazaraki.configure']
                        : []),
                    ...(planRights.includes(right)
                        ? ['stpi_bazaraki.plans']
                        : []),
                ],
            },
        ])
    ),
});
Shopware.Module.register('stpi-bazaraki', {
    type: 'plugin',
    name: 'StPiBazarakiIntegration',
    title: 'stpi-bazaraki.title',
    description: 'stpi-bazaraki.description',
    color: '#087e8b',
    icon: 'regular-map-marker',
    routes: {
        index: {
            component: 'stpi-bazaraki-page',
            path: 'index',
            meta: { privilege: 'stpi_bazaraki.viewer' },
        },
    },
    routeMiddleware(next, route) {
        if (
            route.name === 'sw.product.detail' &&
            !route.children.some(
                (child) => child.name === 'sw.product.detail.stpiBazaraki'
            )
        ) {
            route.children.push({
                name: 'sw.product.detail.stpiBazaraki',
                path: 'stpi-bazaraki',
                component: 'stpi-bazaraki-product',
                meta: {
                    parentPath: 'sw.product.index',
                    privilege: 'stpi_bazaraki.viewer',
                },
            });
        }
        next(route);
    },
    navigation: [
        {
            id: 'stpi-bazaraki',
            label: 'stpi-bazaraki.title',
            color: '#087e8b',
            path: 'stpi.bazaraki.index',
            parent: 'sw-catalogue',
            position: 95,
            privilege: 'stpi_bazaraki.viewer',
        },
    ],
});
