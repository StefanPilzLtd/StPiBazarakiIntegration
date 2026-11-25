<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver, PurchaseProvider};
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;

if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1') {
    exit(2);
}
$shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
chdir($shop);
$loader = require $shop.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
$kernel = KernelFactory::create('dev', true, $loader);
$kernel->boot();
$container = $kernel->getContainer();
$db = $container->get(Connection::class);
if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
    throw new RuntimeException('Dedicated synthetic bazaraki database required');
}
$context = Context::createDefaultContext();
$api = $container->get(AdminController::class);
$property = static fn (object $object, string $name): mixed => (new ReflectionProperty($object, $name))->getValue($object);
$config = $property($api, 'config');
$catalog = $property($api, 'products');
$fixture = json_decode((string)file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
$feed = clone $config->feed($fixture['feedId'], $context);
$feed->setProductStreamId(null);
$settings = ['locationId' => $fixture['locationId'], 'stockBuffer' => 0, 'variantStrategy' => 'representative'];
$feed->setSettings($settings);
$results = [];
$check = static function (bool $condition, string $name) use (&$results): void {
    $results[] = ['name' => $name, 'passed' => $condition];
    if (!$condition) {
        throw new RuntimeException($name);
    }
};
$expect = static function (string $code, callable $run) use ($check): void {
    try {
        $run();
        throw new RuntimeException('Expected '.$code);
    } catch (IntegrationException $error) {
        $check($error->errorCode === $code, $code.' rejected');
    }
};
$tables = ['product', 'product_media', 'media', 'category', 'property_group', 'property_group_option', 'product_manufacturer', 'stpi_bz_feed', 'stpi_bz_mapping', 'stpi_bz_listing_override'];
$counts = static fn (): array => array_combine($tables, array_map(static fn (string $table): int => (int)$db->fetchOne('SELECT COUNT(*) FROM `'.$table.'`'), $tables));
$before = $counts();
$db->beginTransaction();
$failure = null;
try {
    $parent = Uuid::randomHex();
    $blue = Uuid::randomHex();
    $red = Uuid::randomHex();
    $category = Uuid::randomHex();
    $manufacturer = Uuid::randomHex();
    $media = Uuid::randomHex();
    $relation = Uuid::randomHex();
    $group = Uuid::randomHex();
    $blueOption = Uuid::randomHex();
    $redOption = Uuid::randomHex();
    $tax = $db->fetchOne('SELECT LOWER(HEX(id)) FROM tax ORDER BY tax_rate DESC LIMIT 1');
    $currency = $db->fetchOne("SELECT LOWER(HEX(id)) FROM currency WHERE iso_code='EUR'");
    $container->get('category.repository')->create([['id' => $category, 'name' => 'Synthetic inherited laptops', 'active' => true]], $context);
    $container->get('product_manufacturer.repository')->create([['id' => $manufacturer, 'name' => 'Synthetic manufacturer']], $context);
    $container->get('property_group.repository')->create([['id' => $group, 'name' => 'Synthetic colour', 'displayType' => 'text', 'sortingType' => 'alphanumeric', 'options' => [['id' => $blueOption, 'name' => 'Blue'], ['id' => $redOption, 'name' => 'Red']]]], $context);
    // Native media metadata tests association inheritance; it makes no assertion
    // that an external platform fetched an image or that this metadata is a file.
    $container->get('media.repository')->create([['id' => $media, 'fileName' => 'bazaraki-native-variant-'.substr($parent, -12), 'fileExtension' => 'png', 'mimeType' => 'image/png', 'private' => false]], $context);
    $container->get('product.repository')->create([[
        'id' => $parent, 'productNumber' => 'BZ-NATIVE-P-'.substr($parent, -12), 'name' => 'Synthetic family laptop', 'description' => '<p>Inherited factual description &amp; details.</p>',
        'active' => true, 'stock' => 999, 'taxId' => $tax, 'manufacturerId' => $manufacturer, 'ean' => '4006381333931', 'manufacturerNumber' => 'SYNTHETIC-MPN',
        'price' => [['currencyId' => $currency, 'net' => 84.03, 'gross' => 100, 'linked' => true]], 'categories' => [['id' => $category]],
        'visibilities' => [['salesChannelId' => $feed->getSalesChannelId(), 'visibility' => 30]],
        'media' => [['id' => $relation, 'mediaId' => $media, 'position' => 1]], 'coverId' => $relation,
        'children' => [
            ['id' => $blue, 'productNumber' => 'BZ-NATIVE-B-'.substr($blue, -12), 'stock' => 3, 'options' => [['id' => $blueOption]]],
            ['id' => $red, 'productNumber' => 'BZ-NATIVE-R-'.substr($red, -12), 'stock' => 7, 'options' => [['id' => $redOption]]],
        ],
    ]], $context);
    $config->repository('mapping')->create([['id' => Uuid::randomHex(), 'feedId' => $feed->getId(), 'shopwareCategoryId' => $category, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '2']]]], $context);
    $overrideId = Uuid::randomHex();
    $config->repository('override')->create([['id' => $overrideId, 'feedId' => $feed->getId(), 'productId' => $blue, 'settings' => ['enabled' => true]]], $context);
    $one = static fn (string $id, ?ProductCatalog $source = null): array => ($source ?? $catalog)->page($feed, $context, 1, 25, '', [$id])['items'][0];
    $row = $one($blue);
    $check(in_array('representative_variant_required', $row['errors'], true), 'a real child requires explicit merchant representative selection');
    $check($row['title'] === 'Synthetic family laptop', 'child inherits native translated name');
    $check($row['description'] === 'Inherited factual description & details.', 'child inherits and sanitizes native translated description');
    $check($row['category'] === '263' && $row['attributes']['condition'] === '2', 'child inherits category IDs for native mapping');
    $check($row['price'] === '100.00', 'child inherits actual native gross calculated price');
    $check(count($row['images']) === 1, 'child inherits native cover and media association without duplicates');
    $check($row['physicalItemId'] === $parent, 'representative identity is actual native family UUID');
    $externalId = $row['externalId'];
    $config->repository('override')->update([['id' => $overrideId, 'settings' => ['enabled' => true, 'representative' => true]]], $context);
    $row = $one($blue);
    $check(!in_array('representative_variant_required', $row['errors'], true) && !in_array('product_unavailable', $row['errors'], true), 'actual native representative with inherited fields passes representative and availability checks');
    $check($row['externalId'] === $externalId && $row['remoteState'] === null, 'representative choice keeps external identity and makes no remote success claim');
    $parentRow = $one($parent);
    $check(in_array('representative_variant_required', $parentRow['errors'], true), 'actual family parent remains invalid as a standalone physical item');
    $redRow = $one($red);
    $check($redRow['physicalItemId'] === $parent && $redRow['externalId'] === $externalId, 'native siblings share physical identity and cannot become duplicate independent advertisements');
    $container->get('product.repository')->update([['id' => $blue, 'stock' => 0]], $context);
    $check($one($blue)['localState'] === 'unavailable', 'zero physical child stock is unavailable despite positive parent stock');
    $container->get('product.repository')->update([['id' => $blue, 'stock' => 5, 'minPurchase' => 3]], $context);
    $feed->setSettings([...$settings, 'stockBuffer' => 3]);
    $check($one($blue)['localState'] === 'unavailable', 'minimum purchase and security buffer apply to child physical stock');
    $feed->setSettings([...$settings, 'stockBuffer' => 2]);
    $check(!in_array('product_unavailable', $one($blue)['errors'], true), 'exact child stock minus buffer equal to minimum purchase is available');
    $container->get('product.repository')->update([['id' => $parent, 'active' => false]], $context);
    $check($one($blue)['localState'] === 'unavailable', 'native inactive parent propagates to inheriting representative');
    $container->get('product.repository')->update([['id' => $parent, 'active' => true], ['id' => $blue, 'description' => 'Explicit child factual description.', 'price' => [['currencyId' => $currency, 'net' => 100.84, 'gross' => 120, 'linked' => true]]]], $context);
    $feed->setSettings($settings);
    $row = $one($blue);
    $check($row['price'] === '120.00' && $row['description'] === 'Explicit child factual description.', 'explicit native child price and description replace inherited values');
    $nativePrice = $container->get('product.repository')->search(new Criteria([$blue]), $context)->first()->getPrice()->first()->getGross();
    // This provider is constructed only in this guarded test process. No global
    // service, HTTP binding, native IAP purchase, or distributable bypass is added.
    $purchases = new class () implements PurchaseProvider {
        public bool $active = true;
        public function active(string $identifier): bool
        {
            return $this->active && $identifier === 'professional';
        }
    };
    $guard = new FeatureAccessGuard(new EntitlementService($purchases, new FeatureDependencyResolver()));
    $licensedConfig = new ConfigurationService($property($config, 'repositories'), $db, $guard, $property($config, 'taxonomy'), $property($config, 'tokens'));
    $priced = new ProductCatalog($property($catalog, 'products'), $property($catalog, 'contexts'), $property($catalog, 'streams'), $licensedConfig, $property($catalog, 'availability'), $property($catalog, 'validator'), new PriceStrategy($guard), new TextTemplate($guard), $guard);
    $feed->setSettings([...$settings, 'priceRule' => ['fixed' => '100'], 'titleTemplate' => 'Feed {{ name }}', 'rules' => [
        ['id' => str_repeat('1', 32), 'priority' => 1000, 'locationId' => $fixture['locationId'], 'priceRule' => ['fixed' => '30'], 'descriptionTemplate' => 'Location {{ description }}'],
        ['id' => str_repeat('2', 32), 'priority' => -1000, 'categoryId' => $category, 'priceRule' => ['percent' => '10'], 'titleTemplate' => 'Category {{ name }}'],
        ['id' => str_repeat('3', 32), 'priority' => -1000, 'categoryId' => $category, 'locationId' => $fixture['locationId'], 'priceRule' => ['fixed' => '7.50']],
    ]]);
    $row = $one($blue, $priced);
    $check($row['price'] === '127.50', 'category plus location selects exactly one rule on actual child native gross price');
    $check($row['title'] === 'Category Synthetic family laptop' && $row['description'] === 'Location Explicit child factual description.', 'field-wise native category and location templates resolve independently');
    $config->repository('override')->update([['id' => $overrideId, 'settings' => ['enabled' => true, 'representative' => true, 'price' => '88.88', 'title' => 'Explicit product listing']]], $context);
    $row = $one($blue, $priced);
    $check($row['price'] === '88.88' && $row['title'] === 'Explicit product listing', 'saved per-product listing values have highest priority');
    $check($container->get('product.repository')->search(new Criteria([$blue]), $context)->first()->getPrice()->first()->getGross() === $nativePrice, 'listing rules leave actual native shop prices unchanged');
    // Merchant-provided test contract: configuration is usable only after exact
    // profile confirmation, without asserting that Bazaraki approved its tags.
    $profile = ['version' => 'synthetic-native-only', 'source' => 'urn:stpi:synthetic-native-only', 'root' => 'synthetic_items', 'item' => 'synthetic_item', 'fields' => ['externalId' => 'synthetic_id', 'category' => 'synthetic_category', 'title' => 'synthetic_title', 'description' => 'synthetic_description', 'price' => 'synthetic_price', 'district' => 'synthetic_district'], 'imagesContainer' => 'synthetic_images', 'image' => 'synthetic_image', 'attributesContainer' => 'synthetic_attributes'];
    $originalFeed = $config->feed($fixture['feedId'], $context);
    $payload = ['id' => $originalFeed->getId(), 'accountId' => $originalFeed->getAccountId(), 'name' => $originalFeed->getName(), 'salesChannelId' => $originalFeed->getSalesChannelId(), 'languageId' => $originalFeed->getLanguageId(), 'productStreamId' => null, 'enabled' => true];
    $profileSettings = [...$settings, 'xmlContract' => $profile, 'xmlContractConfirmed' => true];
    $expect('merchant_review_required', static fn () => $config->save('feed', [...$payload, 'settings' => $profileSettings], $context));
    $profileSettings = [...$profileSettings, 'businessApproved' => true, 'imageReviewed' => true, 'ownershipConfirmed' => true];
    $config->save('feed', [...$payload, 'settings' => $profileSettings], $context);
    $saved = $config->feed($fixture['feedId'], $context)->getSettings();
    $contract = \StPiBazarakiIntegration\Feed\FeedContract::fromSettings($saved);
    $check($contract->isComplete() && $saved['xmlContractConfirmedHash'] === $contract->fingerprint(), 'native feed save binds exact merchant profile to server-derived fingerprint');
    $check($contract->describe()['operatorVerified'] === false && $contract->describe()['provenance'] === 'merchant_provided', 'confirmed merchant profile never becomes official Bazaraki verification');
    $state = json_decode((string)$api->state($context)->getContent(), true, 512, JSON_THROW_ON_ERROR);
    $check($state['contracts'][$feed->getId()]['complete'] === true && $state['contractComplete'] === false, 'native state reports per-feed confirmation without global official contract claim');
    $config->save('feed', [...$payload, 'enabled' => false, 'settings' => [...$profileSettings, 'xmlContractConfirmed' => false]], $context);
    $saved = $config->feed($fixture['feedId'], $context)->getSettings();
    $check(!isset($saved['xmlContractConfirmedHash']) && !\StPiBazarakiIntegration\Feed\FeedContract::fromSettings($saved)->isComplete(), 'unconfirming a profile clears its server fingerprint');
    $purchases->active = false;
    $expect('entitlement_required', static fn () => $one($blue, $priced));
    $check($db->fetchOne('SELECT JSON_EXTRACT(settings, \'$.price\') FROM stpi_bz_listing_override WHERE id=UNHEX(:id)', ['id' => $overrideId]) === '"88.88"', 'downgrade retains merchant settings while blocking use');
} catch (Throwable $error) {
    $failure = $error;
} finally {
    $db->rollBack();
}
$check($counts() === $before, 'all fixture changes rolled back with native and plugin row counts restored');
$report = ['status' => $failure === null ? 'passed' : 'failed', 'assertions' => count($results), 'results' => $results, 'shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'), 'php' => PHP_VERSION, 'scope' => 'actual native DAL inheritance, physical stock and calculated gross prices; synthetic in-process IAP provider only for premium listing logic', 'officialIapTests' => false, 'remoteImportTests' => false];
$directory = dirname(__DIR__, 2).'/artifacts';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/variants-pricing.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);
$kernel->shutdown();
if ($failure !== null) {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL);
    exit(1);
}
echo json_encode(['status' => 'passed', 'assertions' => count($results)], JSON_THROW_ON_ERROR).PHP_EOL;
