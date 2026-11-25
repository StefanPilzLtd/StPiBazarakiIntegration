<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\{AtomicFeedStore, FeedJobStore, FeedJobs, GenerateFeedMessage};

$kernel = null;
$db = null;
$private = null;
$feedId = null;
$failure = null;
$checks = [];
$created = false;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $checks[] = $label;
};
$expect = static function (string $code, callable $run) use ($check): void {
    try {
        $run();
        throw new RuntimeException('Expected '.$code);
    } catch (IntegrationException $exception) {
        $check($exception->errorCode === $code, $code);
    }
};
try {
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !str_contains((string)getenv('MESSENGER_TRANSPORT_DSN'), 'queue_name=stpi_bazaraki_test')) {
        throw new RuntimeException('Dedicated synthetic database and queue acknowledgement required');
    }
    $shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
    chdir($shop);
    $loader = require $shop.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
    $kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $loader);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Connection::class);
    if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
        throw new RuntimeException('Refusing a non-test database');
    }
    $fixture = json_decode((string)file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 32, JSON_THROW_ON_ERROR);
    $sourceFeed = $fixture['feedId'];
    $check($db->fetchOne('SELECT name FROM stpi_bz_feed WHERE id = UNHEX(:id) AND enabled = 0', ['id' => $sourceFeed]) === 'Synthetic local validation feed', 'known disabled synthetic source fixture');
    $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 0, 'dedicated queue initially empty');
    $feedId = Uuid::randomHex();
    $private = $container->get('shopware.filesystem.private');
    $prefix = AtomicFeedStore::PREFIX.'/'.$feedId;
    $check(iterator_count($private->listContents($prefix, false)) === 0, 'unique own private prefix starts empty');
    // Fixture only: a disabled row with no token or selected products, removed in finally.
    $db->executeStatement("INSERT INTO stpi_bz_feed (id,account_id,name,sales_channel_id,language_id,product_stream_id,enabled,settings,token_hash,created_at) SELECT UNHEX(:id),account_id,'Synthetic queue reliability fixture',sales_channel_id,language_id,NULL,0,settings,NULL,UTC_TIMESTAMP(3) FROM stpi_bz_feed WHERE id = UNHEX(:source)", ['id' => $feedId, 'source' => $sourceFeed]);
    $created = true;
    $other = FeedJobStore::connection($db);
    $third = FeedJobStore::connection($db);
    $store = new FeedJobStore($other);
    $observer = new FeedJobStore($third);
    $check($db->fetchOne('SELECT CONNECTION_ID()') !== $other->fetchOne('SELECT CONNECTION_ID()'), 'publication and status use different native sessions');
    $artifact = new AtomicFeedStore($private, $db);
    $otherArtifact = new AtomicFeedStore($private, $third);
    $write = static function (string $path): array {
        file_put_contents($path, '<synthetic-queue-reliability>local fixture only</synthetic-queue-reliability>');
        return ['ids' => ['synthetic-only'], 'valid' => 1];
    };
    $previous = $artifact->publish($feedId, $write);
    $job = $store->enqueue($feedId, 'generate');
    $claimed = $store->claim($job['id']);
    $lease = $claimed['report']['leaseToken'];
    $beforeCommit = static function () use ($store, $observer, $job, $lease, $feedId, $expect, $check): void {
        $store->progress($job['id'], $lease, ['processed' => 500, 'valid' => 498, 'invalid' => 1, 'excluded' => 1]);
        $store->beginCommit($job['id'], $lease);
        $expect('job_commit_in_progress', static fn () => $observer->cancel($job['id'], $feedId));
        $check($observer->get($job['id'])['report']['cancelRequested'] === false, 'late cancellation is never falsely accepted');
    };
    $complete = static function (array $manifest, Connection $main) use ($store, $observer, $job, $lease, $db, $check, $otherArtifact, $feedId, $previous): void {
        $store->completeOn($main, $job['id'], $lease, $manifest);
        $check($db->isTransactionActive(), 'completion executes inside native pointer transaction');
        $check($observer->get($job['id'])['state'] === 'job_running', 'independent session cannot see uncommitted completion');
        $check($otherArtifact->current($feedId) === $previous, 'independent session still reads old pointer before commit');
    };
    $expect('synthetic_rollback', static function () use ($artifact, $feedId, $write, $beforeCommit, $complete): void {
        $artifact->publish($feedId, $write, $beforeCommit, static function (array $manifest, Connection $main) use ($complete): void {
            $complete($manifest, $main);
            throw new IntegrationException('synthetic_rollback');
        });
    });
    $check($observer->get($job['id'])['state'] === 'job_running' && $otherArtifact->current($feedId) === $previous, 'native rollback preserves both old pointer and unfinished job');
    $committed = $artifact->publish($feedId, $write, $beforeCommit, $complete);
    $done = $observer->get($job['id']);
    $check($done['state'] === 'job_complete' && $otherArtifact->current($feedId) === $committed, 'completion and private pointer become visible together after native commit');
    $check($done['report']['progress']['processed'] === 500 && $done['report']['progress']['valid'] === 498, 'current locking read preserves independently committed progress despite older publication snapshot');
    $check($done['report']['result']['sha256'] === $committed['sha256'] && !isset($done['report']['result']['ids']), 'persisted result binds exact published hash without product identifiers');

    $jobs = $container->get(FeedJobs::class);
    $context = Context::createDefaultContext();
    $unsent = $store->enqueue($feedId, 'validate');
    $check(empty($unsent['report']['dispatched']), 'committed unsent fixture models crash before dispatch');
    $jobs->status($feedId, $unsent['id'], $context);
    $check($observer->get($unsent['id'])['report']['dispatched'] === true, 'status recovers and durably confirms previously unsent job');
    $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 1, 'unsent recovery really enters native Doctrine transport');
    $jobs->status($feedId, $unsent['id'], $context);
    $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 1, 'confirmed queued polling does not duplicate messages');
    $claimed = $store->claim($unsent['id']);
    $store->dispatchFailed($unsent['id']);
    $check($observer->get($unsent['id'])['state'] === 'job_running', 'late dispatch failure cannot overwrite a running lease');
    $db->executeStatement("UPDATE stpi_bz_build SET report = JSON_SET(report, '$.leaseUntil', 0) WHERE id = UNHEX(:id)", ['id' => $unsent['id']]);
    $jobs->status($feedId, $unsent['id'], $context);
    $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 2, 'expired running lease recovers through native transport');
    $jobs->status($feedId, $unsent['id'], $context);
    $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 2, 'expired recovery marker prevents polling queue growth');
    $db->executeStatement("UPDATE stpi_bz_build SET report = JSON_REMOVE(JSON_SET(report, '$.attempts', 3, '$.leaseUntil', 0), '$.recoveryDispatchedFor') WHERE id = UNHEX(:id)", ['id' => $unsent['id']]);
    $failed = $jobs->status($feedId, $unsent['id'], $context);
    $check($failed['status'] === 'failed' && $failed['error'] === 'job_lease_expired', 'third abandoned claim terminates with safe persisted error');
} catch (Throwable $exception) {
    $failure = $exception instanceof IntegrationException ? $exception->errorCode : ($exception instanceof RuntimeException ? $exception->getMessage() : 'native_queue_reliability_failed');
} finally {
    if ($db instanceof Connection && $created && is_string($feedId)) {
        try {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            $ownJobs = $db->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM stpi_bz_build WHERE feed_id = UNHEX(:feed)', ['feed' => $feedId]);
            foreach ($db->fetchAllAssociative("SELECT id,body,headers FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") as $message) {
                $body = json_decode($message['body'], true, 32, JSON_THROW_ON_ERROR);
                $headers = json_decode($message['headers'], true, 32, JSON_THROW_ON_ERROR);
                if (($headers['type'] ?? null) === GenerateFeedMessage::class && in_array($body['jobId'] ?? null, $ownJobs, true)) {
                    $db->executeStatement("DELETE FROM messenger_messages WHERE id = :id AND queue_name = 'stpi_bazaraki_test'", ['id' => $message['id']]);
                }
            }
            $db->executeStatement("DELETE FROM stpi_bz_feed WHERE id = UNHEX(:feed) AND name = 'Synthetic queue reliability fixture'", ['feed' => $feedId]);
            $private->deleteDirectory(AtomicFeedStore::PREFIX.'/'.$feedId);
            $check((int)$db->fetchOne('SELECT COUNT(*) FROM stpi_bz_feed WHERE id = UNHEX(:feed)', ['feed' => $feedId]) === 0, 'own synthetic configuration and cascading jobs cleaned');
            $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 0, 'only own native test messages removed and dedicated queue empty');
        } catch (Throwable) {
            $failure ??= 'native_queue_reliability_cleanup_failed';
        }
    }
    $kernel?->shutdown();
}
$report = ['status' => $failure === null ? 'passed' : 'failed', 'assertions' => count($checks), 'checks' => $checks, 'error' => $failure, 'scope' => 'three native database sessions; private Flysystem pointer and persistent job completion share one actual transaction; disabled synthetic fixture only', 'remoteTests' => false, 'checkedAt' => gmdate('c')];
file_put_contents(__DIR__.'/../../artifacts/queue-reliability.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
$status = $failure === null ? 0 : 1;
if (defined('BAZARAKI_COVERAGE_IN_PROCESS') && BAZARAKI_COVERAGE_IN_PROCESS === true) {
    return $status;
}
exit($status);
