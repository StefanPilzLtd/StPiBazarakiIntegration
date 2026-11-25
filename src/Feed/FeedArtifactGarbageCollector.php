<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\RetryableException;
use League\Flysystem\{FilesystemException, FilesystemOperator};
use Psr\Log\LoggerInterface;

/** Removes old unreferenced private objects independently of successful feed publication. */
final readonly class FeedArtifactGarbageCollector
{
    public function __construct(private FilesystemOperator $filesystem, private Connection $connection, private LoggerInterface $logger)
    {
    }

    public function collect(): int
    {
        if ($this->connection->isTransactionActive()) {
            return 0;
        }
        $deleted = 0;
        try {
            return $this->connection->transactional(function (Connection $connection) use (&$deleted) {
                // The same row serializes publication, configuration writes and artifact deletion on all nodes.
                $active = $connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration' FOR UPDATE NOWAIT");
                if (!$active) {
                    return 0;
                }
                $pointers = [];
                $rows = $connection->fetchAllAssociative('SELECT LOWER(HEX(feed_id)) AS feed_id, manifest_path FROM stpi_bz_feed_artifact');
                foreach ($rows as $row) {
                    $pointers[$row['feed_id']] = $row['manifest_path'];
                }
                $protected = [];
                $cutoff = time() - 86400;
                foreach ($this->filesystem->listContents(AtomicFeedStore::PREFIX, true) as $item) {
                    if (!$item->isFile() || !preg_match('~^stpi-bazaraki/([a-f0-9]{32})/([a-f0-9]{64}-[a-f0-9]{16}\.(?:xml|json))$~D', $item->path(), $match) || $item->lastModified() === null || $item->lastModified() >= $cutoff) {
                        continue;
                    }
                    $feedId = $match[1];
                    if (!array_key_exists($feedId, $protected)) {
                        $protected[$feedId] = array_key_exists($feedId, $pointers) ? $this->protectedFiles($feedId, $pointers[$feedId]) : [];
                    }
                    // A broken current manifest never justifies guessing which of this feed's files are disposable.
                    if ($protected[$feedId] === null || in_array($match[2], $protected[$feedId], true)) {
                        continue;
                    }
                    try {
                        $this->filesystem->delete($item->path());
                        ++$deleted;
                    } catch (FilesystemException) {
                        $this->logger->warning('Bazaraki artifact cleanup could not remove an unreferenced object.', ['feedId' => $feedId]);
                    }
                }
                return $deleted;
            });
        } catch (RetryableException) {
            $this->logger->debug('Bazaraki artifact cleanup skipped because publication or configuration is busy.');
        } catch (FilesystemException|Exception) {
            $this->logger->warning('Bazaraki artifact cleanup stopped because storage or the database is unavailable.');
        }
        return $deleted;
    }

    /** @return list<string>|null */
    private function protectedFiles(string $feedId, mixed $pointer): ?array
    {
        if (!is_string($pointer) || !preg_match('/^[a-f0-9]{64}-[a-f0-9]{16}\.json$/D', $pointer)) {
            $this->logger->warning('Bazaraki artifact cleanup preserved a feed with an invalid manifest pointer.', ['feedId' => $feedId]);
            return null;
        }
        try {
            $manifest = json_decode($this->filesystem->read(AtomicFeedStore::PREFIX.'/'.$feedId.'/'.$pointer), true, 64, JSON_THROW_ON_ERROR);
        } catch (FilesystemException|\JsonException) {
            $this->logger->warning('Bazaraki artifact cleanup preserved a feed with an unreadable manifest.', ['feedId' => $feedId]);
            return null;
        }
        if (!is_array($manifest) || ($manifest['file'] ?? null) !== substr($pointer, 0, -5).'.xml' || ($manifest['sha256'] ?? null) !== substr($pointer, 0, 64) || !is_int($manifest['bytes'] ?? null) || $manifest['bytes'] < 20 || $manifest['bytes'] > 536870912 || !is_string($manifest['builtAt'] ?? null) || strtotime($manifest['builtAt']) === false || !array_key_exists('previousFile', $manifest) || ($manifest['previousFile'] !== null && (!is_string($manifest['previousFile']) || !preg_match('/^[a-f0-9]{64}-[a-f0-9]{16}\.xml$/D', $manifest['previousFile'])))) {
            $this->logger->warning('Bazaraki artifact cleanup preserved a feed with an invalid manifest.', ['feedId' => $feedId]);
            return null;
        }
        $keep = [$pointer, $manifest['file']];
        if (is_string($manifest['previousFile'])) {
            $keep[] = $manifest['previousFile'];
            $keep[] = substr($manifest['previousFile'], 0, -4).'.json';
        }
        return $keep;
    }
}
