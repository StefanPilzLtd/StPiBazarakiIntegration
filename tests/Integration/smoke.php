<?php

declare(strict_types=1);
// Run only in the dedicated synthetic development shop. Never run against merchant data.
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Core\IntegrationException;
use Symfony\Component\HttpFoundation\Request;

try {
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1') {
        fwrite(STDERR, "Dedicated test installation acknowledgement required.\n");
        exit(2);
    }
    $shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
    chdir($shop);
    $loader = require $shop.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
    $kernel = KernelFactory::create(environment:'dev', debug:true, classLoader:$loader);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Doctrine\DBAL\Connection::class);
    if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
        throw new RuntimeException('Refusing to run against a non-test database');
    }
    $api = $container->get(AdminController::class);
    $context = Context::createDefaultContext();
    $assertions = 0;
    $check = function (bool $condition, string $message) use (&$assertions): void {
        ++$assertions;
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };
    $decode = static fn ($response) => json_decode((string)$response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    $body = static fn (array $data) => Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    $jobs = $container->get(StPiBazarakiIntegration\Feed\FeedJobs::class);
    // Smoke scope invokes the real handler service directly. A separate queue test
    // verifies native transport delivery; this helper makes no transport claim.
    $validate = static function (string $feedId) use ($api, $jobs, $context, $decode, $check): array {
        $accepted = $api->validate($feedId, $context);
        $check($accepted->getStatusCode() === 202 && $accepted->headers->hasCacheControlDirective('no-store'), 'validation HTTP request accepts a non-cacheable background job');
        $ticket = $decode($accepted);
        $check(Uuid::isValid($ticket['jobId']) && $ticket['status'] === 'queued', 'validation acceptance exposes only a queued job ticket');
        $jobs->run($ticket['jobId']);
        $finished = $decode($api->job($feedId, $ticket['jobId'], $context));
        $check($finished['status'] === 'complete' && is_array($finished['result'] ?? null), 'real validation handler completes with a separately polled result');
        return $finished['result'];
    };
    $expect = function (string $code, callable $run) use ($check): void {
        try {
            $run();
            throw new RuntimeException('Expected '.$code);
        } catch (IntegrationException $e) {
            $check($e->errorCode === $code, 'Wrong error: '.$e->errorCode);
        }
    };
    // Clear only this plugin's synthetic configuration, on the explicitly isolated database.
    foreach (['stpi_bz_build','stpi_bz_listing_override','stpi_bz_mapping','stpi_bz_feed','stpi_bz_location','stpi_bz_account'] as $table) {
        $db->executeStatement('DELETE FROM `'.$table.'`');
    }
    $account = $decode($api->account($body(['name' => 'Synthetic integration test merchant','settings' => []]), $context))['id'];
    $check(Uuid::isValid($account), 'account UUID');
    $expect('entitlement_required', fn () => $api->account($body(['name' => 'Second account','settings' => []]), $context));
    $taxonomy = $decode($api->taxonomy());
    $district = (string)array_key_first($taxonomy['districts']);
    $location = $decode($api->location($body(['accountId' => $account,'name' => 'Synthetic location — no public advertisements','district' => $district,'settings' => []]), $context))['id'];
    $expect('invalid_district', fn () => $api->location($body(['accountId' => $account,'name' => 'Invalid','district' => '99999999','settings' => []]), $context));
    $channel = $db->fetchAssociative('SELECT LOWER(HEX(id)) id, LOWER(HEX(language_id)) languageId FROM sales_channel WHERE type_id = UNHEX(:type) LIMIT 1', ['type' => Shopware\Core\Defaults::SALES_CHANNEL_TYPE_STOREFRONT]);
    $check(is_array($channel), 'storefront sales channel exists');
    $feedData = ['accountId' => $account,'name' => 'Synthetic local validation feed','salesChannelId' => $channel['id'],'languageId' => $channel['languageId'],'productStreamId' => null,'enabled' => false,'settings' => ['locationId' => $location,'stockBuffer' => 0,'variantStrategy' => 'representative','removalLimitPercent' => 10]];
    $feed = $decode($api->feed($body($feedData), $context))['id'];
    $expect('official_xml_contract_missing', fn () => $api->feed($body([...$feedData,'id' => $feed,'enabled' => true]), $context));
    $expect('unknown_configuration_field', fn () => $api->feed($body([...$feedData,'tokenHash' => 'forged']), $context));
    $category = Uuid::randomHex();
    $container->get('category.repository')->create([['id' => $category,'name' => 'Bazaraki test laptops','active' => true]], $context);
    $mapping = $decode($api->mapping($body(['feedId' => $feed,'shopwareCategoryId' => $category,'bazarakiCategory' => '263','attributes' => ['condition' => ['source' => 'static','value' => '2']]]), $context))['id'];
    $expect('unsupported_category', fn () => $api->mapping($body(['feedId' => $feed,'shopwareCategoryId' => $category,'bazarakiCategory' => '99999999','attributes' => []]), $context));
    $tax = $db->fetchOne('SELECT LOWER(HEX(id)) FROM tax ORDER BY tax_rate DESC LIMIT 1');
    $currency = $db->fetchOne("SELECT LOWER(HEX(id)) FROM currency WHERE iso_code='EUR'");
    $product = Uuid::randomHex();
    $container->get('product.repository')->create([['id' => $product,'name' => 'Synthetic laptop','description' => 'Synthetic available laptop for local integration tests only.','productNumber' => 'BZ-TEST-'.substr($product, -12),'active' => true,'stock' => 5,'taxId' => $tax,'price' => [['currencyId' => $currency,'net' => 84.03,'gross' => 100,'linked' => true]],'categories' => [['id' => $category]],'visibilities' => [['salesChannelId' => $channel['id'],'visibility' => 30]]]], $context);
    $override = $decode($api->override($body(['feedId' => $feed,'productId' => $product,'settings' => ['enabled' => true]]), $context))['id'];
    $result = $decode($api->products($feed, Request::create('/?page=1&limit=25'), $context));
    $check($result['total'] === 1, 'explicit product selection total');
    $row = $result['items'][0];
    $check($row['productId'] === $product, 'correct selected product');
    $check($row['id'] === $product, 'native grid receives a stable unique row ID');
    $check($row['category'] === '263', 'category mapping');
    $check($row['attributes']['condition'] === '2', 'condition mapping');
    $check($row['price'] === '100.00', 'native gross sales channel price');
    $check($row['remoteState'] === null, 'no invented remote state');
    $check(in_array('missing_images', $row['errors'], true), 'missing images rejected');
    // Resolve mapping inputs from actual native product custom fields and property associations.
    $customFieldId = Uuid::randomHex();
    $customFieldName = 'bz_condition_'.substr($customFieldId, -12);
    $container->get('custom_field.repository')->create([['id' => $customFieldId, 'name' => $customFieldName, 'type' => 'text', 'config' => ['label' => ['en-GB' => 'Synthetic condition']]]], $context);
    $container->get('product.repository')->update([['id' => $product, 'customFields' => [$customFieldName => 'merchant-used']]], $context);
    $api->mapping($body(['id' => $mapping, 'feedId' => $feed, 'shopwareCategoryId' => $category, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'customField', 'field' => $customFieldName, 'values' => ['merchant-used' => '1']]]]), $context);
    $customFieldRow = $decode($api->products($feed, Request::create('/'), $context))['items'][0];
    $check($customFieldRow['attributes']['condition'] === '1', 'native product custom field maps through explicit taxonomy values');
    $api->mapping($body(['id' => $mapping, 'feedId' => $feed, 'shopwareCategoryId' => $category, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'customField', 'field' => $customFieldName, 'values' => ['other-value' => '2']]]]), $context);
    $unmatchedCustomFieldRow = $decode($api->products($feed, Request::create('/'), $context))['items'][0];
    $check(!isset($unmatchedCustomFieldRow['attributes']['condition']), 'unmapped custom field value is never exported as an invented taxonomy value');
    $group = Uuid::randomHex();
    $option = Uuid::randomHex();
    $secondOption = Uuid::randomHex();
    $container->get('property_group.repository')->create([['id' => $group, 'name' => 'Synthetic condition', 'displayType' => 'text', 'sortingType' => 'alphanumeric', 'options' => [['id' => $option, 'name' => 'Merchant new'], ['id' => $secondOption, 'name' => 'Merchant used']]]], $context);
    $container->get('product.repository')->update([['id' => $product, 'properties' => [['id' => $option]]]], $context);
    $api->mapping($body(['id' => $mapping, 'feedId' => $feed, 'shopwareCategoryId' => $category, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'property', 'field' => $group, 'values' => [$option => '2', $secondOption => '1']]]]), $context);
    $propertyRow = $decode($api->products($feed, Request::create('/'), $context))['items'][0];
    $check($propertyRow['attributes']['condition'] === '2', 'native product property option maps to taxonomy value');
    $container->get('product.repository')->update([['id' => $product, 'properties' => [['id' => $secondOption]]]], $context);
    $ambiguousPropertyRow = $decode($api->products($feed, Request::create('/'), $context))['items'][0];
    $check(in_array('ambiguous_property:condition', $ambiguousPropertyRow['errors'], true), 'multiple values in the configured property group require merchant resolution');
    // Restore the ordinary static fixture consumed by the browser suite.
    $api->mapping($body(['id' => $mapping, 'feedId' => $feed, 'shopwareCategoryId' => $category, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '2']]]), $context);
    $container->get('property_group.repository')->delete([['id' => $group]], $context);
    $container->get('product.repository')->update([['id' => $product, 'customFields' => [$customFieldName => null]]], $context);
    $container->get('custom_field.repository')->delete([['id' => $customFieldId]], $context);
    $report = $validate($feed);
    $check($report['selected'] === 1 && $report['invalid'] === 1, 'local validation counts');
    $first = $decode($api->token($feed, $context))['token'];
    $second = $decode($api->token($feed, $context))['token'];
    $hash = $db->fetchOne('SELECT token_hash FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $feed]);
    $check(!hash_equals($hash, hash('sha256', $first)) && hash_equals($hash, hash('sha256', $second)), 'token rotation revokes old token');
    $feeds = $decode($api->configurations('feed', Request::create('/?limit=25'), $context));
    $check(!isset($feeds['items'][0]['tokenHash']), 'stored token hash never serialized');
    $plans = $decode($api->plans());
    $check($plans['nativeRefreshAvailable'] === false, 'unconfirmed native Store refresh remains disabled in evaluation build');
    $check($plans['tier'] === 'basic', 'real core defaults to Basic without purchases');
    $check($plans['features']['lead-management'] === false, 'unverified lead interface disabled');
    $expect('entitlement_required', fn () => $api->pricePreview($body(['base' => '100','rule' => ['percent' => '10']])));
    $expect('entitlement_required', fn () => $api->templatePreview($body(['template' => '{{ name }}','variables' => ['name' => 'Laptop']])));
    $expect('entitlement_required', fn () => $api->override($body(['feedId' => $feed,'productId' => $product,'settings' => ['enabled' => true,'price' => '99']]), $context));
    // Direct DAL writes from USER_SCOPE must not bypass controlled configuration/IAP routes.
    $blocked = false;
    try {
        $context->scope(Context::USER_SCOPE, fn (Context $user) => $container->get('stpi_bz_feed.repository')->create([['id' => Uuid::randomHex(),...$feedData]], $user));
    } catch (Throwable) {
        $blocked = true;
    }$check($blocked, 'direct DAL write bypass blocked');
    $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_feed') === 1, 'bypass did not persist feed');
    $container->get('product.repository')->update([['id' => $product,'stock' => 0]], $context);
    $rows = $decode($api->products($feed, Request::create('/'), $context));
    $check(in_array('product_unavailable', $rows['items'][0]['errors'], true), 'stock change invalidates listing');
    $container->get('product.repository')->update([['id' => $product,'stock' => 5]], $context);
    $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_build') > 0, 'validation report persisted');
    $container->get('product.repository')->update([['id' => $product, 'price' => [['currencyId' => $currency, 'net' => 92.44, 'gross' => 110, 'linked' => true]]]], $context);
    $check($decode($api->products($feed, Request::create('/'), $context))['items'][0]['price'] === '110.00', 'price update uses native calculated price');
    $api->override($body(['id' => $override, 'feedId' => $feed, 'productId' => $product, 'settings' => ['enabled' => true, 'sold' => true]]), $context);
    $check($decode($api->products($feed, Request::create('/'), $context))['items'][0]['localState'] === 'sold', 'sold physical item is explicitly excluded');
    $soldReport = $validate($feed);
    $check($soldReport['excluded'] === 1 && $soldReport['invalid'] === 0, 'sold removal is distinct from invalid data');
    $api->override($body(['id' => $override, 'feedId' => $feed, 'productId' => $product, 'settings' => ['enabled' => true]]), $context);
    $container->get('product.repository')->update([['id' => $product, 'active' => false]], $context);
    $check($decode($api->products($feed, Request::create('/'), $context))['items'][0]['localState'] === 'unavailable', 'inactive selected product remains visible in local diagnostics');
    $container->get('product.repository')->update([['id' => $product, 'active' => true]], $context);
    // Bulk selection uses the real controller, repositories and transaction on this disposable database.
    $batchProduct = Uuid::randomHex();
    $container->get('product.repository')->create([['id' => $batchProduct, 'name' => 'Synthetic bulk laptop', 'productNumber' => 'BZ-BULK-'.substr($batchProduct, -12), 'active' => true, 'stock' => 5, 'taxId' => $tax, 'price' => [['currencyId' => $currency, 'net' => 84.03, 'gross' => 100, 'linked' => true]], 'categories' => [['id' => $category]], 'visibilities' => [['salesChannelId' => $channel['id'], 'visibility' => 30]]]], $context);
    $preservedSettings = ['enabled' => true, 'sold' => false, 'category' => '263', 'attributes' => ['condition' => '1'], 'representative' => true];
    $api->override($body(['id' => $override, 'feedId' => $feed, 'productId' => $product, 'settings' => $preservedSettings]), $context);
    $batch = $decode($api->selection($feed, $body(['productIds' => [$product, $batchProduct], 'settings' => ['enabled' => true]]), $context));
    $check($batch['updated'] === 2, 'bulk opt-in updates two existing native products');
    $check($decode($api->products($feed, Request::create('/'), $context))['total'] === 2, 'bulk opt-in adds both selected products to diagnostics');
    $check($decode($api->productOverride($feed, $product, $context))['settings'] === $preservedSettings, 'bulk opt-in preserves unrelated override settings');
    $api->selection($feed, $body(['productIds' => [$product, $batchProduct], 'settings' => ['enabled' => false]]), $context);
    $check($decode($api->products($feed, Request::create('/'), $context))['total'] === 0, 'bulk exclusion removes selected products from generation');
    $excludedSettings = $decode($api->productOverride($feed, $product, $context))['settings'];
    $check($excludedSettings === array_replace($preservedSettings, ['enabled' => false]), 'bulk exclusion changes only the requested flag');
    $api->selection($feed, $body(['productIds' => [$product, $batchProduct], 'settings' => ['enabled' => true, 'sold' => true]]), $context);
    $batchSoldReport = $validate($feed);
    $check($batchSoldReport['excluded'] === 2 && $batchSoldReport['invalid'] === 0, 'bulk sold records become intentional exclusions');
    $api->selection($feed, $body(['productIds' => [$product, $batchProduct], 'settings' => ['sold' => false]]), $context);
    $check($decode($api->products($feed, Request::create('/'), $context))['total'] === 2, 'bulk restore retains enabled selection');
    $deduplicated = $decode($api->selection($feed, $body(['productIds' => [$product, $product], 'settings' => ['enabled' => true]]), $context));
    $check($deduplicated['updated'] === 1, 'duplicate product IDs produce one write');
    $boundaryBatch = $decode($api->selection($feed, $body(['productIds' => array_fill(0, 100, $product), 'settings' => ['enabled' => true]]), $context));
    $check($boundaryBatch['updated'] === 1, '100 submitted IDs are accepted and deduplicated before writing');
    foreach ([
        ['productIds' => [], 'settings' => ['enabled' => true]],
        ['productIds' => array_fill(0, 101, $product), 'settings' => ['enabled' => true]],
        ['productIds' => ['first' => $product], 'settings' => ['enabled' => true]],
        ['productIds' => $product, 'settings' => ['enabled' => true]],
        ['productIds' => [12], 'settings' => ['enabled' => true]],
        ['productIds' => [$product], 'settings' => []],
        ['productIds' => [$product], 'settings' => ['enabled' => 'true']],
        ['productIds' => [$product], 'settings' => ['sold' => 1]],
        ['productIds' => [$product], 'settings' => ['price' => '99.00']],
        ['productIds' => [$product], 'settings' => ['enabled' => false], 'extra' => true],
    ] as $badBatch) {
        $expect('invalid_listing_selection', fn () => $api->selection($feed, $body($badBatch), $context));
    }
    $expect('invalid_id', fn () => $api->selection($feed, $body(['productIds' => [$product, 'not-a-uuid'], 'settings' => ['enabled' => false]]), $context));
    $check($decode($api->productOverride($feed, $product, $context))['settings'] === $preservedSettings, 'invalid requests do not modify an existing override');
    $unknownProduct = Uuid::randomHex();
    $expect('selection_product_not_found', fn () => $api->selection($feed, $body(['productIds' => [$product, $unknownProduct], 'settings' => ['enabled' => false]]), $context));
    $check($decode($api->productOverride($feed, $product, $context))['settings'] === $preservedSettings, 'rejected mixed existing/missing batch has no partial write');
    $check($decode($api->productOverride($feed, $unknownProduct, $context))['settings'] === [], 'rejected batch never creates an override for an unknown product');
    // A deleted native product remains diagnosable but cannot be silently reactivated.
    $container->get('product.repository')->delete([['id' => $batchProduct]], $context);
    $deletedRows = $decode($api->products($feed, Request::create('/'), $context));
    $deletedRow = array_values(array_filter($deletedRows['items'], fn ($item) => $item['productId'] === $batchProduct))[0];
    $check(in_array('product_missing_or_unavailable', $deletedRow['errors'], true), 'actually deleted native product retains its diagnostic selection');
    $api->selection($feed, $body(['productIds' => [$batchProduct], 'settings' => ['enabled' => false]]), $context);
    $check($decode($api->productOverride($feed, $batchProduct, $context))['settings']['enabled'] === false, 'deleted selected product may still be excluded');
    $expect('selection_product_not_found', fn () => $api->selection($feed, $body(['productIds' => [$product, $batchProduct], 'settings' => ['enabled' => true]]), $context));
    $check($decode($api->productOverride($feed, $batchProduct, $context))['settings']['enabled'] === false, 'rejected deleted-product reactivation preserves exclusion');
    $api->selection($feed, $body(['productIds' => [$batchProduct], 'settings' => ['enabled' => true, 'sold' => true]]), $context);
    $check($decode($api->productOverride($feed, $batchProduct, $context))['settings']['sold'] === true, 'deleted selection may be recorded as sold');
    $batchOverrideId = $decode($api->productOverride($feed, $batchProduct, $context))['id'];
    $container->get('stpi_bz_listing_override.repository')->delete([['id' => $batchOverrideId]], $context);
    $api->override($body(['id' => $override, 'feedId' => $feed, 'productId' => $product, 'settings' => ['enabled' => true]]), $context);
    $missingProduct = Uuid::randomHex();
    $missingOverride = $decode($api->override($body(['feedId' => $feed, 'productId' => $missingProduct, 'settings' => ['enabled' => true]]), $context))['id'];
    $missingRows = $decode($api->products($feed, Request::create('/'), $context));
    $check(count(array_filter($missingRows['items'], fn ($item) => in_array('product_missing_or_unavailable', $item['errors'], true))) === 1, 'deleted or unavailable selection is never silently lost');
    $db->executeStatement('DELETE FROM stpi_bz_listing_override WHERE id=UNHEX(:id)', ['id' => $missingOverride]);
    // A feed with more than one configuration UI page must still map the final category.
    $dummyMappings = [];
    for ($i = 0; $i < 100; ++$i) {
        $dummyMappings[] = ['id' => Uuid::randomHex(), 'feedId' => $feed, 'shopwareCategoryId' => Uuid::randomHex(), 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '2']]];
    }
    $container->get('stpi_bz_mapping.repository')->create($dummyMappings, $context);
    $lateCategory = Uuid::randomHex();
    $container->get('category.repository')->create([['id' => $lateCategory, 'name' => 'Synthetic category beyond mapping page', 'active' => true]], $context);
    $lateMapping = $decode($api->mapping($body(['feedId' => $feed, 'shopwareCategoryId' => $lateCategory, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '2']]]), $context))['id'];
    $lateProduct = Uuid::randomHex();
    $container->get('product.repository')->create([['id' => $lateProduct, 'name' => 'Synthetic late mapping', 'productNumber' => 'BZ-LATE-'.substr($lateProduct, -8), 'active' => true, 'stock' => 5, 'taxId' => $tax, 'price' => [['currencyId' => $currency, 'net' => 84.03, 'gross' => 100, 'linked' => true]], 'categories' => [['id' => $lateCategory]], 'visibilities' => [['salesChannelId' => $channel['id'], 'visibility' => 30]]]], $context);
    $lateOverride = $decode($api->override($body(['feedId' => $feed, 'productId' => $lateProduct, 'settings' => ['enabled' => true]]), $context))['id'];
    $lateRows = $decode($api->products($feed, Request::create('/'), $context));
    $lateRow = array_values(array_filter($lateRows['items'], fn ($item) => $item['productId'] === $lateProduct))[0];
    $check($lateRow['category'] === '263' && $lateRow['attributes']['condition'] === '2', 'mapping beyond the first 100 configurations is not truncated');
    $container->get('stpi_bz_listing_override.repository')->delete([['id' => $lateOverride]], $context);
    $container->get('product.repository')->delete([['id' => $lateProduct]], $context);
    $container->get('stpi_bz_mapping.repository')->delete([...array_map(fn ($mapping) => ['id' => $mapping['id']], $dummyMappings), ['id' => $lateMapping]], $context);
    $container->get('category.repository')->delete([['id' => $lateCategory]], $context);
    // Hourly retention must also run for disabled feeds without another report being written.
    $expiredBuild = Uuid::randomHex();
    $recentBuild = Uuid::randomHex();
    $db->executeStatement("INSERT INTO stpi_bz_build (id, feed_id, state, report, created_at) VALUES (UNHEX(:old), UNHEX(:feed), 'synthetic-retention', '{}', DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 31 DAY)), (UNHEX(:recent), UNHEX(:feed), 'synthetic-retention', '{}', UTC_TIMESTAMP(3))", ['old' => $expiredBuild, 'recent' => $recentBuild, 'feed' => $feed]);
    $reportsBeforeRetention = (int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_build');
    $configuration = (new ReflectionProperty($api, 'config'))->getValue($api);
    $scheduled = new StPiBazarakiIntegration\Feed\GenerateFeedsTaskHandler($container->get('scheduled_task.repository'), new Psr\Log\NullLogger(), $configuration, $jobs, $db, new StPiBazarakiIntegration\Feed\FeedArtifactGarbageCollector($container->get('shopware.filesystem.private'), $db, new Psr\Log\NullLogger()));
    $scheduled->run();
    $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_build WHERE id=UNHEX(:id)', ['id' => $expiredBuild]) === 0, 'scheduled cleanup removes expired report on a disabled feed without a new validation');
    $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_build WHERE id=UNHEX(:id)', ['id' => $recentBuild]) === 1, 'scheduled cleanup preserves recent report');
    $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_build') === $reportsBeforeRetention - 1, 'retention does not generate a report or dispatch a disabled feed');
    // Store only non-secret fixture identifiers for browser tests. No token or password is written.
    $fixture = ['feedId' => $feed,'accountId' => $account,'locationId' => $location,'mappingId' => $mapping,'productId' => $product,'overrideId' => $override,'categoryId' => $category,'salesChannelId' => $channel['id'],'languageId' => $channel['languageId']];
    file_put_contents($shop.'/var/bazaraki-test-fixtures.json', json_encode($fixture, JSON_THROW_ON_ERROR));
    echo json_encode(['status' => 'passed','assertions' => $assertions,'shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'),'php' => PHP_VERSION,'remoteTests' => false], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),PHP_EOL;
    $kernel->shutdown();
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    throw $error;
}
