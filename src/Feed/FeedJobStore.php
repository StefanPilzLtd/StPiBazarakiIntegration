<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\{Connection, DriverManager};
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;

/** A separate native DBAL session keeps progress visible during atomic publication. */
final readonly class FeedJobStore
{
    public function __construct(private Connection $connection)
    {
    }

    public static function connection(Connection $connection): Connection
    {
        return DriverManager::getConnection($connection->getParams(), $connection->getConfiguration());
    }

    /** @return array<string,mixed> */
    public function enqueue(string $feedId, string $kind): array
    {
        ConfigurationService::id($feedId);
        if (!in_array($kind, ['validate', 'generate'], true)) {
            throw new IntegrationException('invalid_job_kind');
        }
        return $this->guard(function () use ($feedId, $kind): array {
            return $this->connection->transactional(function () use ($feedId, $kind): array {
                // Feed row locking is short and never blocks the publisher's global plugin lock.
                if ($this->connection->fetchOne('SELECT id FROM stpi_bz_feed WHERE id = UNHEX(:feed) FOR UPDATE', ['feed' => $feedId]) === false) {
                    throw new IntegrationException('feed_not_found', 404);
                }
                $this->connection->executeStatement("UPDATE stpi_bz_build SET state = 'job_failed', report = JSON_SET(report, '$.error', 'job_configuration_changed'), updated_at = UTC_TIMESTAMP(3) WHERE feed_id = UNHEX(:feed) AND state IN ('job_queued','job_running') AND JSON_EXTRACT(report, '$.configurationChanged') = true", ['feed' => $feedId]);
                $existing = $this->connection->fetchAssociative("SELECT LOWER(HEX(id)) id, LOWER(HEX(feed_id)) feedId, state, report FROM stpi_bz_build WHERE feed_id = UNHEX(:feed) AND state IN ('job_queued','job_running') AND JSON_UNQUOTE(JSON_EXTRACT(report, '$.kind')) = :kind ORDER BY created_at DESC LIMIT 1", ['feed' => $feedId, 'kind' => $kind]);
                if ($existing !== false) {
                    return [...$this->decode($existing), 'created' => false];
                }
                $jobId = Uuid::randomHex();
                $report = ['kind' => $kind, 'progress' => ['processed' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0], 'cancelRequested' => false, 'attempts' => 0, 'leaseUntil' => 0];
                $this->connection->executeStatement("INSERT INTO stpi_bz_build (id, feed_id, state, report, created_at) VALUES (UNHEX(:id), UNHEX(:feed), 'job_queued', :report, UTC_TIMESTAMP(3))", ['id' => $jobId, 'feed' => $feedId, 'report' => json_encode($report, JSON_THROW_ON_ERROR)]);
                return ['id' => $jobId, 'feedId' => $feedId, 'state' => 'job_queued', 'report' => $report, 'created' => true];
            });
        });
    }

    /** @return array<string,mixed>|null */
    public function active(string $feedId, ?string $kind = null): ?array
    {
        ConfigurationService::id($feedId);
        return $this->guard(function () use ($feedId, $kind): ?array {
            $row = $this->connection->fetchAssociative("SELECT LOWER(HEX(id)) id, LOWER(HEX(feed_id)) feedId, state, report FROM stpi_bz_build WHERE feed_id = UNHEX(:feed) AND state IN ('job_queued','job_running')".($kind === null ? '' : " AND JSON_UNQUOTE(JSON_EXTRACT(report, '$.kind')) = :kind").' ORDER BY created_at DESC, id DESC LIMIT 1', $kind === null ? ['feed' => $feedId] : ['feed' => $feedId, 'kind' => $kind]);
            return $row === false ? null : $this->decode($row);
        });
    }

    /** @return array<string,mixed> */
    public function get(string $jobId, ?string $feedId = null): array
    {
        ConfigurationService::id($jobId);
        if ($feedId !== null) {
            ConfigurationService::id($feedId);
        }
        return $this->guard(function () use ($jobId, $feedId): array {
            $row = $this->connection->fetchAssociative("SELECT LOWER(HEX(id)) id, LOWER(HEX(feed_id)) feedId, state, report FROM stpi_bz_build WHERE id = UNHEX(:id) AND state LIKE 'job_%'", ['id' => $jobId]);
            if ($row === false || ($feedId !== null && $row['feedId'] !== $feedId)) {
                throw new IntegrationException('job_not_found', 404);
            }
            return $this->decode($row);
        });
    }

    /** @return array<string,mixed>|null */
    public function claim(string $jobId): ?array
    {
        $claimed = $this->mutate($jobId, function (array $row): ?array {
            if (!in_array($row['state'], ['job_queued', 'job_running'], true) || ($row['state'] === 'job_running' && (int)($row['report']['leaseUntil'] ?? 0) > time())) {
                return null;
            }
            if ((int)($row['report']['attempts'] ?? 0) >= 3) {
                $row['state'] = 'job_failed';
                $row['report']['error'] = 'job_lease_expired';
                unset($row['report']['leaseToken']);
                return $row;
            }
            $row['state'] = 'job_running';
            unset($row['report']['recoveryDispatchedFor']);
            $row['report']['commitStarted'] = false;
            $row['report']['leaseToken'] = bin2hex(random_bytes(16));
            $row['report']['leaseUntil'] = time() + 900;
            $row['report']['attempts'] = (int)($row['report']['attempts'] ?? 0) + 1;
            return $row;
        });
        return $claimed !== null && $claimed['state'] === 'job_running' ? $claimed : null;
    }

    /** @param array{processed:int,valid:int,invalid:int,excluded:int} $progress */
    public function progress(string $jobId, string $lease, array $progress): void
    {
        $this->mutate($jobId, function (array $row) use ($lease, $progress): array {
            $this->assertLease($row, $lease);
            if (!empty($row['report']['configurationChanged'])) {
                throw new IntegrationException('job_configuration_changed', 409);
            }
            if (!empty($row['report']['cancelRequested'])) {
                throw new IntegrationException('job_cancelled', 409);
            }
            if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
                throw new IntegrationException('plugin_inactive', 409);
            }
            $row['report']['progress'] = $progress;
            $row['report']['leaseUntil'] = time() + 900;
            return $row;
        });
    }

    /** @return array<string,mixed> */
    public function cancel(string $jobId, string $feedId): array
    {
        $this->get($jobId, $feedId);
        $this->mutate($jobId, static function (array $row): array {
            if (in_array($row['state'], ['job_queued', 'job_running'], true)) {
                if (!empty($row['report']['commitStarted'])) {
                    throw new IntegrationException('job_commit_in_progress', 409);
                }
                $row['report']['cancelRequested'] = true;
                if ($row['state'] === 'job_queued') {
                    $row['state'] = 'job_cancelled';
                }
            }
            return $row;
        });
        return $this->get($jobId, $feedId);
    }

    /** @param array<string,mixed>|null $result */
    public function finish(string $jobId, string $state, ?string $lease = null, ?array $result = null, ?string $error = null): void
    {
        $this->mutate($jobId, function (array $row) use ($state, $lease, $result, $error): ?array {
            if (!in_array($row['state'], ['job_queued', 'job_running'], true)) {
                return null;
            }
            if ($lease !== null) {
                $this->assertLease($row, $lease);
            }
            if ($state === 'complete' && !empty($row['report']['configurationChanged'])) {
                throw new IntegrationException('job_configuration_changed', 409);
            }
            $row['state'] = 'job_'.$state;
            unset($row['report']['leaseToken']);
            $row['report']['leaseUntil'] = 0;
            if ($result !== null) {
                $row['report']['result'] = FeedJobs::safeResult($result);
            }
            if ($error !== null) {
                $row['report']['error'] = FeedJobs::safeError($error);
            }
            return $row;
        });
    }

    public function markDispatched(string $jobId, ?int $expiredLease = null): void
    {
        $this->mutate($jobId, static function (array $row) use ($expiredLease): ?array {
            if (!in_array($row['state'], ['job_queued', 'job_running'], true)) {
                return null;
            }
            $row['report']['dispatched'] = true;
            if ($expiredLease !== null && (int)($row['report']['leaseUntil'] ?? 0) === $expiredLease) {
                $row['report']['recoveryDispatchedFor'] = $expiredLease;
            }
            return $row;
        });
    }

    /** @return array<string,mixed>|null */
    public function recoverable(string $jobId): ?array
    {
        return $this->mutate($jobId, static function (array $row): ?array {
            $lease = (int)($row['report']['leaseUntil'] ?? 0);
            if ($row['state'] !== 'job_running' || $lease > time() || ($row['report']['recoveryDispatchedFor'] ?? null) === $lease) {
                return null;
            }
            if ((int)($row['report']['attempts'] ?? 0) >= 3) {
                $row['state'] = 'job_failed';
                $row['report']['error'] = 'job_lease_expired';
                unset($row['report']['leaseToken']);
            }
            return $row;
        });
    }

    public function dispatchFailed(string $jobId): void
    {
        $this->mutate($jobId, static function (array $row): ?array {
            if ($row['state'] !== 'job_queued' || !empty($row['report']['dispatched'])) {
                return null;
            }
            $row['state'] = 'job_failed';
            $row['report']['error'] = 'job_dispatch_failed';
            return $row;
        });
    }

    public function beginCommit(string $jobId, string $lease): void
    {
        $this->mutate($jobId, function (array $row) use ($lease): array {
            $this->assertLease($row, $lease);
            if (!empty($row['report']['configurationChanged'])) {
                throw new IntegrationException('job_configuration_changed', 409);
            }
            if (!empty($row['report']['cancelRequested'])) {
                throw new IntegrationException('job_cancelled', 409);
            }
            if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
                throw new IntegrationException('plugin_inactive', 409);
            }
            $row['report']['commitStarted'] = true;
            $row['report']['leaseUntil'] = time() + 900;
            return $row;
        });
    }

    /** @param array<string,mixed> $result */
    public function completeOn(Connection $connection, string $jobId, string $lease, array $result): void
    {
        if (!$connection->isTransactionActive()) {
            throw new IntegrationException('job_storage_unavailable', 503);
        }
        // Completion and the private artifact pointer share the same physical commit.
        (new self($connection))->finish($jobId, 'complete', $lease, $result);
    }

    public function deliveryFailed(string $jobId): void
    {
        $this->mutate($jobId, static function (array $row): ?array {
            if ($row['state'] !== 'job_queued' && !($row['state'] === 'job_running' && (int)($row['report']['leaseUntil'] ?? 0) <= time())) {
                return null;
            }
            $row['state'] = 'job_failed';
            $row['report']['error'] = 'job_delivery_failed';
            unset($row['report']['leaseToken']);
            $row['report']['leaseUntil'] = 0;
            return $row;
        });
    }

    /** @param array<string,mixed> $row */
    private function assertLease(array $row, string $lease): void
    {
        if ($row['state'] !== 'job_running' || !is_string($row['report']['leaseToken'] ?? null) || !hash_equals($row['report']['leaseToken'], $lease)) {
            throw new IntegrationException('job_lease_lost', 409);
        }
    }

    /**
     * @param callable(array<string,mixed>):?array<string,mixed> $change
     *
     * @return array<string,mixed>|null
     */
    private function mutate(string $jobId, callable $change): ?array
    {
        ConfigurationService::id($jobId);
        return $this->guard(function () use ($jobId, $change): ?array {
            return $this->connection->transactional(function () use ($jobId, $change): ?array {
                $locked = $this->connection->fetchAssociative("SELECT LOWER(HEX(id)) id, LOWER(HEX(feed_id)) feedId, state, report FROM stpi_bz_build WHERE id = UNHEX(:id) AND state LIKE 'job_%' FOR UPDATE", ['id' => $jobId]);
                if ($locked === false) {
                    throw new IntegrationException('job_not_found', 404);
                }
                $row = $change($this->decode($locked));
                if ($row !== null) {
                    $this->connection->executeStatement('UPDATE stpi_bz_build SET state = :state, report = :report, updated_at = UTC_TIMESTAMP(3) WHERE id = UNHEX(:id)', ['id' => $jobId, 'state' => $row['state'], 'report' => json_encode($row['report'], JSON_THROW_ON_ERROR)]);
                }
                return $row;
            });
        });
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    private function decode(array $row): array
    {
        try {
            $row['report'] = json_decode((string)$row['report'], true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new IntegrationException('job_storage_unavailable', 503);
        }
        if (!is_array($row['report']) || !in_array($row['state'], ['job_queued', 'job_running', 'job_complete', 'job_failed', 'job_cancelled'], true) || !in_array($row['report']['kind'] ?? null, ['validate', 'generate'], true)) {
            throw new IntegrationException('job_storage_unavailable', 503);
        }
        return $row;
    }

    /**
     * @template T
     *
     * @param callable():T $run
     *
     * @return T
     */
    private function guard(callable $run): mixed
    {
        try {
            return $run();
        } catch (\Doctrine\DBAL\Exception) {
            throw new IntegrationException('job_storage_unavailable', 503);
        }
    }
}
