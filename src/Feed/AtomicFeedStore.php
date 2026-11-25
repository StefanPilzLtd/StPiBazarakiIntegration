<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\RetryableException;
use League\Flysystem\{FilesystemException, FilesystemOperator};
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\IntegrationException;

/** Immutable private objects; only the database pointer is switched at commit. */
final readonly class AtomicFeedStore
{
    public const PREFIX = 'stpi-bazaraki';

    public function __construct(private FilesystemOperator $filesystem, private Connection $connection)
    {
    }

    /**
     * @param callable(string,?array<string,mixed>):array<string,mixed> $write
     * @param null|callable():void $beforeCommit
     * @param null|callable(array<string,mixed>,Connection):void $commitResult
     *
     * @return array<string,mixed>
     */
    public function publish(string $id, callable $write, ?callable $beforeCommit = null, ?callable $commitResult = null): array
    {
        $prefix = $this->prefix($id);
        // Owning the transaction prevents a caller from publishing an uncommitted pointer.
        if ($this->connection->isTransactionActive()) {
            throw new IntegrationException('feed_build_running', 409);
        }
        try {
            return $this->connection->transactional(function () use ($id, $prefix, $write, $beforeCommit, $commitResult): array {
                // Shared with configuration writes, across all feeds and application nodes.
                if ($this->connection->fetchOne("SELECT id FROM plugin WHERE name = 'StPiBazarakiIntegration' FOR UPDATE NOWAIT") === false) {
                    throw new IntegrationException('feed_storage_unavailable', 503);
                }
                $previous = $this->current($id);
                $temporary = tmpfile();
                if ($temporary === false) {
                    throw new IntegrationException('feed_storage_unavailable', 503);
                }
                try {
                    $path = stream_get_meta_data($temporary)['uri'] ?? null;
                    if (!is_string($path)) {
                        throw new IntegrationException('feed_storage_unavailable', 503);
                    }
                    $manifest = $write($path, $previous);
                    $stat = fstat($temporary);
                    $bytes = $stat === false ? 0 : $stat['size'];
                    if ($bytes < 20 || $bytes > 536870912) {
                        throw new IntegrationException('invalid_feed_size');
                    }
                    rewind($temporary);
                    $hash = hash_init('sha256');
                    hash_update_stream($hash, $temporary);
                    $sha = hash_final($hash);
                    // Never overwrite even an identical artifact while a reader may be using it.
                    $base = $sha.'-'.bin2hex(random_bytes(8));
                    $file = $base.'.xml';
                    rewind($temporary);
                    $this->filesystem->writeStream($prefix.'/'.$file, $temporary, ['visibility' => 'private']);
                    $this->verify($prefix.'/'.$file, $sha, $bytes);
                    $manifest = [...$manifest, 'file' => $file, 'sha256' => $sha, 'bytes' => $bytes, 'builtAt' => gmdate('c'), 'previousFile' => $previous['file'] ?? null];
                    $this->filesystem->write($prefix.'/'.$base.'.json', json_encode($manifest, JSON_THROW_ON_ERROR), ['visibility' => 'private']);
                    if ($beforeCommit !== null) {
                        $beforeCommit();
                    }
                    $this->connection->executeStatement('INSERT INTO stpi_bz_feed_artifact (feed_id, manifest_path, updated_at) VALUES (:id, :path, UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE manifest_path = VALUES(manifest_path), updated_at = VALUES(updated_at)', ['id' => Uuid::fromHexToBytes($id), 'path' => $base.'.json']);
                    if ($commitResult !== null) {
                        $commitResult($manifest, $this->connection);
                    }
                    $this->cleanup($id, $manifest);
                    return $manifest;
                } finally {
                    // tmpfile removes the local file on close on every exit path.
                    if (is_resource($temporary)) {
                        fclose($temporary);
                    }
                }
            });
        } catch (RetryableException) {
            throw new IntegrationException('feed_build_running', 409);
        } catch (FilesystemException|Exception) {
            throw new IntegrationException('feed_storage_unavailable', 503);
        }
    }

    /** @return ?array<string,mixed> */
    public function current(string $id): ?array
    {
        $prefix = $this->prefix($id);
        $path = $this->connection->fetchOne('SELECT manifest_path FROM stpi_bz_feed_artifact WHERE feed_id = :id', ['id' => Uuid::fromHexToBytes($id)]);
        if ($path === false) {
            return null;
        }
        if (!is_string($path) || !preg_match('/^[a-f0-9]{64}-[a-f0-9]{16}\.json$/D', $path)) {
            throw new IntegrationException('feed_manifest_invalid', 503);
        }
        try {
            $manifest = json_decode($this->filesystem->read($prefix.'/'.$path), true, 512, JSON_THROW_ON_ERROR);
        } catch (FilesystemException|\JsonException) {
            throw new IntegrationException('feed_manifest_unavailable', 503);
        }
        if (!is_array($manifest) || ($manifest['file'] ?? null) !== substr($path, 0, -5).'.xml' || ($manifest['sha256'] ?? null) !== substr($path, 0, 64) || !is_int($manifest['bytes'] ?? null) || $manifest['bytes'] < 20 || $manifest['bytes'] > 536870912 || !is_string($manifest['builtAt'] ?? null) || strtotime($manifest['builtAt']) === false) {
            throw new IntegrationException('feed_manifest_invalid', 503);
        }
        return $manifest;
    }

    /** @param array<string,mixed> $manifest */
    public function available(string $id, array $manifest): bool
    {
        $file = $manifest['file'] ?? '';
        if (!is_string($file) || !preg_match('/^[a-f0-9]{64}-[a-f0-9]{16}\.xml$/D', $file)) {
            throw new IntegrationException('feed_manifest_invalid', 503);
        }
        $path = $this->prefix($id).'/'.$file;
        try {
            if ($this->filesystem->fileSize($path) !== ($manifest['bytes'] ?? null)) {
                return false;
            }
            return true;
        } catch (FilesystemException) {
            return false;
        }
    }

    /**
     * Validate a bounded local snapshot before sending headers or bytes to a client.
     *
     * @param array<string,mixed> $manifest
     *
     * @return resource|null
     */
    public function open(string $id, array $manifest)
    {
        if (!$this->available($id, $manifest)) {
            return null;
        }
        $source = null;
        $snapshot = null;
        $valid = false;
        try {
            $source = $this->filesystem->readStream($this->prefix($id).'/'.$manifest['file']);
            $snapshot = tmpfile();
            if ($snapshot === false || stream_copy_to_stream($source, $snapshot, $manifest['bytes'] + 1) !== $manifest['bytes']) {
                return null;
            }
            rewind($snapshot);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $snapshot);
            if (!hash_equals($manifest['sha256'], hash_final($hash))) {
                return null;
            }
            rewind($snapshot);
            $valid = true;
            return $snapshot;
        } catch (FilesystemException) {
            return null;
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (!$valid && is_resource($snapshot)) {
                fclose($snapshot);
            }
        }
    }

    /** @param array<string,mixed> $manifest */
    private function cleanup(string $id, array $manifest): void
    {
        $keep = [$manifest['file'], $manifest['previousFile'] ?? null, substr($manifest['file'], 0, -4).'.json'];
        if (is_string($manifest['previousFile'] ?? null)) {
            $keep[] = substr($manifest['previousFile'], 0, -4).'.json';
        }
        foreach ($this->filesystem->listContents($this->prefix($id), false) as $item) {
            if ($item->isFile() && !in_array(basename($item->path()), $keep, true) && $item->lastModified() !== null && $item->lastModified() < time() - 86400) {
                $this->filesystem->delete($item->path());
            }
        }
    }

    private function verify(string $path, string $expectedHash, int $expectedBytes): void
    {
        $stream = $this->filesystem->readStream($path);
        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream);
            if ($bytes !== $expectedBytes || !hash_equals($expectedHash, hash_final($hash))) {
                throw new IntegrationException('feed_publish_failed', 503);
            }
        } finally {
            fclose($stream);
        }
    }

    private function prefix(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new IntegrationException('invalid_id');
        }
        return self::PREFIX.'/'.$id;
    }
}
