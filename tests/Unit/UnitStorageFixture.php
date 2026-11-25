<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use StPiBazarakiIntegration\Feed\AtomicFeedStore;

/** Models DB pointers only. Real transaction isolation/locking is verified in native integration tests. */
final class UnitStorageFixture
{
    public Filesystem $filesystem;
    public AtomicFeedStore $store;
    /** @var array<string,string> */
    public array $pointers = [];
    public bool $active = false;
    public bool $pluginRowAvailable = true;
    public ?\Throwable $lockFailure = null;

    public function __construct(string $directory, public Connection $connection)
    {
        $this->filesystem = new Filesystem(new LocalFilesystemAdapter($directory));
        $this->connection->method('isTransactionActive')->willReturnCallback(fn (): bool => $this->active);
        $this->connection->method('transactional')->willReturnCallback(function (callable $run): mixed {
            $previous = $this->pointers;
            $this->active = true;
            try {
                return $run($this->connection);
            } catch (\Throwable $error) {
                $this->pointers = $previous;
                throw $error;
            } finally {
                $this->active = false;
            }
        });
        $this->connection->method('fetchOne')->willReturnCallback(function (string $sql, array $params = []): mixed {
            if (str_contains($sql, 'FOR UPDATE NOWAIT')) {
                if ($this->lockFailure !== null) {
                    throw $this->lockFailure;
                }
                return $this->pluginRowAvailable ? str_repeat('a', 16) : false;
            }
            return $this->pointers[bin2hex($params['id'])] ?? false;
        });
        $this->connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params): int {
            $this->pointers[bin2hex($params['id'])] = $params['path'];
            return 1;
        });
        $this->store = new AtomicFeedStore($this->filesystem, $this->connection);
    }

    /** @param array<string,mixed> $manifest */
    public function bytes(string $id, array $manifest): string
    {
        $stream = $this->store->open($id, $manifest);
        if (!is_resource($stream)) {
            throw new \RuntimeException('Expected readable synthetic artifact');
        }
        try {
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }
}
