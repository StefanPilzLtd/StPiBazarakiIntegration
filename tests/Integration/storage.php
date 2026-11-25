<?php

declare(strict_types=1);

// Destructive only to newly created synthetic artifacts in the acknowledged disposable shop.
use Doctrine\DBAL\{Connection, DriverManager};
use League\Flysystem\FilesystemOperator;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\AtomicFeedStore;

$kernel = null;
$db = null;
$otherDb = null;
$filesystem = null;
$snapshot = null;
$restored = null;
$feedId = null;
$unknownFeed = null;
$initialPaths = [];
$ownedManifests = [];
$started = false;
$checks = [];
$failure = null;
$cleanupErrors = [];
$runId = bin2hex(random_bytes(12));
$reportPath = dirname(__DIR__, 2).'/artifacts/storage-integration.json';
$report = ['scope' => 'native private Flysystem and two real database connections; synthetic transport only, no official Bazaraki XML or live publication', 'remoteTests' => false, 'status' => 'running'];
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks[] = $message;
};
$expect = static function (string $code, callable $run) use ($check): void {
    try {
        $run();
        throw new RuntimeException('Expected native storage error '.$code);
    } catch (IntegrationException $error) {
        $check($error->errorCode === $code, 'native storage returned '.$code);
    }
};
try {
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1') {
        throw new RuntimeException('Dedicated synthetic installation acknowledgement required');
    }
    $shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
    chdir($shop);
    $loader = require $shop.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
    $kernel = KernelFactory::create(environment: 'dev', debug: true, classLoader: $loader);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Connection::class);
    if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
        throw new RuntimeException('Refusing a non-disposable database');
    }
    if ($db->isTransactionActive()) {
        throw new RuntimeException('Native storage test requires an independent transaction boundary');
    }
    $fixture = json_decode((string) file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
    $feedId = $fixture['feedId'] ?? null;
    if (!is_string($feedId) || !Uuid::isValid($feedId)) {
        throw new RuntimeException('Missing synthetic feed fixture');
    }
    $feed = $db->fetchAssociative('SELECT name, enabled FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $feedId]);
    if ($feed === false || $feed['name'] !== 'Synthetic local validation feed' || (bool) $feed['enabled']) {
        throw new RuntimeException('Only the disabled synthetic validation fixture is permitted');
    }
    $filesystem = $container->get('shopware.filesystem.private');
    if (!$filesystem instanceof FilesystemOperator) {
        throw new RuntimeException('Native private filesystem unavailable');
    }
    $store = new AtomicFeedStore($filesystem, $db);
    $check($store->current($feedId) === null, 'precondition: synthetic fixture has no published artifact pointer');
    $unknownFeed = Uuid::randomHex();
    $check($db->fetchOne('SELECT id FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $unknownFeed]) === false, 'precondition: random foreign-key fixture does not exist');
    foreach ([$feedId, $unknownFeed] as $id) {
        $initialPaths[$id] = [];
        foreach ($filesystem->listContents(AtomicFeedStore::PREFIX.'/'.$id, false) as $item) {
            $initialPaths[$id][$item->path()] = true;
        }
    }
    $started = true;
    $otherDb = DriverManager::getConnection($db->getParams(), $db->getConfiguration());
    $check($otherDb->fetchOne('SELECT DATABASE()') === 'bazaraki', 'second native connection uses only the disposable database');
    $check((string) $otherDb->fetchOne('SELECT CONNECTION_ID()') !== (string) $db->fetchOne('SELECT CONNECTION_ID()'), 'lock probe uses a genuinely independent database connection');
    $otherStore = new AtomicFeedStore($filesystem, $otherDb);
    $xml = '<synthetic-storage-test>verified local fixture bytes</synthetic-storage-test>';
    $temporaryPath = null;
    $manifest = $store->publish($feedId, static function (string $path, ?array $previous) use ($xml, $runId, &$temporaryPath, $otherStore, $unknownFeed, $expect, $check): array {
        $temporaryPath = $path;
        $check($previous === null, 'initial publication receives no invented predecessor');
        $callbackReached = false;
        $start = microtime(true);
        $expect('feed_build_running', static function () use ($otherStore, $unknownFeed, &$callbackReached): void {
            $otherStore->publish($unknownFeed, static function () use (&$callbackReached): array {
                $callbackReached = true;
                return [];
            });
        });
        $check(!$callbackReached, 'global row lock blocks another feed before callback or foreign-key write');
        $check(microtime(true) - $start < 5, 'NOWAIT contention returns without a worker-length wait');
        file_put_contents($path, $xml);
        return ['testRun' => $runId, 'contract' => 'synthetic-storage-test-only', 'ids' => ['synthetic-item']];
    });
    $ownedManifests[] = substr($manifest['file'], 0, -4).'.json';
    $check(is_string($temporaryPath) && !is_file($temporaryPath), 'successful write removes its local temporary file');
    $check($otherStore->current($feedId) === $manifest, 'committed pointer and private manifest are visible on the independent connection');
    $check($filesystem->visibility(AtomicFeedStore::PREFIX.'/'.$feedId.'/'.$manifest['file']) === 'private', 'native artifact is stored with private visibility');
    $check((int) $db->fetchOne('SELECT COUNT(*) FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $feedId]) === 1, 'new migration persists exactly one native artifact pointer');
    $failedTemporary = null;
    $rollbackMarker = 'synthetic-rollback-only.json';
    $ownedManifests[] = $rollbackMarker;
    $expect('synthetic_callback_failure', static function () use ($store, $db, $feedId, $rollbackMarker, &$failedTemporary, $check): void {
        $store->publish($feedId, static function (string $path) use ($db, $feedId, $rollbackMarker, &$failedTemporary, $check): array {
            $failedTemporary = $path;
            file_put_contents($path, '<synthetic>partial failed publication</synthetic>');
            $check($db->isTransactionActive(), 'publication callback runs inside an actual native database transaction');
            // A deliberate own-row mutation proves rollback, rather than merely observing no later write.
            $db->executeStatement('UPDATE stpi_bz_feed_artifact SET manifest_path=:path WHERE feed_id=UNHEX(:id)', ['path' => $rollbackMarker, 'id' => $feedId]);
            $check($db->fetchOne('SELECT manifest_path FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $feedId]) === $rollbackMarker, 'rollback probe performs a real write before the callback fails');
            throw new IntegrationException('synthetic_callback_failure');
        });
    });
    $check(is_string($failedTemporary) && !is_file($failedTemporary), 'failed callback removes its temporary file');
    $check($store->current($feedId) === $manifest && $otherStore->current($feedId) === $manifest, 'callback failure rolls back and preserves the prior committed pointer on both connections');
    $foreignKeyTemporary = null;
    $expect('feed_storage_unavailable', static function () use ($store, $unknownFeed, $runId, &$foreignKeyTemporary): void {
        $store->publish($unknownFeed, static function (string $path) use ($runId, &$foreignKeyTemporary): array {
            $foreignKeyTemporary = $path;
            file_put_contents($path, '<synthetic>must fail foreign-key persistence</synthetic>');
            return ['testRun' => $runId, 'contract' => 'synthetic-storage-test-only', 'ids' => ['unknown-feed']];
        });
    });
    $check(is_string($foreignKeyTemporary) && !is_file($foreignKeyTemporary), 'foreign-key failure also removes its local temporary file');
    $check($db->fetchOne('SELECT manifest_path FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $unknownFeed]) === false, 'foreign-key rejection cannot create an artifact pointer for an unknown feed');
    $check($store->current($feedId) === $manifest, 'foreign-key rejection leaves the valid fixture pointer untouched');
    $snapshot = $store->open($feedId, $manifest);
    $check(is_resource($snapshot), 'native private object opens as a verified bounded snapshot');
    $metadata = stream_get_meta_data($snapshot);
    $check($metadata['seekable'] === true, 'native read snapshot is seekable');
    $objectPath = AtomicFeedStore::PREFIX.'/'.$feedId.'/'.$manifest['file'];
    $tampered = str_replace('verified', 'modified', $xml);
    $check(strlen($tampered) === strlen($xml), 'tamper probe preserves the exact object size');
    $filesystem->write($objectPath, $tampered, ['visibility' => 'private']);
    $check(stream_get_contents($snapshot) === $xml, 'already opened snapshot remains the original verified bytes after object mutation');
    fclose($snapshot);
    $check(!is_file($metadata['uri']), 'closing native snapshot removes its temporary file');
    $check($store->available($feedId, $manifest), 'metadata-only check accepts unchanged size before full verification');
    $check($store->open($feedId, $manifest) === null, 'same-size corruption fails full SHA-256 verification before serving bytes');
    $filesystem->write($objectPath, $xml, ['visibility' => 'private']);
    $restored = $store->open($feedId, $manifest);
    $check(is_resource($restored) && stream_get_contents($restored) === $xml, 'restored synthetic object again opens with its original hash');
    if (is_resource($restored)) {
        fclose($restored);
    }
    $report['shopware'] = Composer\InstalledVersions::getPrettyVersion('shopware/core');
    $report['php'] = PHP_VERSION;
} catch (Throwable $error) {
    $failure = $error;
} finally {
    foreach ([$snapshot, $restored] as $handle) {
        if (is_resource($handle)) {
            fclose($handle);
        }
    }
    if ($otherDb instanceof Connection) {
        if ($otherDb->isTransactionActive()) {
            $otherDb->rollBack();
        }
        $otherDb->close();
    }
    if ($started && $db instanceof Connection && $filesystem instanceof FilesystemOperator && is_string($feedId)) {
        try {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            $pointer = $db->fetchOne('SELECT manifest_path FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $feedId]);
            if (is_string($pointer) && in_array($pointer, $ownedManifests, true)) {
                $db->executeStatement('DELETE FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id) AND manifest_path=:path', ['id' => $feedId, 'path' => $pointer]);
            } elseif ($pointer !== false) {
                throw new RuntimeException('Refusing to remove an artifact pointer not owned by this storage test');
            }
            foreach ([$feedId, $unknownFeed] as $id) {
                if (!is_string($id) || !Uuid::isValid($id)) {
                    continue;
                }
                foreach ($filesystem->listContents(AtomicFeedStore::PREFIX.'/'.$id, false) as $item) {
                    if ($item->isFile() && !isset($initialPaths[$id][$item->path()])) {
                        $filesystem->delete($item->path());
                    }
                }
            }
            $check($db->fetchOne('SELECT manifest_path FROM stpi_bz_feed_artifact WHERE feed_id=UNHEX(:id)', ['id' => $feedId]) === false, 'cleanup restores fixture pointer to its initial unpublished state');
        } catch (Throwable $cleanupError) {
            $cleanupErrors[] = $cleanupError instanceof RuntimeException ? $cleanupError->getMessage() : 'Native storage cleanup failed';
        }
    }
    if ($kernel !== null) {
        $kernel->shutdown();
    }
}
$report['status'] = $failure === null && $cleanupErrors === [] ? 'passed' : 'failed';
$report['assertions'] = count($checks);
$report['checks'] = $checks;
$report['checkedAt'] = gmdate('c');
if ($failure !== null) {
    $report['errorClass'] = get_class($failure);
    $report['error'] = $failure instanceof IntegrationException ? $failure->errorCode : ($failure instanceof RuntimeException ? $failure->getMessage() : 'Native storage verification failed');
}
if ($cleanupErrors !== []) {
    $report['cleanupErrors'] = $cleanupErrors;
}
if (!is_dir(dirname($reportPath))) {
    mkdir(dirname($reportPath), 0700, true);
}
file_put_contents($reportPath, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);
echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
$status = $report['status'] === 'passed' ? 0 : 1;
if (defined('BAZARAKI_COVERAGE_IN_PROCESS') && BAZARAKI_COVERAGE_IN_PROCESS === true) {
    return $status;
}
exit($status);
