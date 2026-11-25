<?php

declare(strict_types=1);

// A dedicated native transport queue only; never consumes the shop's normal async queue.
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\GenerateFeedMessage;

try {
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !str_contains((string)getenv('MESSENGER_TRANSPORT_DSN'), 'queue_name=stpi_bazaraki_test')) {
        throw new RuntimeException('Dedicated test installation and native test queue acknowledgement required');
    }
    $mode = $argv[1] ?? '';
    if (!in_array($mode, ['prepare', 'check', 'prepare-failure', 'check-failure'], true)) {
        throw new RuntimeException('Expected prepare/check or prepare-failure/check-failure');
    }
    $shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
    chdir($shop);
    $loader = require $shop.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
    $kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $loader);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Doctrine\DBAL\Connection::class);
    if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
        throw new RuntimeException('Refusing a non-test database');
    }
    $fixture = json_decode((string)file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 32, JSON_THROW_ON_ERROR);
    $feedId = $fixture['feedId'];
    if ($db->fetchOne('SELECT name FROM stpi_bz_feed WHERE id = UNHEX(:id)', ['id' => $feedId]) !== 'Synthetic local validation feed') {
        throw new RuntimeException('Refusing a non-synthetic feed');
    }
    $api = $container->get(AdminController::class);
    $context = Context::createDefaultContext();
    $assertions = 0;
    $check = static function (bool $condition) use (&$assertions): void {
        ++$assertions;
        if (!$condition) {
            throw new RuntimeException('Queue assertion '.$assertions.' failed');
        }
    };
    $decode = static fn ($response): array => json_decode((string)$response->getContent(), true, 32, JSON_THROW_ON_ERROR);
    $statePath = $shop.'/var/bazaraki-queue-test.json';
    if (str_ends_with($mode, '-failure')) {
        if (!str_contains((string)getenv('MESSENGER_TRANSPORT_FAILURE_DSN'), 'queue_name=stpi_bazaraki_test_failed')) {
            throw new RuntimeException('Dedicated failure queue acknowledgement required');
        }
        $failureStatePath = $shop.'/var/bazaraki-queue-failure-test.json';
        if ($mode === 'prepare-failure') {
            $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name IN ('stpi_bazaraki_test','stpi_bazaraki_test_failed')") === 0);
            $check($decode($api->activeJob($feedId, $context)) === ['job' => null]);
            $queued = $decode($api->validate($feedId, $context));
            $check($queued['status'] === 'queued');
            $db->executeStatement("UPDATE stpi_bz_build SET report = JSON_SET(report, '$.configurationChanged', true) WHERE id = UNHEX(:id)", ['id' => $queued['jobId']]);
            file_put_contents($failureStatePath, json_encode(['jobId' => $queued['jobId'], 'prepareAssertions' => $assertions], JSON_THROW_ON_ERROR));
            chmod($failureStatePath, 0600);
            echo json_encode(['status' => 'queued_failure_worker_required', 'assertions' => $assertions, 'nativeTransportMessages' => 1], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        } else {
            $failureState = json_decode((string)file_get_contents($failureStatePath), true, 32, JSON_THROW_ON_ERROR);
            $failed = $decode($api->job($feedId, $failureState['jobId'], $context));
            $check($failed['status'] === 'failed' && $failed['error'] === 'job_configuration_changed');
            $check($decode($api->activeJob($feedId, $context)) === ['job' => null]);
            $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 0);
            $messages = $db->fetchAllAssociative("SELECT id, body, headers FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test_failed'");
            $check(count($messages) === 1);
            $messageBody = json_decode($messages[0]['body'], true, 32, JSON_THROW_ON_ERROR);
            $messageHeaders = json_decode($messages[0]['headers'], true, 32, JSON_THROW_ON_ERROR);
            $check(($messageHeaders['type'] ?? null) === GenerateFeedMessage::class && ($messageBody['jobId'] ?? null) === $failureState['jobId']);
            // Remove only this exact test message after confirming its type and job binding.
            $check($db->executeStatement("DELETE FROM messenger_messages WHERE id = :id AND queue_name = 'stpi_bazaraki_test_failed'", ['id' => $messages[0]['id']]) === 1);
            $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test_failed'") === 0);
            $reportPath = __DIR__.'/../../artifacts/queue-integration.json';
            $report = json_decode((string)file_get_contents($reportPath), true, 32, JSON_THROW_ON_ERROR);
            $report['assertions'] += $assertions + $failureState['prepareAssertions'];
            $report['nativeDeadLetter'] = ['status' => 'passed', 'queue' => 'dedicated stpi_bazaraki_test_failed', 'failedJobStatusPersisted' => true, 'configurationChangedRejectedBeforeProductWork' => true, 'ownMessageCleaned' => true];
            file_put_contents($reportPath, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
            unlink($failureStatePath);
            echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        }
        $kernel->shutdown();
        exit(0);
    }
    if ($mode === 'prepare') {
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 0);
        $active = $decode($api->activeJob($feedId, $context));
        if ($active['job'] !== null) {
            $api->cancelJob($feedId, $active['job']['jobId'], $context);
            $check($decode($api->job($feedId, $active['job']['jobId'], $context))['status'] === 'cancelled');
        }
        $beforeReports = (int)$db->fetchOne("SELECT COUNT(*) FROM stpi_bz_build WHERE feed_id = UNHEX(:feed) AND state = 'dry_run'", ['feed' => $feedId]);
        $response = $api->validate($feedId, $context);
        $queued = $decode($response);
        $check($response->getStatusCode() === 202 && $queued['status'] === 'queued');
        $check($queued['progress']['processed'] === 0);
        $check($response->headers->get('Cache-Control') === 'no-store, private');
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM stpi_bz_build WHERE feed_id = UNHEX(:feed) AND state = 'dry_run'", ['feed' => $feedId]) === $beforeReports);
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 1);
        $deduplicated = $decode($api->validate($feedId, $context));
        $check($deduplicated['jobId'] === $queued['jobId']);
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 1);
        $cancelled = $decode($api->cancelJob($feedId, $queued['jobId'], $context));
        $check($cancelled['status'] === 'cancelled' && $cancelled['cancelRequested'] === true);
        $check($decode($api->activeJob($feedId, $context)) === ['job' => null]);
        $real = $decode($api->validate($feedId, $context));
        $check($real['jobId'] !== $queued['jobId']);
        $container->get('messenger.default_bus')->dispatch(new GenerateFeedMessage($real['jobId']));
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 3);
        try {
            $api->generate($feedId, $context);
            throw new RuntimeException('Disabled publication was accepted');
        } catch (IntegrationException $exception) {
            $check($exception->errorCode === 'feed_disabled');
        }
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 3);
        $state = ['jobId' => $real['jobId'], 'cancelledJobId' => $queued['jobId'], 'beforeReports' => $beforeReports, 'prepareAssertions' => $assertions];
        file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR));
        chmod($statePath, 0600);
        echo json_encode(['status' => 'queued_worker_required', 'assertions' => $assertions, 'nativeTransportMessages' => 3], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    } else {
        $state = json_decode((string)file_get_contents($statePath), true, 32, JSON_THROW_ON_ERROR);
        $completed = $decode($api->job($feedId, $state['jobId'], $context));
        $check($completed['status'] === 'complete');
        $check($completed['kind'] === 'validate' && $completed['progress']['processed'] > 0);
        $check(isset($completed['result']['selected']) && $completed['result']['remoteState'] === null);
        $check($completed['result']['contractComplete'] === false);
        $check(!isset($completed['result']['ids'], $completed['result']['physicalItemIds'], $completed['result']['fingerprints'], $completed['leaseToken']));
        $check($decode($api->job($feedId, $state['cancelledJobId'], $context))['status'] === 'cancelled');
        $check($decode($api->activeJob($feedId, $context)) === ['job' => null]);
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'stpi_bazaraki_test'") === 0);
        $check((int)$db->fetchOne("SELECT COUNT(*) FROM stpi_bz_build WHERE feed_id = UNHEX(:feed) AND state = 'dry_run'", ['feed' => $feedId]) === $state['beforeReports'] + 1);
        // Two genuinely independent native DBAL sessions exercise claim fencing and lease takeover.
        $firstStore = new StPiBazarakiIntegration\Feed\FeedJobStore(StPiBazarakiIntegration\Feed\FeedJobStore::connection($db));
        $secondStore = new StPiBazarakiIntegration\Feed\FeedJobStore(StPiBazarakiIntegration\Feed\FeedJobStore::connection($db));
        $leaseJob = $firstStore->enqueue($feedId, 'validate');
        $check($secondStore->enqueue($feedId, 'validate')['id'] === $leaseJob['id']);
        $firstClaim = $firstStore->claim($leaseJob['id']);
        $check($firstClaim !== null && $firstClaim['state'] === 'job_running');
        $check($secondStore->claim($leaseJob['id']) === null);
        $db->executeStatement("UPDATE stpi_bz_build SET report = JSON_SET(report, '$.leaseUntil', 0) WHERE id = UNHEX(:id)", ['id' => $leaseJob['id']]);
        $secondClaim = $secondStore->claim($leaseJob['id']);
        $check($secondClaim !== null && $firstClaim['report']['leaseToken'] !== $secondClaim['report']['leaseToken']);
        $emptyProgress = ['processed' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0];
        try {
            $firstStore->progress($leaseJob['id'], $firstClaim['report']['leaseToken'], $emptyProgress);
            throw new RuntimeException('Stale lease accepted');
        } catch (IntegrationException $exception) {
            $check($exception->errorCode === 'job_lease_lost');
        }
        $secondStore->progress($leaseJob['id'], $secondClaim['report']['leaseToken'], ['processed' => 500, 'valid' => 490, 'invalid' => 5, 'excluded' => 5]);
        $check($firstStore->get($leaseJob['id'])['report']['progress']['processed'] === 500);
        $firstStore->deliveryFailed($leaseJob['id']);
        $check($secondStore->get($leaseJob['id'])['state'] === 'job_running');
        $firstStore->cancel($leaseJob['id'], $feedId);
        try {
            $secondStore->progress($leaseJob['id'], $secondClaim['report']['leaseToken'], $emptyProgress);
            throw new RuntimeException('Cancellation was ignored');
        } catch (IntegrationException $exception) {
            $check($exception->errorCode === 'job_cancelled');
        }
        $secondStore->finish($leaseJob['id'], 'cancelled', $secondClaim['report']['leaseToken']);
        $check($firstStore->claim($leaseJob['id']) === null);
        $changed = $firstStore->enqueue($feedId, 'validate');
        $claimed = $secondStore->claim($changed['id']);
        $db->executeStatement("UPDATE stpi_bz_build SET report = JSON_SET(report, '$.configurationChanged', true) WHERE id = UNHEX(:id)", ['id' => $changed['id']]);
        try {
            $secondStore->progress($changed['id'], $claimed['report']['leaseToken'], $emptyProgress);
            throw new RuntimeException('Changed configuration was accepted');
        } catch (IntegrationException $exception) {
            $check($exception->errorCode === 'job_configuration_changed');
        }
        $secondStore->finish($changed['id'], 'failed', $claimed['report']['leaseToken'], error: 'job_configuration_changed');
        $check($decode($api->activeJob($feedId, $context)) === ['job' => null]);
        $report = ['status' => 'passed', 'assertions' => $assertions + $state['prepareAssertions'], 'transport' => 'native Doctrine Messenger dedicated stpi_bazaraki_test queue', 'messagesConsumed' => 3, 'realBuilds' => 1, 'cancelledBuilds' => 1, 'duplicateDeliverySkipped' => true, 'independentDbalSessions' => 2, 'leaseTakeoverAndStaleWriterFenced' => true, 'progressVisibleAcrossSessions' => true, 'runningCancellationAndConfigurationChangeChecked' => true, 'shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'), 'php' => PHP_VERSION, 'remoteTests' => false];
        file_put_contents(__DIR__.'/../../artifacts/queue-integration.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
        unlink($statePath);
        echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    }
    $kernel->shutdown();
} catch (Throwable $exception) {
    fwrite(STDERR, str_starts_with($exception->getMessage(), 'Queue assertion ') ? $exception->getMessage().PHP_EOL : get_class($exception).': queue test failed'.PHP_EOL);
    exit(1);
}
