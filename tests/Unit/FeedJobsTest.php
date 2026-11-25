<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\{CalculatedTaxCollection, TaxRuleCollection};
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
use Shopware\Core\Content\Product\SalesChannel\{SalesChannelProductCollection, SalesChannelProductEntity};
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\Framework\Event\NestedEventCollection;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Analytics\ProfitabilityCalculator;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\{ConfigurationService, ListingSelectionService};
use StPiBazarakiIntegration\Core\Content\{AccountEntity, FeedEntity, LocationEntity, MappingEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver, SubscriptionStatusService};
use StPiBazarakiIntegration\Feed\{FeedBuilder, FeedContract, FeedJobFailedSubscriber, FeedJobStore, FeedJobs, GenerateFeedHandler, GenerateFeedMessage, RemovalGuard, StreamingXmlWriter};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;
use Symfony\Component\Messenger\{Envelope, MessageBusInterface};
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\{RecoverableMessageHandlingException, UnrecoverableMessageHandlingException};

/** Real queue/domain services; the DB boundary models rows, not native locking/isolation. */
final class FeedJobsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/stpi-bz-jobs-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->directory);
    }

    public function testEnqueueDispatchesOnlyJobIdAndDeduplicatesAnActiveJob(): void
    {
        $fixture = $this->fixture();
        $first = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $again = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        self::assertSame($first, $again);
        self::assertSame('queued', $first['status']);
        self::assertSame(['processed' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0], $first['progress']);
        self::assertCount(1, $fixture['state']->rows);
        self::assertCount(1, $fixture['state']->messages);
        self::assertInstanceOf(GenerateFeedMessage::class, $fixture['state']->messages[0]);
        self::assertSame(['jobId' => $first['jobId']], get_object_vars($fixture['state']->messages[0]));
        self::assertNull($fixture['storage']->store->current($fixture['feed']->getId()), 'Queue acceptance must not execute publication.');
        self::assertSame([], $fixture['state']->reports);
    }

    public function testAdminReturnsNonCacheableTicketsAndSupportsPollAndCancel(): void
    {
        $fixture = $this->fixture();
        self::assertSame(['job' => null], json_decode($fixture['admin']->activeJob($fixture['feed']->getId(), $fixture['context'])->getContent(), true));
        $accepted = $fixture['admin']->validate($fixture['feed']->getId(), $fixture['context']);
        self::assertSame(202, $accepted->getStatusCode());
        self::assertTrue($accepted->headers->hasCacheControlDirective('no-store'));
        $job = json_decode($accepted->getContent(), true, 32, JSON_THROW_ON_ERROR);
        self::assertSame('queued', $job['status']);
        self::assertArrayNotHasKey('result', $job);
        $active = $fixture['admin']->activeJob($fixture['feed']->getId(), $fixture['context']);
        self::assertTrue($active->headers->hasCacheControlDirective('no-store'));
        self::assertSame($job, json_decode($active->getContent(), true)['job']);
        $poll = $fixture['admin']->job($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame(200, $poll->getStatusCode());
        self::assertTrue($poll->headers->hasCacheControlDirective('no-store'));
        self::assertSame($job, json_decode($poll->getContent(), true));
        $cancel = $fixture['admin']->cancelJob($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame(202, $cancel->getStatusCode());
        self::assertTrue($cancel->headers->hasCacheControlDirective('no-store'));
        self::assertSame('cancelled', json_decode($cancel->getContent(), true)['status']);
        self::assertSame(['job' => null], json_decode($fixture['admin']->activeJob($fixture['feed']->getId(), $fixture['context'])->getContent(), true));
        $generate = $fixture['admin']->generate($fixture['feed']->getId(), $fixture['context']);
        self::assertSame(202, $generate->getStatusCode());
        self::assertTrue($generate->headers->hasCacheControlDirective('no-store'));
        self::assertSame('generate', json_decode($generate->getContent(), true)['kind']);
        self::assertSame([], $fixture['state']->reports, 'Neither accepted endpoint performs work in its HTTP request.');
    }

    public function testDifferentJobKindsAreNotAccidentallyDeduplicated(): void
    {
        $fixture = $this->fixture();
        $validate = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $generate = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']);
        self::assertNotSame($validate['jobId'], $generate['jobId']);
        self::assertCount(2, $fixture['state']->messages);
    }

    public function testDispatchFailureLeavesAnExplicitFailedJobWithSafeCode(): void
    {
        $fixture = $this->fixture();
        $fixture['state']->dispatchError = new \RuntimeException('private queue credentials must not be exposed');
        $this->rejects('job_dispatch_failed', 503, fn () => $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']));
        $jobId = array_key_first($fixture['state']->rows);
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $jobId, $fixture['context']);
        self::assertSame('failed', $status['status']);
        self::assertSame('job_dispatch_failed', $status['error']);
        self::assertStringNotContainsString('credentials', json_encode($status, JSON_THROW_ON_ERROR));
    }

    public function testPreflightRejectsUnknownKindDisabledFeedAndUnknownOfficialContractBeforeQueueing(): void
    {
        $fixture = $this->fixture();
        $this->rejects('invalid_job_kind', 422, fn () => $fixture['jobs']->enqueue($fixture['feed']->getId(), 'delete', $fixture['context']));
        $fixture['feed']->setEnabled(false);
        $this->rejects('feed_disabled', 409, fn () => $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']));
        self::assertSame([], $fixture['state']->rows);
        self::assertSame([], $fixture['state']->messages);
        $official = $this->fixture(false);
        $this->rejects('official_xml_contract_missing', 503, fn () => $official['jobs']->enqueue($official['feed']->getId(), 'generate', $official['context']));
        self::assertSame([], $official['state']->rows);
        self::assertSame([], $official['state']->messages);
    }

    public function testQueuedCancellationCannotBeExecutedByLaterDelivery(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $cancelled = $fixture['jobs']->cancel($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('cancelled', $cancelled['status']);
        self::assertTrue($cancelled['cancelRequested']);
        (new GenerateFeedHandler($fixture['jobs']))(new GenerateFeedMessage($job['jobId']));
        self::assertSame('cancelled', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
        self::assertSame([], $fixture['state']->reports);
    }

    public function testWorkerCompletesValidationAndDuplicateDeliveryDoesNotRepeatWork(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $handler = new GenerateFeedHandler($fixture['jobs']);
        $handler(new GenerateFeedMessage($job['jobId']));
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('complete', $status['status']);
        self::assertSame(['remoteState' => null, 'selected' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0, 'contractComplete' => false, 'errors' => []], $status['result']);
        self::assertSame(['processed' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0], $status['progress']);
        self::assertCount(1, $fixture['state']->reports);
        self::assertSame('dry_run', $fixture['state']->reports[0]['state']);
        $handler(new GenerateFeedMessage($job['jobId']));
        self::assertCount(1, $fixture['state']->reports);
        self::assertNull($fixture['storage']->store->current($fixture['feed']->getId()));
    }

    public function testWorkerRechecksDisabledFeedAndMakesPermanentFailureExplicit(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']);
        $fixture['feed']->setEnabled(false);
        try {
            $fixture['jobs']->run($job['jobId']);
            self::fail('Disabled feed must not be published by a previously accepted job.');
        } catch (UnrecoverableMessageHandlingException $error) {
            self::assertSame('feed_disabled', $error->getMessage());
        }
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('failed', $status['status']);
        self::assertSame('feed_disabled', $status['error']);
        self::assertNull($fixture['storage']->store->current($fixture['feed']->getId()));
    }

    public function testWorkerRechecksCurrentPremiumEntitlementRatherThanSavedQueueAcceptance(): void
    {
        $fixture = $this->fixture();
        $fixture['purchases']->purchases = ['professional'];
        $fixture['feed']->setSettings(['titleTemplate' => '{{ name }}']);
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['purchases']->purchases = [];
        try {
            $fixture['jobs']->run($job['jobId']);
            self::fail('Expired entitlement must fail the worker.');
        } catch (UnrecoverableMessageHandlingException $error) {
            self::assertSame('entitlement_required', $error->getMessage());
        }
        self::assertSame('entitlement_required', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['error']);
    }

    public function testBusyPublicationRetriesTwiceThenBecomesTerminalInsteadOfLoopingForever(): void
    {
        $fixture = $this->fixture();
        $fixture['storage']->active = true;
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']);
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            try {
                $fixture['jobs']->run($job['jobId']);
                self::fail('Busy publication must not report success.');
            } catch (RecoverableMessageHandlingException $error) {
                self::assertLessThan(3, $attempt);
                self::assertSame('feed_build_running', $error->getMessage());
                self::assertGreaterThanOrEqual(1000, $error->getRetryDelay());
                self::assertSame('queued', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
            } catch (UnrecoverableMessageHandlingException $error) {
                self::assertSame(3, $attempt);
                self::assertSame('feed_build_running', $error->getMessage());
            }
        }
        self::assertSame('failed', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
        self::assertSame(3, json_decode($fixture['state']->rows[$job['jobId']]['report'], true)['attempts']);
    }

    public function testConfigurationChangeIsObservedByCheckpointAndFailsWithoutPublication(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $this->changeReport($fixture, $job['jobId'], ['configurationChanged' => true]);
        try {
            $fixture['jobs']->run($job['jobId']);
            self::fail('A changed configuration must not use the previous accepted job.');
        } catch (UnrecoverableMessageHandlingException $error) {
            self::assertSame('job_configuration_changed', $error->getMessage());
        }
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('failed', $status['status']);
        self::assertArrayNotHasKey('configurationChanged', $status);
        self::assertArrayNotHasKey('leaseToken', $status);
        self::assertSame([], $fixture['state']->reports);
    }

    public function testStatusIsFeedScopedAndDoesNotExposeAnotherFeedsJob(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['state']->rows[$job['jobId']]['feedId'] = str_repeat('f', 32);
        $this->rejects('job_not_found', 404, fn () => $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
        $this->rejects('job_not_found', 404, fn () => $fixture['jobs']->cancel($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
    }

    public function testPublicProjectionIncludesOnlyCountersAndSafeErrorsNeverInternalMetadata(): void
    {
        $row = ['id' => str_repeat('1', 32), 'feedId' => str_repeat('2', 32), 'state' => 'job_failed', 'report' => ['kind' => 'generate', 'leaseToken' => 'private lease', 'leaseUntil' => 123456, 'attempts' => 3, 'configurationChanged' => true, 'cancelRequested' => true, 'progress' => ['processed' => -10, 'valid' => 2, 'invalid' => 1, 'excluded' => 0, 'product' => 'private title'], 'error' => 'SQL password=private', 'result' => ['ids' => ['private external id'], 'physicalItemIds' => ['private product id'], 'fingerprints' => ['private fingerprint'], 'file' => 'private.xml', 'previousFile' => 'private-old.xml', 'remoteState' => 'published', 'selected' => 3, 'valid' => 2, 'invalid' => 1, 'bytes' => 1024, 'sha256' => str_repeat('a', 64), 'errors' => ['missing_images' => 1, 'URL:https://private.invalid/token' => 1]]]];
        $status = FeedJobs::project($row);
        self::assertSame(['processed' => 0, 'valid' => 2, 'invalid' => 1, 'excluded' => 0], $status['progress']);
        self::assertSame('job_execution_failed', $status['error']);
        self::assertNull($status['result']['remoteState']);
        self::assertSame(['missing_images' => 1, 'job_execution_failed' => 1], $status['result']['errors']);
        self::assertSame(str_repeat('a', 64), $status['result']['sha256']);
        foreach (['leaseToken', 'leaseUntil', 'attempts', 'configurationChanged', 'ids', 'physicalItemIds', 'fingerprints', 'file', 'previousFile'] as $key) {
            self::assertArrayNotHasKey($key, $status);
            self::assertArrayNotHasKey($key, $status['result']);
        }
        self::assertStringNotContainsString('private', json_encode($status, JSON_THROW_ON_ERROR));
    }

    public function testSafeResultBoundsErrorsAndRejectsWrongTypesOrUntrustedHashes(): void
    {
        $errors = [];
        for ($index = 0; $index < 150; ++$index) {
            $errors['synthetic_'.$index] = $index;
        }
        $result = FeedJobs::safeResult(['selected' => '4', 'valid' => -2, 'excluded' => 2.5, 'contractComplete' => 'yes', 'sha256' => '../private/file', 'errors' => $errors]);
        self::assertArrayNotHasKey('selected', $result);
        self::assertArrayNotHasKey('excluded', $result);
        self::assertArrayNotHasKey('contractComplete', $result);
        self::assertArrayNotHasKey('sha256', $result);
        self::assertSame(0, $result['valid']);
        self::assertCount(100, $result['errors']);
        self::assertSame('safe_error_123', FeedJobs::safeError('safe_error_123'));
        self::assertSame('job_execution_failed', FeedJobs::safeError(str_repeat('a', 81)));
        self::assertSame(['missing_attribute' => 5], FeedJobs::safeResult(['errors' => ['missing_attribute:condition' => 2, 'missing_attribute:private_field' => 3]])['errors']);
    }

    public function testStoreLeaseCannotBeClaimedTwiceAndWrongLeaseCannotChangeProgress(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        self::assertSame('job_running', $claimed['state']);
        self::assertNull($fixture['store']->claim($job['jobId']));
        $this->rejects('job_lease_lost', 409, fn () => $fixture['store']->progress($job['jobId'], 'wrong lease', ['processed' => 500, 'valid' => 500, 'invalid' => 0, 'excluded' => 0]));
        $progress = ['processed' => 500, 'valid' => 490, 'invalid' => 5, 'excluded' => 5];
        $fixture['store']->progress($job['jobId'], $claimed['report']['leaseToken'], $progress);
        self::assertSame($progress, $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['progress']);
    }

    public function testExpiredLeaseCanBeReclaimedWhileOldLeaseLosesWritePermission(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $old = $fixture['store']->claim($job['jobId']);
        $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - 1]);
        $new = $fixture['store']->claim($job['jobId']);
        self::assertNotSame($old['report']['leaseToken'], $new['report']['leaseToken']);
        self::assertSame(2, $new['report']['attempts']);
        $this->rejects('job_lease_lost', 409, fn () => $fixture['store']->finish($job['jobId'], 'complete', $old['report']['leaseToken'], ['valid' => 100]));
        self::assertSame('running', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
    }

    public function testRunningCancellationIsObservedAtNextCheckpointAndKeepsCounters(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        $progress = ['processed' => 500, 'valid' => 490, 'invalid' => 5, 'excluded' => 5];
        $fixture['store']->progress($job['jobId'], $claimed['report']['leaseToken'], $progress);
        $status = $fixture['jobs']->cancel($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('running', $status['status']);
        self::assertTrue($status['cancelRequested']);
        $this->rejects('job_cancelled', 409, fn () => $fixture['store']->progress($job['jobId'], $claimed['report']['leaseToken'], $progress));
        self::assertSame($progress, $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['progress']);
    }

    public function testPluginDeactivationIsObservedAtCheckpoint(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        $fixture['state']->pluginActive = false;
        $this->rejects('plugin_inactive', 409, fn () => $fixture['store']->progress($job['jobId'], $claimed['report']['leaseToken'], ['processed' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0]));
    }

    public function testInvalidStoredReportFailsClosedWithoutExposingRawPayload(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['state']->rows[$job['jobId']]['report'] = '{private broken JSON';
        $this->rejects('job_storage_unavailable', 503, fn () => $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
        $fixture['state']->rows[$job['jobId']]['report'] = json_encode(['kind' => 'delete'], JSON_THROW_ON_ERROR);
        $this->rejects('job_storage_unavailable', 503, fn () => $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
    }

    public function testDeliveryFailureBecomesTerminalAndCannotOverwriteAnAlreadyCompletedJob(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['jobs']->deliveryFailed($job['jobId']);
        self::assertSame('job_delivery_failed', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['error']);
        $complete = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['jobs']->run($complete['jobId']);
        $fixture['jobs']->deliveryFailed($complete['jobId']);
        self::assertSame('complete', $fixture['jobs']->status($fixture['feed']->getId(), $complete['jobId'], $fixture['context'])['status']);
    }

    public function testNativeDatabaseErrorIsTranslatedToSafeUnavailableCode(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['state']->databaseError = new class ('private database password') extends \RuntimeException implements \Doctrine\DBAL\Exception {};
        $this->rejects('job_storage_unavailable', 503, fn () => $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
    }

    public function testDeliveryFailureCannotOverwriteAnotherWorkersLiveLease(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        $fixture['jobs']->deliveryFailed($job['jobId']);
        $stored = $fixture['store']->get($job['jobId']);
        self::assertSame('job_running', $stored['state']);
        self::assertSame($claimed['report']['leaseToken'], $stored['report']['leaseToken']);
        self::assertArrayNotHasKey('error', $stored['report']);
        $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - 1]);
        $fixture['jobs']->deliveryFailed($job['jobId']);
        self::assertSame('job_delivery_failed', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['error']);
    }

    public function testFailureSubscriberWaitsForRetryDecisionAndIgnoresUnrelatedMessages(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $subscriber = new FeedJobFailedSubscriber($fixture['jobs']);
        self::assertSame([WorkerMessageFailedEvent::class => ['failed', -200]], FeedJobFailedSubscriber::getSubscribedEvents());
        $retry = new WorkerMessageFailedEvent(new Envelope(new GenerateFeedMessage($job['jobId'])), 'async', new \RuntimeException('synthetic retryable delivery'));
        $retry->setForRetry();
        $subscriber->failed($retry);
        self::assertSame('queued', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
        $subscriber->failed(new WorkerMessageFailedEvent(new Envelope(new \stdClass()), 'async', new \RuntimeException('unrelated delivery')));
        self::assertSame('queued', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
        $subscriber->failed(new WorkerMessageFailedEvent(new Envelope(new GenerateFeedMessage($job['jobId'])), 'async', new \RuntimeException('private queue details')));
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('failed', $status['status']);
        self::assertSame('job_delivery_failed', $status['error']);
        self::assertStringNotContainsString('private', json_encode($status, JSON_THROW_ON_ERROR));
    }

    public function testPersistedButUndispatchedJobCanRecoverThroughEnqueueOrStatusOrActivePoll(): void
    {
        foreach (['enqueue', 'status', 'active'] as $recovery) {
            $fixture = $this->fixture();
            // Models a process stopping after the committed row and before bus dispatch.
            $persisted = $fixture['store']->enqueue($fixture['feed']->getId(), 'validate');
            self::assertSame([], $fixture['state']->messages);
            if ($recovery === 'enqueue') {
                $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
            } elseif ($recovery === 'status') {
                $job = $fixture['jobs']->status($fixture['feed']->getId(), $persisted['id'], $fixture['context']);
            } else {
                $job = $fixture['jobs']->active($fixture['feed']->getId(), $fixture['context'])['job'];
            }
            self::assertSame($persisted['id'], $job['jobId']);
            self::assertCount(1, $fixture['state']->rows);
            self::assertCount(1, $fixture['state']->messages);
            self::assertTrue($fixture['store']->get($persisted['id'])['report']['dispatched']);
            $fixture['jobs']->status($fixture['feed']->getId(), $persisted['id'], $fixture['context']);
            self::assertCount(1, $fixture['state']->messages, 'Confirmed dispatch must not be repeated by ordinary polling.');
            self::assertArrayNotHasKey('dispatched', $job);
        }
    }

    public function testAmbiguousDispatchFailureCannotOverwriteAWorkerThatAlreadyClaimedTheJob(): void
    {
        $fixture = $this->fixture();
        $fixture['state']->onDispatch = static function (GenerateFeedMessage $message) use ($fixture): void {
            $fixture['store']->claim($message->jobId);
            throw new \RuntimeException('transport accepted delivery before returning an ambiguous error');
        };
        $this->rejects('job_dispatch_failed', 503, fn () => $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']));
        $jobId = array_key_first($fixture['state']->rows);
        $stored = $fixture['store']->get($jobId);
        self::assertSame('job_running', $stored['state']);
        self::assertNotEmpty($stored['report']['leaseToken']);
        self::assertArrayNotHasKey('error', $stored['report']);
    }

    public function testRetryDuringAnotherLiveLeaseWaitsInsteadOfAcknowledgingAndLosingTheJob(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        try {
            $fixture['jobs']->run($job['jobId']);
            self::fail('A short transport retry during the existing lease must not be acknowledged.');
        } catch (RecoverableMessageHandlingException $error) {
            self::assertSame('job_lease_active', $error->getMessage());
            self::assertGreaterThanOrEqual(895000, $error->getRetryDelay());
        }
        self::assertSame($claimed['report']['leaseToken'], $fixture['store']->get($job['jobId'])['report']['leaseToken']);
        self::assertSame([], $fixture['state']->reports);
        $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - 1]);
        $fixture['jobs']->run($job['jobId']);
        self::assertSame('complete', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
    }

    public function testCommitBarrierRejectsLateCancellationBeforePublishingThePointer(): void
    {
        $fixture = $this->fixture(true, true);
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']);
        $barriers = 0;
        $fixture['storage']->beforePointerWrite = function () use ($fixture, $job, &$barriers): void {
            ++$barriers;
            $stored = $fixture['store']->get($job['jobId']);
            self::assertTrue($stored['report']['commitStarted']);
            self::assertNull($fixture['storage']->store->current($fixture['feed']->getId()), 'The published pointer has not yet changed.');
            $this->rejects('job_commit_in_progress', 409, fn () => $fixture['jobs']->cancel($fixture['feed']->getId(), $job['jobId'], $fixture['context']));
            self::assertFalse($fixture['store']->get($job['jobId'])['report']['cancelRequested']);
        };
        $fixture['jobs']->run($job['jobId']);
        self::assertSame(1, $barriers);
        $manifest = $fixture['storage']->store->current($fixture['feed']->getId());
        self::assertNotNull($manifest);
        self::assertSame(1, $manifest['valid']);
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('complete', $status['status']);
        self::assertSame($manifest['sha256'], $status['result']['sha256']);
        self::assertArrayNotHasKey('commitStarted', $status);
        self::assertFalse($status['cancelRequested']);
    }

    public function testCancellationBeforeCommitBarrierStillWinsAndCannotBecomeComplete(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $claimed = $fixture['store']->claim($job['jobId']);
        $fixture['jobs']->cancel($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        $this->rejects('job_cancelled', 409, fn () => $fixture['store']->beginCommit($job['jobId'], $claimed['report']['leaseToken']));
        self::assertFalse($fixture['store']->get($job['jobId'])['report']['commitStarted']);
        self::assertNull($fixture['storage']->store->current($fixture['feed']->getId()));
    }

    public function testExpiredOrphanCanRecoverFromStatusWithoutItsOriginalMessageAndPollsDoNotFloodQueue(): void
    {
        $fixture = $this->fixture();
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
        $fixture['store']->claim($job['jobId']);
        // Models a crashed worker and a lost original transport delivery.
        $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - 2]);
        self::assertCount(1, $fixture['state']->messages);
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('running', $status['status']);
        self::assertCount(2, $fixture['state']->messages);
        self::assertSame($job['jobId'], $fixture['state']->messages[1]->jobId);
        $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        $fixture['jobs']->active($fixture['feed']->getId(), $fixture['context']);
        self::assertCount(2, $fixture['state']->messages, 'Repeated polling dispatches only one recovery for the expired lease.');
        $fixture['jobs']->run($fixture['state']->messages[1]->jobId);
        self::assertSame('complete', $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context'])['status']);
    }

    public function testThirdExpiredClaimBecomesTerminalThroughStatusActiveOrExplicitEnqueue(): void
    {
        foreach (['status', 'active', 'enqueue'] as $recovery) {
            $fixture = $this->fixture();
            $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
            for ($attempt = 1; $attempt <= 3; ++$attempt) {
                $claimed = $fixture['store']->claim($job['jobId']);
                self::assertSame($attempt, $claimed['report']['attempts']);
                $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - $attempt]);
            }
            if ($recovery === 'status') {
                $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
                self::assertSame('failed', $status['status']);
                self::assertSame('job_lease_expired', $status['error']);
            } elseif ($recovery === 'active') {
                self::assertSame(['job' => null], $fixture['jobs']->active($fixture['feed']->getId(), $fixture['context']));
            } else {
                $this->rejects('job_lease_expired', 409, fn () => $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']));
            }
            $stored = $fixture['store']->get($job['jobId']);
            self::assertSame('job_failed', $stored['state']);
            self::assertSame('job_lease_expired', $stored['report']['error']);
            self::assertArrayNotHasKey('leaseToken', $stored['report']);
            self::assertCount(1, $fixture['state']->messages, 'A terminal expired job must not schedule another recovery.');
        }
    }

    public function testHistoryWriteFailureAfterAtomicPublicationCannotTurnCompletedJobIntoFailure(): void
    {
        $fixture = $this->fixture(true, true);
        $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'generate', $fixture['context']);
        $fixture['state']->reportError = new \RuntimeException('private history writer failed after commit');
        $fixture['jobs']->run($job['jobId']);
        $manifest = $fixture['storage']->store->current($fixture['feed']->getId());
        self::assertNotNull($manifest);
        $status = $fixture['jobs']->status($fixture['feed']->getId(), $job['jobId'], $fixture['context']);
        self::assertSame('complete', $status['status']);
        self::assertSame($manifest['sha256'], $status['result']['sha256']);
        self::assertArrayNotHasKey('error', $status);
        self::assertStringNotContainsString('private', json_encode($status, JSON_THROW_ON_ERROR));
    }

    public function testSchedulerRecoveryFindsBothKindsEvenWhenOneIsNotTheLatestJob(): void
    {
        $fixture = $this->fixture();
        $generate = $fixture['store']->enqueue($fixture['feed']->getId(), 'generate');
        $validate = $fixture['store']->enqueue($fixture['feed']->getId(), 'validate');
        self::assertSame($validate['id'], $fixture['store']->active($fixture['feed']->getId())['id']);
        self::assertSame($generate['id'], $fixture['store']->active($fixture['feed']->getId(), 'generate')['id']);
        self::assertSame($validate['id'], $fixture['store']->active($fixture['feed']->getId(), 'validate')['id']);
        $fixture['feed']->setEnabled(false);
        $fixture['jobs']->recover($fixture['feed']->getId());
        self::assertCount(2, $fixture['state']->messages);
        self::assertEqualsCanonicalizing([$generate['id'], $validate['id']], array_map(static fn (GenerateFeedMessage $message): string => $message->jobId, $fixture['state']->messages));
        $fixture['jobs']->recover($fixture['feed']->getId());
        self::assertCount(2, $fixture['state']->messages, 'Scheduler recovery does not repeat confirmed dispatches.');
    }

    public function testFourthClaimCannotRestartACrashedJobThroughDirectClaimOrWorkerDelivery(): void
    {
        foreach (['claim', 'run'] as $delivery) {
            $fixture = $this->fixture();
            $job = $fixture['jobs']->enqueue($fixture['feed']->getId(), 'validate', $fixture['context']);
            for ($attempt = 1; $attempt <= 3; ++$attempt) {
                $claimed = $fixture['store']->claim($job['jobId']);
                self::assertSame($attempt, $claimed['report']['attempts']);
                $this->changeReport($fixture, $job['jobId'], ['leaseUntil' => time() - 1]);
            }
            if ($delivery === 'claim') {
                self::assertNull($fixture['store']->claim($job['jobId']));
            } else {
                $fixture['jobs']->run($job['jobId']);
            }
            $stored = $fixture['store']->get($job['jobId']);
            self::assertSame('job_failed', $stored['state']);
            self::assertSame('job_lease_expired', $stored['report']['error']);
            self::assertSame(3, $stored['report']['attempts']);
            self::assertSame([], $fixture['state']->reports);
        }
    }

    private function rejects(string $code, int $status, callable $action): void
    {
        try {
            $action();
            self::fail('Expected '.$code);
        } catch (IntegrationException $error) {
            self::assertSame($code, $error->errorCode);
            self::assertSame($status, $error->httpStatus);
        }
    }

    /** @param array<string,mixed> $fixture @param array<string,mixed> $change */
    private function changeReport(array $fixture, string $jobId, array $change): void
    {
        $report = json_decode($fixture['state']->rows[$jobId]['report'], true, 32, JSON_THROW_ON_ERROR);
        $fixture['state']->rows[$jobId]['report'] = json_encode([...$report, ...$change], JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    private function fixture(bool $syntheticContract = true, bool $withProduct = false): array
    {
        $state = (object)['rows' => [], 'messages' => [], 'reports' => [], 'pluginActive' => true, 'feedExists' => true, 'dispatchError' => null, 'databaseError' => null, 'onDispatch' => null, 'reportError' => null];
        $context = Context::createDefaultContext();
        $feed = new FeedEntity();
        $feed->setId(str_repeat('a', 32));
        $feed->setAccountId(str_repeat('b', 32));
        $feed->setSalesChannelId(str_repeat('c', 32));
        $feed->setLanguageId(str_repeat('d', 32));
        $feed->setEnabled(true);
        $feed->setSettings(['businessApproved' => true, 'imageReviewed' => true, 'ownershipConfirmed' => true]);
        $account = new AccountEntity();
        $account->setId($feed->getAccountId());
        $nativeProducts = new SalesChannelProductCollection();
        $mapping = new MappingEntity();
        $mapping->setId(str_repeat('2', 32));
        $mapping->setFeedId($feed->getId());
        $mapping->setShopwareCategoryId(str_repeat('1', 32));
        $mapping->setBazarakiCategory('263');
        $mapping->setAttributes(['condition' => ['source' => 'static', 'value' => '2']]);
        $location = new LocationEntity();
        $location->setId(str_repeat('6', 32));
        $location->setAccountId($feed->getAccountId());
        $location->setDistrict((string)array_key_first(Taxonomy::bundled()->all()['districts']));
        if ($withProduct) {
            $feed->setSettings([...$feed->getSettings(), 'locationId' => $location->getId()]);
            $product = new SalesChannelProductEntity();
            $product->setId(str_repeat('e', 32));
            $product->setProductNumber('BZ-JOB-COMMIT');
            $product->setTranslated(['name' => 'Synthetic job commit laptop', 'description' => 'Synthetic valid product for the controlled commit boundary.']);
            $product->setActive(true);
            $product->setStock(5);
            $product->setMinPurchase(1);
            $product->setCategoryIds([$mapping->getShopwareCategoryId()]);
            $product->setCalculatedPrice(new CalculatedPrice(100, 100, new CalculatedTaxCollection(), new TaxRuleCollection()));
            $image = new MediaEntity();
            $image->setId(str_repeat('3', 32));
            $image->setUrl('https://cdn.example.com/synthetic-job-commit.jpg');
            $image->setPrivate(false);
            $cover = new ProductMediaEntity();
            $cover->setId($image->getId());
            $cover->setMedia($image);
            $cover->setPosition(0);
            $product->setCover($cover);
            $nativeProducts->add($product);
        }
        $repositories = [];
        foreach (['feed' => new EntityCollection([$feed]), 'account' => new EntityCollection([$account]), 'mapping' => new EntityCollection([$mapping]), 'override' => new EntityCollection(), 'location' => new EntityCollection([$location])] as $name => $entities) {
            $repository = $this->createMock(EntityRepository::class);
            $repository->method('search')->willReturnCallback(static fn (Criteria $criteria, Context $context): EntitySearchResult => new EntitySearchResult($entities->first()?->getApiAlias() ?? $name, $entities->count(), $entities, null, $criteria, $context));
            $repositories[$name] = $repository;
        }
        $repositories['build'] = $this->createMock(EntityRepository::class);
        $repositories['build']->method('create')->willReturnCallback(static function (array $rows) use ($state, $context): EntityWrittenContainerEvent {
            if ($state->reportError !== null) {
                throw $state->reportError;
            }
            $state->reports = [...$state->reports, ...$rows];
            return new EntityWrittenContainerEvent($context, new NestedEventCollection(), []);
        });
        $configDb = $this->createMock(Connection::class);
        $configDb->method('fetchFirstColumn')->willReturnCallback(static fn (): array => $nativeProducts->getIds());
        $purchases = new MutablePurchases();
        $entitlements = new EntitlementService($purchases, new FeatureDependencyResolver());
        $guard = new FeatureAccessGuard($entitlements);
        $taxonomy = Taxonomy::bundled();
        $config = new ConfigurationService($repositories, $configDb, $guard, $taxonomy, new FeedToken());
        $salesContext = $this->createMock(SalesChannelContext::class);
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $salesContext->method('getCurrency')->willReturn($currency);
        $salesContext->method('getTaxState')->willReturn('gross');
        $contexts = $this->createMock(AbstractSalesChannelContextFactory::class);
        $contexts->method('create')->willReturn($salesContext);
        $productRepository = $this->createMock(SalesChannelRepository::class);
        $productRepository->method('search')->willReturnCallback(static function (Criteria $criteria, SalesChannelContext $sales) use ($nativeProducts, $context): EntitySearchResult {
            $batch = $nativeProducts->filter(static fn ($product): bool => in_array($product->getId(), $criteria->getIds(), true));
            return new EntitySearchResult($batch->first()?->getApiAlias() ?? 'sales_channel_product', $batch->count(), $batch, null, $criteria, $context);
        });
        $products = new ProductCatalog($productRepository, $contexts, $this->createMock(AbstractProductStreamBuilder::class), $config, new AvailabilityPolicy(), new ListingValidator($taxonomy), new PriceStrategy($guard), new TextTemplate($guard), $guard);
        $storage = new UnitStorageFixture($this->directory.'/'.bin2hex(random_bytes(8)), $this->createMock(Connection::class));
        $contract = $syntheticContract ? new FeedContract('synthetic-jobs-test-only', 'urn:stpi:synthetic-jobs-test-only', 'synthetic_items', 'synthetic_item', ['externalId' => 'test_id', 'category' => 'test_category', 'title' => 'test_title', 'description' => 'test_description', 'price' => 'test_price', 'district' => 'test_district'], 'test_images', 'test_image') : FeedContract::bundled();
        $builder = new FeedBuilder($config, $products, $storage->store, new StreamingXmlWriter(), new RemovalGuard(), $contract);
        $database = $this->createMock(Connection::class);
        $database->method('transactional')->willReturnCallback(static function (callable $action) use ($database, $state): mixed {
            $before = $state->rows;
            try {
                return $action($database);
            } catch (\Throwable $error) {
                $state->rows = $before;
                throw $error;
            }
        });
        $database->method('fetchOne')->willReturnCallback(static function (string $sql, array $parameters = []) use ($state, $feed): mixed {
            if (str_contains($sql, 'SELECT active FROM plugin')) {
                return $state->pluginActive ? 1 : 0;
            }
            if (str_contains($sql, 'FROM stpi_bz_feed')) {
                return $state->feedExists ? hex2bin($feed->getId()) : false;
            }
            return isset($state->rows[$parameters['id'] ?? '']) ? hex2bin($parameters['id']) : false;
        });
        $database->method('fetchAssociative')->willReturnCallback(static function (string $sql, array $parameters) use ($state): array|false {
            if ($state->databaseError !== null) {
                throw $state->databaseError;
            }
            if (isset($parameters['id'])) {
                return $state->rows[$parameters['id']] ?? false;
            }
            foreach (array_reverse($state->rows, true) as $row) {
                $report = json_decode($row['report'], true);
                if ($row['feedId'] === $parameters['feed'] && in_array($row['state'], ['job_queued', 'job_running'], true) && (!isset($parameters['kind']) || $report['kind'] === $parameters['kind'])) {
                    return $row;
                }
            }
            return false;
        });
        $database->method('executeStatement')->willReturnCallback(static function (string $sql, array $parameters) use ($state): int {
            if (str_starts_with($sql, 'INSERT INTO stpi_bz_build')) {
                $state->rows[$parameters['id']] = ['id' => $parameters['id'], 'feedId' => $parameters['feed'], 'state' => 'job_queued', 'report' => $parameters['report']];
            } elseif (str_contains($sql, "JSON_EXTRACT(report, '$.configurationChanged')")) {
                foreach ($state->rows as &$row) {
                    $report = json_decode($row['report'], true, 32, JSON_THROW_ON_ERROR);
                    if ($row['feedId'] === $parameters['feed'] && in_array($row['state'], ['job_queued', 'job_running'], true) && ($report['configurationChanged'] ?? false) === true) {
                        $row['state'] = 'job_failed';
                        $report['error'] = 'job_configuration_changed';
                        $row['report'] = json_encode($report, JSON_THROW_ON_ERROR);
                    }
                }
                unset($row);
            } elseif (str_starts_with($sql, 'UPDATE stpi_bz_build')) {
                $state->rows[$parameters['id']]['state'] = $parameters['state'];
                $state->rows[$parameters['id']]['report'] = $parameters['report'];
            } else {
                throw new \LogicException('Unexpected unit storage SQL');
            }
            return 1;
        });
        // The actual AtomicFeedStore callback receives its own publication connection.
        // Forward modeled job rows on that connection to the shared row boundary;
        // native transaction/rollback isolation remains an integration-test concern.
        $storage->connection->method('fetchAssociative')->willReturnCallback(static fn (string $sql, array $parameters): array|false => $database->fetchAssociative($sql, $parameters));
        $storage->statementFallback = static fn (string $sql, array $parameters): int => $database->executeStatement($sql, $parameters);
        $store = new FeedJobStore($database);
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use ($state): Envelope {
            if ($state->onDispatch !== null) {
                ($state->onDispatch)($message);
            }
            if ($state->dispatchError !== null) {
                throw $state->dispatchError;
            }
            $state->messages[] = $message;
            return new Envelope($message);
        });
        $jobs = new FeedJobs($config, $builder, $store, $bus);
        $selection = new ListingSelectionService($config, $configDb, $guard, $this->createMock(EntityRepository::class));
        $admin = new AdminController($config, $products, $jobs, $taxonomy, new SubscriptionStatusService($entitlements), new PriceStrategy($guard), new TextTemplate($guard), new ProfitabilityCalculator($guard), $selection);
        return compact('jobs', 'store', 'state', 'feed', 'context', 'storage', 'purchases', 'admin', 'database');
    }
}
