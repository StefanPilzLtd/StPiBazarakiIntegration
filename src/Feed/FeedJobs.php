<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;
use Symfony\Component\Messenger\Exception\{RecoverableMessageHandlingException, UnrecoverableMessageHandlingException};
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class FeedJobs
{
    public function __construct(private ConfigurationService $config, private FeedBuilder $builder, private FeedJobStore $store, private MessageBusInterface $bus)
    {
    }

    /** @return array<string,mixed> */
    public function enqueue(string $feedId, string $kind, Context $context): array
    {
        if (!in_array($kind, ['validate', 'generate'], true)) {
            throw new IntegrationException('invalid_job_kind');
        }
        $this->builder->preflight($feedId, $context, $kind === 'validate');
        $row = $this->store->enqueue($feedId, $kind);
        $this->dispatch($row);
        $current = $this->store->get($row['id']);
        if ($current['state'] === 'job_failed' && ($current['report']['error'] ?? '') === 'job_lease_expired') {
            throw new IntegrationException('job_lease_expired', 409);
        }
        return self::project($row);
    }

    /** @return array<string,mixed> */
    public function status(string $feedId, string $jobId, Context $context): array
    {
        $this->config->feed($feedId, $context);
        $row = $this->store->get($jobId, $feedId);
        $this->dispatch($row);
        return self::project($this->store->get($jobId, $feedId));
    }

    /** @return array<string,mixed> */
    public function active(string $feedId, Context $context): array
    {
        $this->config->feed($feedId, $context);
        $job = $this->store->active($feedId);
        if ($job !== null) {
            $this->dispatch($job);
        }
        $job = $this->store->active($feedId);
        return ['job' => $job === null ? null : self::project($job)];
    }

    public function recover(string $feedId): void
    {
        foreach (['validate', 'generate'] as $kind) {
            $row = $this->store->active($feedId, $kind);
            if ($row !== null) {
                $this->dispatch($row);
            }
        }
    }

    /** @return array<string,mixed> */
    public function cancel(string $feedId, string $jobId, Context $context): array
    {
        $this->config->feed($feedId, $context);
        return self::project($this->store->cancel($jobId, $feedId));
    }

    public function run(string $jobId): void
    {
        try {
            $row = $this->store->claim($jobId);
        } catch (IntegrationException $exception) {
            if ($exception->errorCode === 'job_not_found') {
                return;
            }
            throw $exception;
        }
        if ($row === null) {
            $existing = $this->store->get($jobId);
            if ($existing['state'] === 'job_running') {
                $delay = max(1000, ((int)($existing['report']['leaseUntil'] ?? 0) - time()) * 1000);
                throw new RecoverableMessageHandlingException('job_lease_active', retryDelay: $delay);
            }
            return;
        }
        $lease = $row['report']['leaseToken'];
        try {
            $result = $this->builder->build($row['feedId'], Context::createCLIContext(), $row['report']['kind'] === 'validate', function (array $progress) use ($jobId, $lease): void {
                $this->store->progress($jobId, $lease, $progress);
            }, function () use ($jobId, $lease): void {
                $this->store->beginCommit($jobId, $lease);
            }, function (array $result, \Doctrine\DBAL\Connection $connection) use ($jobId, $lease): void {
                $this->store->completeOn($connection, $jobId, $lease, $result);
            });
            if ($row['report']['kind'] === 'validate') {
                $this->store->beginCommit($jobId, $lease);
                $this->store->finish($jobId, 'complete', $lease, $result);
            }
        } catch (\Throwable $exception) {
            // A response/history write can fail after a successful atomic publication.
            if ($this->store->get($jobId)['state'] === 'job_complete') {
                return;
            }
            $code = $exception instanceof IntegrationException ? self::safeError($exception->errorCode) : 'job_execution_failed';
            if ($code === 'job_lease_lost') {
                return;
            }
            if ($code === 'feed_build_running' && $row['report']['attempts'] < 3) {
                $this->store->finish($jobId, 'queued', $lease);
                throw new RecoverableMessageHandlingException('feed_build_running', retryDelay: 1000);
            }
            $this->store->finish($jobId, $code === 'job_cancelled' ? 'cancelled' : 'failed', $lease, error: $code);
            if ($code !== 'job_cancelled') {
                throw new UnrecoverableMessageHandlingException($code);
            }
        }
    }

    /** @param array<string,mixed> $row */
    private function dispatch(array $row): void
    {
        $expiredLease = null;
        if ($row['state'] === 'job_running' && (int)($row['report']['leaseUntil'] ?? 0) <= time()) {
            $row = $this->store->recoverable($row['id']);
            if ($row === null || $row['state'] !== 'job_running') {
                return;
            }
            $expiredLease = (int)($row['report']['leaseUntil'] ?? 0);
        } elseif ($row['state'] !== 'job_queued' || !empty($row['report']['dispatched'])) {
            return;
        }
        try {
            $this->bus->dispatch(new GenerateFeedMessage($row['id']));
        } catch (\Throwable) {
            $this->store->dispatchFailed($row['id']);
            throw new IntegrationException('job_dispatch_failed', 503);
        }
        // If the process dies between commit and send, an enqueue/status request retries safely.
        $this->store->markDispatched($row['id'], $expiredLease);
    }

    public function deliveryFailed(string $jobId): void
    {
        try {
            $this->store->deliveryFailed($jobId);
        } catch (IntegrationException $exception) {
            if ($exception->errorCode !== 'job_not_found') {
                throw $exception;
            }
        }
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    public static function project(array $row): array
    {
        $report = $row['report'];
        $progress = [];
        foreach (['processed', 'valid', 'invalid', 'excluded'] as $key) {
            $progress[$key] = max(0, (int)($report['progress'][$key] ?? 0));
        }
        $result = ['jobId' => $row['id'], 'feedId' => $row['feedId'], 'kind' => $report['kind'], 'status' => substr($row['state'], 4), 'progress' => $progress, 'cancelRequested' => ($report['cancelRequested'] ?? false) === true];
        if (is_array($report['result'] ?? null)) {
            $result['result'] = self::safeResult($report['result']);
        }
        if (is_string($report['error'] ?? null)) {
            $result['error'] = self::safeError($report['error']);
        }
        return $result;
    }

    /**
     * @param array<string,mixed> $result
     *
     * @return array<string,mixed>
     */
    public static function safeResult(array $result): array
    {
        $safe = ['remoteState' => null];
        foreach (['selected', 'valid', 'invalid', 'excluded', 'bytes'] as $key) {
            if (is_int($result[$key] ?? null)) {
                $safe[$key] = max(0, $result[$key]);
            }
        }
        if (is_bool($result['contractComplete'] ?? null)) {
            $safe['contractComplete'] = $result['contractComplete'];
        }
        if (is_string($result['sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $result['sha256'])) {
            $safe['sha256'] = $result['sha256'];
        }
        if (is_array($result['errors'] ?? null)) {
            $safe['errors'] = [];
            foreach (array_slice($result['errors'], 0, 100, true) as $code => $count) {
                if (is_int($count) && is_string($code)) {
                    $safeCode = self::safeError($code);
                    $safe['errors'][$safeCode] = ($safe['errors'][$safeCode] ?? 0) + max(0, $count);
                }
            }
        }
        return $safe;
    }

    public static function safeError(string $code): string
    {
        $code = explode(':', $code, 2)[0];
        return preg_match('/^[a-z][a-z0-9_]{0,79}$/D', $code) ? $code : 'job_execution_failed';
    }
}
