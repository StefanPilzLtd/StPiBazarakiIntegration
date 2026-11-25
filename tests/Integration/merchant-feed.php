<?php

declare(strict_types=1);

use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\{AtomicFeedStore, FeedController, FeedJobs};
use Symfony\Component\HttpFoundation\Request;

if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1') {
    exit(2);
}
$shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
chdir($shop);
$loader = require $shop.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
$kernel = KernelFactory::create('dev', true, $loader);
$kernel->boot();
$c = $kernel->getContainer();
$db = $c->get(Doctrine\DBAL\Connection::class);
if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki' || $db->isTransactionActive()) {
    throw new RuntimeException('Dedicated standalone synthetic database required');
}
$fixture = json_decode((string)file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
$context = Context::createDefaultContext();
$property = static fn (object $object, string $key): mixed => (new ReflectionProperty($object, $key))->getValue($object);
$api = $c->get(AdminController::class);
$config = $property($api, 'config');
$builder = $property($c->get(FeedJobs::class), 'builder');
$store = $property($builder, 'store');
$controller = $c->get(FeedController::class);
$feedId = $fixture['feedId'];
$original = $config->feed($feedId, $context);
$originalTokenHash = $db->fetchOne('SELECT token_hash FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $feedId]);
if ($original->getEnabled() || $store->current($feedId) !== null) {
    throw new RuntimeException('Only unpublished disabled synthetic feed fixture permitted');
}
$filesystem = $c->get('shopware.filesystem.private');
$initialPaths = [];
foreach ($filesystem->listContents(AtomicFeedStore::PREFIX.'/'.$feedId, false) as $file) {
    $initialPaths[$file->path()] = true;
}
$initialReports = $db->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM stpi_bz_build WHERE feed_id=UNHEX(:id)', ['id' => $feedId]);
$product = Uuid::randomHex();
$media = Uuid::randomHex();
$relation = Uuid::randomHex();
$stream = Uuid::randomHex();
$results = [];
$check = static function (bool $value, string $message) use (&$results): void {
    $results[] = ['name' => $message, 'passed' => $value];
    if (!$value) {
        throw new RuntimeException($message);
    }
};
$failure = null;
try {
    $c->get('media.repository')->create([['id' => $media, 'fileName' => 'synthetic-feed-'.substr($media, -12), 'fileExtension' => 'png', 'mimeType' => 'image/png', 'private' => false]], $context);
    $c->get('media.repository')->update([['id' => $media, 'path' => 'https://cdn.example.com/synthetic-bazaraki-feed.png']], $context);
    $tax = $db->fetchOne('SELECT LOWER(HEX(id)) FROM tax ORDER BY tax_rate DESC LIMIT 1');
    $currency = $db->fetchOne("SELECT LOWER(HEX(id)) FROM currency WHERE iso_code='EUR'");
    $c->get('product.repository')->create([['id' => $product, 'productNumber' => 'BZ-MERCHANT-'.substr($product, -12), 'name' => 'Synthetic merchant feed laptop', 'description' => 'Factual synthetic laptop description.', 'active' => true, 'stock' => 5, 'taxId' => $tax, 'price' => [['currencyId' => $currency, 'net' => 84.03, 'gross' => 100, 'linked' => true]], 'categories' => [['id' => $fixture['categoryId']]], 'visibilities' => [['salesChannelId' => $original->getSalesChannelId(), 'visibility' => 30]], 'media' => [['id' => $relation, 'mediaId' => $media, 'position' => 0]], 'coverId' => $relation]], $context);
    $c->get('product_stream.repository')->create([['id' => $stream, 'name' => 'Synthetic merchant feed '.$stream, 'displayAsGroup' => false, 'filters' => [['type' => 'equals', 'field' => 'id', 'value' => $product, 'position' => 0]]]], $context);
    $profile = ['version' => 'synthetic-merchant-only', 'source' => 'urn:stpi:synthetic-merchant-only', 'root' => 'synthetic_items', 'item' => 'synthetic_item', 'fields' => ['externalId' => 'synthetic_id', 'category' => 'synthetic_category', 'title' => 'synthetic_title', 'description' => 'synthetic_description', 'price' => 'synthetic_price', 'district' => 'synthetic_district'], 'imagesContainer' => 'synthetic_images', 'image' => 'synthetic_image', 'attributesContainer' => 'synthetic_attributes'];
    $payload = ['id' => $feedId, 'accountId' => $original->getAccountId(), 'name' => $original->getName(), 'salesChannelId' => $original->getSalesChannelId(), 'languageId' => $original->getLanguageId(), 'productStreamId' => $stream, 'enabled' => true, 'settings' => ['locationId' => $fixture['locationId'], 'stockBuffer' => 0, 'businessApproved' => true, 'imageReviewed' => true, 'ownershipConfirmed' => true, 'xmlContract' => $profile, 'xmlContractConfirmed' => true]];
    $config->save('feed', $payload, $context);
    $dry = $builder->build($feedId, $context, true);
    $check($dry['selected'] === 1 && $dry['valid'] === 1 && $dry['invalid'] === 0 && $dry['contractComplete'] === true, 'container-wired catalog validates one actual native product with confirmed synthetic merchant profile');
    $manifest = $builder->build($feedId, $context, false);
    $check($manifest['valid'] === 1 && $manifest['bytes'] > 100 && count($manifest['ids']) === 1, 'actual native FeedBuilder publishes one immutable private XML artifact without DI overrides');
    $token = $config->rotateToken($feedId, $context)['token'];
    $request = static fn (string $method = 'GET'): Request => Request::create('https://synthetic.example.com/stpi-bazaraki/feed/'.$feedId.'/redacted.xml', $method);
    $get = $controller->download($feedId, $token, $request(), $context);
    ob_start();
    $get->sendContent();
    $xml = (string)ob_get_clean();
    $check($get->getStatusCode() === 200 && hash('sha256', $xml) === $manifest['sha256'], 'native FeedController GET streams exact verified private artifact bytes');
    $doc = new DOMDocument();
    $check($doc->loadXML($xml, LIBXML_NONET) && $doc->documentElement->nodeName === 'synthetic_items' && $doc->getElementsByTagName('synthetic_item')->length === 1, 'generated synthetic envelope contains exactly one structurally parsed item');
    $check($doc->getElementsByTagName('synthetic_price')->item(0)->textContent === '100.00' && $doc->getElementsByTagName('synthetic_title')->item(0)->textContent === 'Synthetic merchant feed laptop', 'XML contains native gross price and mapped product title');
    $check($get->headers->get('X-Robots-Tag') === 'noindex, nofollow, noarchive' && $get->headers->get('Referrer-Policy') === 'no-referrer', 'feed response prevents indexing and referrer disclosure');
    $head = $controller->download($feedId, $token, $request('HEAD'), $context);
    ob_start();
    $head->sendContent();
    $headBytes = (string)ob_get_clean();
    $check($head->getStatusCode() === 200 && $headBytes === '' && $head->headers->get('Content-Length') === (string)$manifest['bytes'], 'native HEAD returns metadata without XML body');
    $conditional = $request();
    $conditional->headers->set('If-None-Match', '"'.$manifest['sha256'].'"');
    $check($controller->download($feedId, $token, $conditional, $context)->getStatusCode() === 304, 'native conditional ETag request returns 304');
    $insecure = Request::create('http://synthetic.example.com/');
    $check($controller->download($feedId, $token, $insecure, $context)->getStatusCode() === 426, 'native controller refuses insecure request');
    $newToken = $config->rotateToken($feedId, $context)['token'];
    $check($controller->download($feedId, $token, $request('HEAD'), $context)->getStatusCode() === 404, 'rotation immediately revokes old feed token');
    $check($controller->download($feedId, $newToken, $request('HEAD'), $context)->getStatusCode() === 200, 'new feed token reads existing artifact without regeneration');
    $c->get('product.repository')->update([['id' => $product, 'description' => 'Call +357 99123456']], $context);
    try {
        $builder->build($feedId, $context, false);
        throw new RuntimeException('Invalid listing unexpectedly published');
    } catch (IntegrationException $error) {
        $check(in_array($error->errorCode, ['empty_or_duplicate_feed', 'invalid_products_hold_feed'], true), 'invalid subsequent native product is held rather than published');
    }
    $check($store->current($feedId)['sha256'] === $manifest['sha256'], 'failed regeneration preserves exact last valid immutable pointer');
    $again = $controller->download($feedId, $newToken, $request(), $context);
    ob_start();
    $again->sendContent();
    $frozen = (string)ob_get_clean();
    $check($again->getStatusCode() === 200 && $frozen === $xml, 'last valid XML remains byte-identical and downloadable after failed regeneration');
} catch (Throwable $error) {
    $failure = $error;
} finally {
    // Restore the existing disposable merchant fixture, revoke temporary secrets,
    // and remove only artifacts and entities created by this isolated script.
    $c->get('stpi_bz_feed.repository')->update([['id' => $feedId, 'enabled' => $original->getEnabled(), 'productStreamId' => $original->getProductStreamId(), 'settings' => $original->getSettings(), 'tokenHash' => $originalTokenHash]], $context);
    $db->executeStatement('DELETE FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $feedId]);
    foreach ($filesystem->listContents(AtomicFeedStore::PREFIX.'/'.$feedId, false) as $file) {
        if ($file->isFile() && !isset($initialPaths[$file->path()])) {
            $filesystem->delete($file->path());
        }
    }
    foreach (['product.repository' => $product, 'product_stream.repository' => $stream, 'media.repository' => $media] as $repository => $id) {
        $c->get($repository)->delete([['id' => $id]], $context);
    }
    foreach ($db->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM stpi_bz_build WHERE feed_id=UNHEX(:id)', ['id' => $feedId]) as $id) {
        if (!in_array($id, $initialReports, true)) {
            $db->executeStatement('DELETE FROM stpi_bz_build WHERE id=UNHEX(:id)', ['id' => $id]);
        }
    }
}
$check($store->current($feedId) === null && !$config->feed($feedId, $context)->getEnabled(), 'test cleanup restores disabled original fixture and unpublished artifact pointer');
$report = ['status' => $failure === null ? 'passed' : 'failed', 'assertions' => count($results), 'results' => $results, 'scope' => 'native container-wired FeedBuilder, real DAL selection, private Flysystem and direct native FeedController HTTPS Request objects; no TLS network or external image fetch', 'schema' => 'deliberately synthetic merchant-provided tags, no official Bazaraki contract', 'officialIapTests' => false, 'remoteImportTests' => false, 'nativeIap' => 'Basic, no mocked provider', 'php' => PHP_VERSION];
$directory = dirname(__DIR__, 2).'/artifacts';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/merchant-feed.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);
$kernel->shutdown();
if ($failure !== null) {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL);
    exit(1);
}
echo json_encode(['status' => 'passed', 'assertions' => count($results)], JSON_THROW_ON_ERROR).PHP_EOL;
