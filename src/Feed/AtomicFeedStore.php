<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class AtomicFeedStore
{
    public function __construct(private string $directory)
    {
    }
    public function directory(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new IntegrationException('invalid_id');
        }
        $dir = $this->directory . '/' . $id;
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new IntegrationException('feed_storage_unavailable', 500);
        }
        return $dir;
    }
    /**
     * @param callable(string,?array<string,mixed>):array<string,mixed> $write
     *
     * @return array<string,mixed> */
    public function publish(string $id, callable $write): array
    {
        $dir = $this->directory($id);
        // Serialize publication across feeds so cross-feed duplicate checks cannot race.
        $publicationLock = fopen($this->directory . '/publication.lock', 'c');
        if ($publicationLock === false || !flock($publicationLock, LOCK_EX | LOCK_NB)) {
            if (is_resource($publicationLock)) {
                fclose($publicationLock);
            }
            throw new IntegrationException('feed_build_running', 409);
        }
        try {
            $lock = fopen($dir . '/build.lock', 'c');
            if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
                if (is_resource($lock)) {
                    fclose($lock);
                } throw new IntegrationException('feed_build_running', 409);
            }
            $temporary = tempnam($dir, '.building-');
            if ($temporary === false) {
                fclose($lock);
                throw new IntegrationException('feed_storage_unavailable', 500);
            }
            try {
                $previous = $this->current($id);
                $manifest = $write($temporary, $previous);
                $bytes = filesize($temporary);
                if ($bytes === false || $bytes < 20 || $bytes > 536870912) {
                    throw new IntegrationException('invalid_feed_size');
                }
                $sha = hash_file('sha256', $temporary);
                $filename = $sha . '.xml';
                chmod($temporary, 0600);
                if (!rename($temporary, $dir . '/' . $filename)) {
                    throw new IntegrationException('feed_publish_failed', 500);
                }
                $manifest = [...$manifest, 'file' => $filename, 'sha256' => $sha, 'bytes' => $bytes, 'builtAt' => gmdate('c')];
                $pending = $dir . '/.manifest-' . bin2hex(random_bytes(8));
                if (file_put_contents($pending, json_encode($manifest, JSON_THROW_ON_ERROR)) === false) {
                    throw new IntegrationException('feed_publish_failed', 500);
                }
                chmod($pending, 0600);
                if (!rename($pending, $dir . '/current.json')) {
                    @unlink($pending);
                    throw new IntegrationException('feed_publish_failed', 500);
                }
                // Retain one previous valid artifact; readers may still hold its pathname.
                foreach (glob($dir . '/*.xml') ?: [] as $old) {
                    if (basename($old) !== $filename && basename($old) !== ($previous['file'] ?? '') && filemtime($old) < time() - 86400) {
                        unlink($old);
                    }
                }
                return $manifest;
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } finally {
            flock($publicationLock, LOCK_UN);
            fclose($publicationLock);
        }
    }
    /**
     * @return ?array<string,mixed> */
    public function current(string $id): ?array
    {
        $path = $this->directory($id) . '/current.json';
        return is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : null;
    }
    public function path(string $id): ?string
    {
        $current = $this->current($id);
        if ($current === null || !preg_match('/^[a-f0-9]{64}\.xml$/D', (string) ($current['file'] ?? ''))) {
            return null;
        }
        $path = $this->directory($id) . '/' . $current['file'];
        return is_file($path) ? $path : null;
    }
}
