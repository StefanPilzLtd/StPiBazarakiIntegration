import './product';
import './page';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import elGR from './snippet/el-GR.json';
const rights = ['viewer', 'configure', 'accounts', 'locations', 'feeds', 'mapping', 'listings', 'generate', 'secrets', 'plans', 'purchase', 'prices', 'templates', 'media', 'analytics', 'export'];
Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions', parent: 'catalogues', key: 'stpi_bazaraki',
    roles: Object.fromEntries(rights.map((right) => [right, { privileges: [`stpi_bazaraki.${right}`, ...({ configure: ['sales_channel:read', 'language:read', 'product_stream:read', 'category:read', 'product:read'], mapping: ['category:read'], listings: ['product:read'], media: ['media:read', 'media:create', 'media:update'] }[right] || [])], dependencies: right === 'viewer' ? [] : ['stpi_bazaraki.viewer'] }])),
});
Shopware.Module.register('stpi-bazaraki', {
    type: 'plugin', name: 'StPiBazarakiIntegration', title: 'stpi-bazaraki.title',
    description: 'stpi-bazaraki.description', color: '#087e8b', icon: 'regular-map-marker',
    snippets: { 'de-DE': deDE, 'en-GB': enGB, 'el-GR': elGR },
    routes: { index: { component: 'stpi-bazaraki-page', path: 'index', meta: { privilege: 'stpi_bazaraki.viewer' } } },
    routeMiddleware(next, route) {
        if (route.name === 'sw.product.detail' && !route.children.some((child) => child.name === 'sw.product.detail.stpiBazaraki')) {
            route.children.push({ name: 'sw.product.detail.stpiBazaraki', path: 'stpi-bazaraki', component: 'stpi-bazaraki-product', meta: { parentPath: 'sw.product.index', privilege: 'stpi_bazaraki.viewer' } });
        }
        next(route);
    },
    navigation: [{ id: 'stpi-bazaraki', label: 'stpi-bazaraki.title', color: '#087e8b', path: 'stpi.bazaraki.index', parent: 'sw-catalogue', position: 95, privilege: 'stpi_bazaraki.viewer' }],
});
