<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Content\Media\File\{FileSaver, MediaFile};
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Database\MySQLFactory;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\Telemetry\Doctrine\QueryCountMiddleware;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Feed\{AtomicFeedStore, FeedBuilder, FeedContract, RemovalGuard, StreamingXmlWriter};
use StPiBazarakiIntegration\Security\PublicUrl;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

// Native DAL benchmark in its own disposable installation. No Bazaraki requests or live ads.
// Example: BAZARAKI_TEST_INSTALLATION=1 BAZARAKI_PERFORMANCE_ROOT=/tmp/bz-performance \
//   BAZARAKI_PERFORMANCE_MAX=100000 BAZARAKI_PERFORMANCE_SECONDS=3600 php performance.php
// Optional BAZARAKI_PERFORMANCE_FIXTURE=clone creates SQL read-load fixtures from one
// indexed DAL-created seed. This mode measures native reads/feed generation, not DAL writes.
// 100/1,000/10,000 are mandatory. Larger stages are explicitly reported as skipped if capped
// or the time budget is exhausted. Fixture creation and deletion are outside build timings.
$kernel = null;
$container = null;
$db = null;
$context = null;
$feedId = null;
$accountId = null;
$locationId = null;
$categoryId = null;
$streamId = null;
$mediaId = null;
$cloneSeedId = null;
$fixtureMode = 'dal';
$progressPath = null;
$prefix = 'BZPERF-'.bin2hex(random_bytes(6)).'-';
$report = ['status' => 'running', 'scope' => 'native Shopware DAL, ProductCatalog, FeedBuilder and private Flysystem; synthetic XML contract and local synthetic image; no remote import, image reachability, IAP checkout or concurrent-worker benchmark', 'environment' => 'local Docker host shared with concurrent native browser and archive verification; shared CPU, memory and disk; observed timings at the time of this run, not isolated hardware or an SLA', 'remoteTests' => false, 'stages' => [], 'cleanup' => false];
$status = 0;
$checkpoint = static function () use (&$report, &$progressPath): void {
    if ($progressPath === null) {
        return;
    }
    $report['checkpointAtUtc'] = gmdate('Y-m-d\TH:i:s\Z');
    $temporary = tempnam(dirname($progressPath), '.performance-progress-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot create atomic performance progress checkpoint');
    }
    try {
        $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
        if (!chmod($temporary, 0600) || file_put_contents($temporary, $json, LOCK_EX) !== strlen($json) || !rename($temporary, $progressPath)) {
            throw new RuntimeException('Cannot persist atomic performance progress checkpoint');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
};

try {
    $shop = getenv('BAZARAKI_PERFORMANCE_ROOT');
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !is_string($shop) || realpath($shop) === false || @file_get_contents($shop.'/.bazaraki-disposable') !== 'bazaraki_performance') {
        throw new RuntimeException('Dedicated disposable performance installation and acknowledgement required');
    }
    $shop = realpath($shop);
    chdir($shop);
    $loader = require $shop.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
    // Reject the main shop before KernelFactory can connect or boot any plugin.
    $databaseUrl = (string) ($_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL'));
    if (rawurldecode(ltrim((string) parse_url($databaseUrl, PHP_URL_PATH), '/')) !== 'bazaraki_performance' || getenv('DATABASE_REPLICA_0_URL')) {
        throw new RuntimeException('Refusing any database other than bazaraki_performance, or a replica connection');
    }
    $_SERVER['PROJECT_ROOT'] = $_ENV['PROJECT_ROOT'] = $shop;
    // Only URL generation uses this reserved example host; the file is written locally.
    $_SERVER['HTTP_HOST'] = 'bazaraki-performance.example.com';
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = '443';
    $queries = new QueryCountMiddleware();
    $connection = MySQLFactory::create([$queries]);
    if ($connection->fetchOne('SELECT DATABASE()') !== 'bazaraki_performance') {
        throw new RuntimeException('Wrong connected performance database');
    }
    $kernel = KernelFactory::create('prod', false, $loader, connection: $connection);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Connection::class);
    if ($db !== $connection || $db->fetchOne('SELECT DATABASE()') !== 'bazaraki_performance') {
        throw new RuntimeException('Kernel must use the isolated counted connection');
    }
    foreach (['stpi_bz_account', 'stpi_bz_feed', 'stpi_bz_location'] as $table) {
        if ((int) $db->fetchOne('SELECT COUNT(*) FROM `'.$table.'`') !== 0) {
            throw new RuntimeException('Fresh performance installation required: plugin configuration exists');
        }
    }
    if (!(bool) $db->fetchOne("SELECT active FROM plugin WHERE name='StPiBazarakiIntegration'")) {
        throw new RuntimeException('Plugin must be installed, migrated and active');
    }
    $max = (int) (getenv('BAZARAKI_PERFORMANCE_MAX') ?: 10000);
    $seconds = (int) (getenv('BAZARAKI_PERFORMANCE_SECONDS') ?: 1800);
    $fixtureMode = getenv('BAZARAKI_PERFORMANCE_FIXTURE') ?: 'dal';
    if (!in_array($max, [10000, 50000, 100000], true) || $seconds < 60 || $seconds > 43200) {
        throw new RuntimeException('Maximum must be 10000, 50000 or 100000; budget must be 60..43200 seconds');
    }
    if (!in_array($fixtureMode, ['dal', 'clone'], true)) {
        throw new RuntimeException('Fixture mode must be dal or clone');
    }
    if ($fixtureMode === 'clone') {
        require_once __DIR__.'/NativeCloneFixture.php';
    }
    $report += ['shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'), 'php' => PHP_VERSION, 'database' => 'bazaraki_performance', 'maxProducts' => $max, 'budgetSeconds' => $seconds, 'queryCounter' => 'native Shopware DBAL QueryCountMiddleware: executed statements on the actual kernel connection', 'fixtureBatchSize' => 50, 'indexing' => 'native synchronous DAL indexing in 50-product batches; no disable-indexing state; avoids Core deferring products beyond its UPDATE_IDS_CHUNK_SIZE to a worker', 'cachePolicy' => 'single production kernel; caches retained between stages; an untimed first-page validation warms catalog lookups before each measured dry run and publication', 'productShape' => 'simple visible stock products; one category, one native product stream filter, one shared local synthetic PNG, unique title and product number, gross EUR base price; no variants or advanced prices'];
    $report['fixtureMode'] = $fixtureMode;
    if ($fixtureMode === 'clone') {
        $report['fixtureBatchSize'] = 250;
        $report['indexing'] = 'one fully indexed native DAL seed; test-only SQL clones copy its indexed fields and native translations/category/tree/visibility/media/stream relations, with unique product, cover and visibility identities';
        $report['fixtureLimitation'] = 'SQL fixture growth is not a native DAL write benchmark; no search-keyword, SEO URL, variant, advanced-price or full catalog-indexing benchmark. Every measured product still passes the actual sales-channel repository, ProductCatalog, FeedBuilder and complete artifact readback.';
    }
    $sourceRoot = dirname((new ReflectionClass(FeedBuilder::class))->getFileName(), 2);
    $sourceFiles = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)) as $sourceFile) {
        if ($sourceFile->isFile() && $sourceFile->getExtension() === 'php') {
            $sourceFiles[substr($sourceFile->getPathname(), strlen($sourceRoot) + 1)] = hash_file('sha256', $sourceFile->getPathname());
        }
    }
    ksort($sourceFiles);
    $report['source'] = ['testHelperSha256' => hash_file('sha256', __FILE__), 'runtimePhpSourceSha256' => hash('sha256', json_encode($sourceFiles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), 'runtimePhpFiles' => count($sourceFiles), 'algorithm' => 'SHA-256 of sorted relative PHP source path to file SHA-256 JSON map'];
    if ($fixtureMode === 'clone') {
        $report['source']['cloneHelperSha256'] = hash_file('sha256', __DIR__.'/NativeCloneFixture.php');
    }
    $progressPath = dirname(__DIR__, 2).'/artifacts/performance-native-progress.json';
    if (!is_dir(dirname($progressPath))) {
        throw new RuntimeException('Plugin artifacts directory required for durable progress checkpoints');
    }
    $report['signalHandling'] = function_exists('pcntl_async_signals') && function_exists('pcntl_signal');
    if ($report['signalHandling']) {
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, static function (int $signal) use (&$report): void {
            $report['interruptedSignal'] = $signal;
            throw new RuntimeException('Native performance run interrupted by SIGTERM');
        });
    }
    $checkpoint();
    $context = Context::createDefaultContext();
    $api = $container->get(AdminController::class);
    // Reuse the real container-wired catalog, configuration and signed native IAP adapter.
    $configuration = (new ReflectionProperty($api, 'config'))->getValue($api);
    $catalog = (new ReflectionProperty($api, 'products'))->getValue($api);
    $channel = $db->fetchAssociative('SELECT LOWER(HEX(id)) id, LOWER(HEX(language_id)) languageId FROM sales_channel WHERE type_id=UNHEX(:type) LIMIT 1', ['type' => Defaults::SALES_CHANNEL_TYPE_STOREFRONT]);
    $tax = $db->fetchOne('SELECT LOWER(HEX(id)) FROM tax ORDER BY tax_rate DESC LIMIT 1');
    $currency = $db->fetchOne("SELECT LOWER(HEX(id)) FROM currency WHERE iso_code='EUR'");
    if (!is_array($channel) || !is_string($tax) || !is_string($currency)) {
        throw new RuntimeException('Native storefront channel, tax and EUR currency fixtures required');
    }
    $accountId = $configuration->save('account', ['name' => $prefix.'Synthetic benchmark only', 'settings' => []], $context)['id'];
    $locationId = $configuration->save('location', ['accountId' => $accountId, 'name' => $prefix.'Synthetic location', 'district' => (string) array_key_first(Taxonomy::bundled()->all()['districts']), 'settings' => []], $context)['id'];
    $categoryId = Uuid::randomHex();
    $container->get('category.repository')->create([['id' => $categoryId, 'name' => $prefix.'Synthetic laptops', 'active' => true]], $context);
    $streamId = Uuid::randomHex();
    $container->get('product_stream.repository')->create([['id' => $streamId, 'name' => $prefix.'Synthetic product stream', 'displayAsGroup' => false, 'filters' => [['type' => 'contains', 'field' => 'productNumber', 'value' => $prefix, 'position' => 0]]]], $context);
    $stream = $db->fetchAssociative('SELECT invalid, api_filter FROM product_stream WHERE id=UNHEX(:id)', ['id' => $streamId]);
    if (!is_array($stream) || (bool) $stream['invalid'] || empty($stream['api_filter'])) {
        throw new RuntimeException('Native stream indexer did not compile the DAL-created filter');
    }
    $feedId = $configuration->save('feed', ['accountId' => $accountId, 'name' => $prefix.'Synthetic performance feed', 'salesChannelId' => $channel['id'], 'languageId' => $channel['languageId'], 'productStreamId' => $streamId, 'enabled' => false, 'settings' => ['locationId' => $locationId, 'stockBuffer' => 0, 'variantStrategy' => 'representative', 'removalLimitPercent' => 10, 'businessApproved' => true, 'imageReviewed' => true, 'ownershipConfirmed' => true]], $context)['id'];
    $configuration->save('mapping', ['feedId' => $feedId, 'shopwareCategoryId' => $categoryId, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '2']]], $context);
    // The production configuration route correctly refuses to enable an unconfirmed contract.
    // This direct DAL write is confined to this guarded test installation. Runtime DI is untouched.
    $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $container->get('stpi_bz_feed.repository')->update([['id' => $feedId, 'enabled' => true]], $system));
    $mediaId = Uuid::randomHex();
    $container->get('media.repository')->create([['id' => $mediaId, 'private' => false]], $context);
    $image = tmpfile();
    if (!is_resource($image)) {
        throw new RuntimeException('Cannot create synthetic PNG source');
    }
    try {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z4S8AAAAASUVORK5CYII=', true);
        if (!is_string($png) || fwrite($image, $png) !== strlen($png) || !fflush($image)) {
            throw new RuntimeException('Cannot write synthetic PNG source');
        }
        $container->get(FileSaver::class)->persistFileToMedia(new MediaFile(stream_get_meta_data($image)['uri'], 'image/png', 'png', strlen($png)), strtolower($prefix).'synthetic-image', $mediaId, $context);
    } finally {
        fclose($image);
    }
    $media = $container->get('media.repository')->search(new Criteria([$mediaId]), $context)->getEntities()->first();
    if ($media === null || !PublicUrl::valid($media->getUrl()) || !$container->get('shopware.filesystem.public')->fileExists($media->getPath())) {
        throw new RuntimeException('Native local media and generated HTTPS example-host URL required');
    }
    $store = new AtomicFeedStore($container->get('shopware.filesystem.private'), $db);
    $synthetic = new FeedContract('synthetic-native-performance-only', 'urn:stpi:synthetic-native-performance-only', 'synthetic_items', 'synthetic_item', ['externalId' => 'test_id', 'category' => 'test_category', 'title' => 'test_title', 'description' => 'test_description', 'price' => 'test_price', 'district' => 'test_district'], 'test_images', 'test_image');
    $builder = new FeedBuilder($configuration, $catalog, $store, new StreamingXmlWriter(), new RemovalGuard(), $synthetic);
    $created = 0;
    $cloneFixture = null;
    $started = hrtime(true);
    $measure = static function (callable $run) use ($queries): array {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $memory = memory_get_usage(true);
        $before = $queries->getCounter()->count();
        $start = hrtime(true);
        $result = $run();
        return ['seconds' => (hrtime(true) - $start) / 1e9, 'sqlStatements' => $queries->getCounter()->count() - $before, 'memoryStartBytes' => $memory, 'memoryEndBytes' => memory_get_usage(true), 'peakMemoryBytes' => memory_get_peak_usage(true), 'peakGrowthBytes' => max(0, memory_get_peak_usage(true) - $memory), 'result' => $result];
    };
    foreach ([100, 1000, 10000, 50000, 100000] as $size) {
        $elapsed = (hrtime(true) - $started) / 1e9;
        if ($size > $max || $elapsed >= $seconds) {
            $report['stages'][] = ['products' => $size, 'status' => 'skipped', 'reason' => $size > $max ? 'configured product cap' : 'time budget exhausted before stage'];
            if ($size <= 10000) {
                $status = 1;
            }
            continue;
        }
        $fixture = $measure(static function () use (&$created, &$cloneFixture, &$cloneSeedId, $fixtureMode, $db, $size, $prefix, $container, $context, $tax, $currency, $categoryId, $channel, $mediaId, $started, $seconds): int {
            while ($created < $size) {
                if ((hrtime(true) - $started) / 1e9 >= $seconds) {
                    throw new RuntimeException('Performance time budget exhausted during native fixture creation');
                }
                if ($fixtureMode === 'clone' && $cloneFixture !== null) {
                    $count = min(250, $size - $created);
                    $cloneFixture->append($created + 1, $count, $prefix);
                    $created += $count;
                    continue;
                }
                $batch = [];
                $until = min($created + ($fixtureMode === 'clone' ? 1 : 50), $size);
                for ($number = $created + 1; $number <= $until; ++$number) {
                    $product = Uuid::randomHex();
                    $cover = Uuid::randomHex();
                    $batch[] = ['id' => $product, 'name' => 'Synthetic laptop sample '.str_pad((string) $number, 6, '0', STR_PAD_LEFT), 'description' => 'Synthetic stock product used only for isolated local load measurement.', 'productNumber' => $prefix.$number, 'active' => true, 'stock' => 5, 'taxId' => $tax, 'price' => [['currencyId' => $currency, 'net' => 84.03, 'gross' => 100, 'linked' => true]], 'categories' => [['id' => $categoryId]], 'visibilities' => [['salesChannelId' => $channel['id'], 'visibility' => 30]], 'media' => [['id' => $cover, 'mediaId' => $mediaId, 'position' => 0]], 'coverId' => $cover];
                }
                $container->get('product.repository')->create($batch, $context);
                if ($fixtureMode === 'clone') {
                    $cloneSeedId = $batch[0]['id'];
                    $cloneFixture = new BazarakiPerformanceCloneFixture($db, $cloneSeedId);
                }
                $created = $until;
                unset($batch);
                gc_collect_cycles();
            }
            return $created;
        });
        unset($fixture['result']);
        $feed = $configuration->feed($feedId, $context);
        $first = $catalog->page($feed, $context, 1, 100);
        if ($first['total'] !== $size || count($first['items']) !== min(100, $size) || array_filter($first['items'], static fn (array $row): bool => $row['errors'] !== [] || $row['price'] !== '100.00') !== []) {
            throw new RuntimeException('Native sales-channel catalog mismatch: '.json_encode(['expected' => $size, 'total' => $first['total'], 'items' => count($first['items']), 'invalid' => array_slice(array_values(array_map(static fn (array $row): array => ['title' => $row['title'], 'price' => $row['price'], 'errors' => $row['errors']], array_filter($first['items'], static fn (array $row): bool => $row['errors'] !== [] || $row['price'] !== '100.00'))), 0, 3)], JSON_THROW_ON_ERROR));
        }
        unset($first);
        $dryRun = $measure(static fn (): array => $builder->build($feedId, $context, true));
        if ($dryRun['result']['selected'] !== $size || $dryRun['result']['valid'] !== $size || $dryRun['result']['invalid'] !== 0 || $dryRun['result']['excluded'] !== 0) {
            throw new RuntimeException('Native dry-run count mismatch');
        }
        unset($dryRun['result']);
        $publication = $measure(static fn (): array => $builder->build($feedId, $context, false));
        $manifest = $publication['result'];
        unset($publication['result']);
        if ($manifest['valid'] !== $size || $manifest['contract'] !== $synthetic->version || $store->current($feedId) !== $manifest) {
            throw new RuntimeException('Real private artifact pointer publication mismatch');
        }
        $readback = $measure(static function () use ($store, $feedId, $manifest, $size): int {
            $snapshot = $store->open($feedId, $manifest);
            if (!is_resource($snapshot)) {
                throw new RuntimeException('Published artifact cannot be verified and reopened');
            }
            try {
                // XMLReader reads the verified disk snapshot, without loading a DOM of the feed.
                $reader = new XMLReader();
                if (!$reader->open(stream_get_meta_data($snapshot)['uri'], null, LIBXML_NONET)) {
                    throw new RuntimeException('Cannot parse synthetic artifact');
                }
                $items = 0;
                try {
                    while ($reader->read()) {
                        if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'synthetic_item') {
                            ++$items;
                        }
                    }
                } finally {
                    $reader->close();
                }
                if ($items !== $size || fstat($snapshot)['size'] !== $manifest['bytes']) {
                    throw new RuntimeException('Streaming artifact item/byte verification mismatch');
                }
                return $items;
            } finally {
                fclose($snapshot);
            }
        });
        unset($readback['result']);
        $report['stages'][] = ['products' => $size, 'status' => 'passed', 'fixtureGrowth' => $fixture, 'dryRun' => $dryRun, 'publication' => $publication, 'readback' => $readback, 'bytes' => $manifest['bytes'], 'sha256' => $manifest['sha256']];
        // Persist only completed measurements, outside all measured intervals.
        $checkpoint();
        fwrite(STDERR, 'Native performance stage '.$size.' passed; publication '.round($publication['seconds'], 3)." s\n");
        unset($manifest, $feed);
    }
    $report['status'] = $status === 0 ? 'passed' : 'incomplete';
    $report['elapsedSeconds'] = (hrtime(true) - $started) / 1e9;
} catch (Throwable $error) {
    $status = 1;
    $report['status'] = 'failed';
    $report['error'] = get_class($error).': '.$error->getMessage();
} finally {
    if (($report['signalHandling'] ?? false) === true) {
        pcntl_signal(SIGTERM, SIG_IGN);
    }
    if ($container !== null && $db !== null && $context !== null) {
        try {
            // Only this invocation's UUIDs and random prefix are deleted. Never truncate tables.
            if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki_performance' || !preg_match('/^BZPERF-[a-f0-9]{12}-$/D', $prefix)) {
                throw new RuntimeException('Refusing cleanup outside the dedicated database and exact synthetic prefix');
            }
            $repository = $container->get('product.repository');
            if ($fixtureMode === 'clone') {
                // Raw clones have no DAL version commits, SEO URLs or search keywords. The
                // native seed is deleted through DAL after the clones; FK cascades remove
                // clone-only relations. Clear only own covers before the cyclic FK cascade.
                $db->executeStatement('UPDATE product SET product_media_id=NULL WHERE product_number LIKE :prefix', ['prefix' => $prefix.'%']);
                $seedClause = $cloneSeedId === null ? '' : ' AND id<>UNHEX(:seed)';
                $parameters = ['prefix' => $prefix.'%'];
                if ($cloneSeedId !== null) {
                    $parameters['seed'] = $cloneSeedId;
                }
                do {
                    $removed = $db->executeStatement('DELETE FROM product WHERE product_number LIKE :prefix'.$seedClause.' LIMIT 1000', $parameters);
                } while ($removed > 0);
                if ($cloneSeedId !== null) {
                    $repository->delete([['id' => $cloneSeedId]], $context);
                }
            } else {
                do {
                    $ids = $repository->searchIds((new Criteria())->setLimit(100)->addFilter(new ContainsFilter('productNumber', $prefix)), $context)->getIds();
                    if ($ids !== []) {
                        $repository->delete(array_map(static fn (string $id): array => ['id' => $id], $ids), $context);
                    }
                } while ($ids !== []);
            }
            if ((int) $db->fetchOne('SELECT COUNT(*) FROM product WHERE product_number LIKE :prefix', ['prefix' => $prefix.'%']) !== 0) {
                throw new RuntimeException('Synthetic product cleanup left rows behind');
            }
            foreach (['stpi_bz_feed.repository' => $feedId, 'stpi_bz_location.repository' => $locationId, 'stpi_bz_account.repository' => $accountId, 'product_stream.repository' => $streamId, 'category.repository' => $categoryId, 'media.repository' => $mediaId] as $name => $id) {
                if ($id !== null) {
                    $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $container->get($name)->delete([['id' => $id]], $system));
                }
            }
            if ($feedId !== null) {
                $container->get('shopware.filesystem.private')->deleteDirectory(AtomicFeedStore::PREFIX.'/'.$feedId);
            }
            $report['cleanup'] = true;
        } catch (Throwable $cleanupError) {
            $status = 1;
            $report['status'] = 'failed';
            $report['cleanupError'] = get_class($cleanupError).': '.$cleanupError->getMessage();
        }
    }
    try {
        $kernel?->shutdown();
    } catch (Throwable $shutdownError) {
        $status = 1;
        $report['status'] = 'failed';
        $report['shutdownError'] = get_class($shutdownError).': '.$shutdownError->getMessage();
    }
    try {
        $checkpoint();
    } catch (Throwable $checkpointError) {
        $status = 1;
        $report['status'] = 'failed';
        $report['checkpointError'] = get_class($checkpointError).': '.$checkpointError->getMessage();
    }
}
echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($status);
