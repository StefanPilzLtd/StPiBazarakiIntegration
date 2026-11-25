<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use League\Flysystem\{FilesystemOperator, UnableToWriteFile};
use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Feed\{AtomicFeedStore, FeedContract, StreamingXmlWriter};

final class FeedTest extends TestCase
{
    private string $dir;
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/stpi-bz-'.bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);
    }
    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $p) {
            $p->isDir() ? rmdir($p->getPathname()) : unlink($p->getPathname());
        }rmdir($this->dir);
    }
    private function fixture(): FeedContract
    {
        // Synthetic transport contract ONLY, deliberately not claimed as Bazaraki XML.
        return new FeedContract('synthetic-test-only', 'urn:stpi:test', 'test_items', 'test_item', ['externalId' => 'test_id','category' => 'test_category','title' => 'test_title','description' => 'test_description','price' => 'test_price','district' => 'district'], 'test_images', 'test_image');
    }
    public function testUnknownOfficialEnvelopeFailsClosed(): void
    {
        $this->expectException(IntegrationException::class);
        FeedContract::bundled()->requireComplete();
    }
    public function testEscapingAndGreekSurviveXmlRoundTrip(): void
    {
        $listing = ListingTest::good();
        $listing['description'] = 'α & β <literal> ]]> "quoted"';
        self::assertSame(1, (new StreamingXmlWriter())->write($this->dir.'/feed.xml', [$listing], $this->fixture()));
        $xml = new \DOMDocument();
        self::assertTrue($xml->load($this->dir.'/feed.xml', LIBXML_NONET));
        self::assertSame($listing['description'], $xml->getElementsByTagName('test_description')->item(0)->textContent);
        self::assertSame('2', $xml->getElementsByTagName('condition')->item(0)->textContent);
    }
    public function testStreamingIterable(): void
    {
        $rows = (static function (): \Generator {
            for ($i = 0;$i < 1000;++$i) {
                $row = ListingTest::good();
                $row['externalId'] = (string)$i;
                yield $row;
            }
        })();
        self::assertSame(1000, (new StreamingXmlWriter())->write($this->dir.'/many.xml', $rows, $this->fixture()));
    }
    public function testNoEmptyFeed(): void
    {
        $this->expectException(IntegrationException::class);
        (new StreamingXmlWriter())->write($this->dir.'/empty.xml', [], $this->fixture());
    }
    public function testInvalidAttributeTagRejected(): void
    {
        $listing = ListingTest::good();
        $listing['attributes'] = ['bad><injected' => 'x'];
        $this->expectException(IntegrationException::class);
        (new StreamingXmlWriter())->write($this->dir.'/bad.xml', [$listing], $this->fixture());
    }
    public function testAtomicFailurePreservesExactPreviousArtifact(): void
    {
        $fixture = $this->storage();
        $store = $fixture->store;
        $id = str_repeat('a', 32);
        $first = $store->publish($id, function (string $path): array {
            file_put_contents($path, '<test>last valid artifact</test>');
            return ['ids' => ['one']];
        });
        try {
            $store->publish($id, function (string $path): array {
                file_put_contents($path, '<test>partially written');
                throw new IntegrationException('failed');
            });
            self::fail('expected failure');
        } catch (IntegrationException $e) {
            self::assertSame('failed', $e->errorCode);
        }
        self::assertSame($first, $store->current($id));
        self::assertSame('<test>last valid artifact</test>', $fixture->bytes($id, $first));
    }
    public function testPathTraversalRejected(): void
    {
        $this->expectException(IntegrationException::class);
        $this->storage()->store->current('../outside');
    }
    public function testCallerOwnedTransactionCannotPublishUncommittedPointer(): void
    {
        $fixture = $this->storage();
        $fixture->active = true;
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_build_running');
        $fixture->store->publish(str_repeat('a', 32), fn () => []);
    }
    public function testDatabaseRetryableLockFailureBecomesRetryableBuildError(): void
    {
        $fixture = $this->storage();
        $fixture->lockFailure = new class () extends \RuntimeException implements RetryableException {};
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_build_running');
        $fixture->store->publish(str_repeat('a', 32), fn () => []);
    }
    public function testNestedPublicationAcrossFeedsIsRejected(): void
    {
        $fixture = $this->storage();
        $store = $fixture->store;
        $store->publish(str_repeat('a', 32), function (string $path) use ($store): array {
            try {
                $store->publish(str_repeat('b', 32), fn () => []);
                self::fail('Cross-feed publication must be serialized');
            } catch (IntegrationException $e) {
                self::assertSame('feed_build_running', $e->errorCode);
            }
            file_put_contents($path, '<test>first complete artifact</test>');
            return ['ids' => ['one']];
        });
    }
    public function testInvalidDatabaseManifestPointerCannotEscapePrivateStorage(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        self::assertNull($fixture->store->current($id));
        $fixture->pointers[$id] = '../outside.json';
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_manifest_invalid');
        $fixture->store->current($id);
    }
    public function testTinyPublicationCannotReplaceLastGoodVersion(): void
    {
        $fixture = $this->storage();
        $store = $fixture->store;
        $id = str_repeat('a', 32);
        $first = $store->publish($id, function (string $path): array {
            file_put_contents($path, '<test>good complete artifact</test>');
            return ['ids' => ['one']];
        });
        try {
            $store->publish($id, function (string $path): array {
                file_put_contents($path, 'bad');
                return [];
            });
            self::fail('Tiny feed rejected');
        } catch (IntegrationException $e) {
            self::assertSame('invalid_feed_size', $e->errorCode);
        }
        self::assertSame($first, $store->current($id));
    }


    public function testIdenticalBytesNeverOverwriteAnArtifactHeldByReader(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        $write = static function (string $path): array {
            file_put_contents($path, '<test>immutable repeated bytes</test>');
            return ['ids' => ['one']];
        };
        $first = $fixture->store->publish($id, $write);
        $second = $fixture->store->publish($id, $write);
        self::assertSame($first['sha256'], $second['sha256']);
        self::assertNotSame($first['file'], $second['file']);
        self::assertSame($first['file'], $second['previousFile']);
        self::assertSame($fixture->bytes($id, $first), $fixture->bytes($id, $second));
        self::assertSame('private', $fixture->filesystem->visibility(AtomicFeedStore::PREFIX.'/'.$id.'/'.$second['file']));
    }

    public function testUnavailablePluginLockRowCannotPublish(): void
    {
        $fixture = $this->storage();
        $fixture->pluginRowAvailable = false;
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_storage_unavailable');
        $fixture->store->publish(str_repeat('a', 32), fn () => []);
    }

    public function testCorruptManifestAndChangedArtifactAreNeverServed(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        $manifest = $fixture->store->publish($id, static function (string $path): array {
            file_put_contents($path, '<test>valid synthetic bytes</test>');
            return ['ids' => ['one']];
        });
        $fixture->filesystem->write(AtomicFeedStore::PREFIX.'/'.$id.'/'.$manifest['file'], 'bad');
        self::assertNull($fixture->store->open($id, $manifest));
        $fixture->filesystem->write(AtomicFeedStore::PREFIX.'/'.$id.'/'.$fixture->pointers[$id], '{broken');
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_manifest_unavailable');
        $fixture->store->current($id);
    }

    public function testManifestContentMustMatchPointerAndHash(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        $path = str_repeat('b', 64).'-'.str_repeat('c', 16).'.json';
        $fixture->pointers[$id] = $path;
        $fixture->filesystem->write(AtomicFeedStore::PREFIX.'/'.$id.'/'.$path, json_encode(['file' => '../outside.xml', 'bytes' => 99, 'sha256' => str_repeat('b', 64), 'builtAt' => gmdate('c')], JSON_THROW_ON_ERROR));
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_manifest_invalid');
        $fixture->store->current($id);
    }

    public function testPrivateFilesystemWriteFailureCannotAdvancePointer(): void
    {
        $fixture = $this->storage();
        $filesystem = $this->createMock(FilesystemOperator::class);
        $filesystem->method('writeStream')->willThrowException(UnableToWriteFile::atLocation('private-artifact', 'synthetic unavailable storage'));
        $store = new AtomicFeedStore($filesystem, $fixture->connection);
        try {
            $store->publish(str_repeat('a', 32), static function (string $path): array {
                file_put_contents($path, '<test>synthetic complete bytes</test>');
                return ['ids' => ['one']];
            });
            self::fail('Unavailable private filesystem must stop publication');
        } catch (IntegrationException $error) {
            self::assertSame('feed_storage_unavailable', $error->errorCode);
            self::assertSame(503, $error->httpStatus);
        }
        self::assertSame([], $fixture->pointers);
    }

    public function testReadbackHashMismatchCannotAdvancePointer(): void
    {
        $fixture = $this->storage();
        $filesystem = $this->createMock(FilesystemOperator::class);
        $filesystem->method('readStream')->willReturnCallback(static function () {
            $stream = fopen('php://temp', 'w+b');
            fwrite($stream, '<test>different synthetic bytes</test>');
            rewind($stream);
            return $stream;
        });
        $store = new AtomicFeedStore($filesystem, $fixture->connection);
        try {
            $store->publish(str_repeat('a', 32), static function (string $path): array {
                file_put_contents($path, '<test>synthetic complete bytes</test>');
                return ['ids' => ['one']];
            });
            self::fail('Readback mismatch must stop publication');
        } catch (IntegrationException $error) {
            self::assertSame('feed_publish_failed', $error->errorCode);
        }
        self::assertSame([], $fixture->pointers);
    }

    public function testRemoteAdapterMayCloseWriteSourceWithoutBreakingPublication(): void
    {
        $fixture = $this->storage();
        $filesystem = $this->createMock(FilesystemOperator::class);
        $sourcePath = null;
        $filesystem->method('writeStream')->willReturnCallback(static function (string $path, $source, array $options) use ($fixture, &$sourcePath): void {
            $sourcePath = stream_get_meta_data($source)['uri'];
            $fixture->filesystem->writeStream($path, $source, $options);
            fclose($source); // Matches the native GCS adapter workaround's permitted behavior.
        });
        $filesystem->method('readStream')->willReturnCallback(static fn (string $path) => $fixture->filesystem->readStream($path));
        $filesystem->method('write')->willReturnCallback(static fn (string $path, string $content, array $options) => $fixture->filesystem->write($path, $content, $options));
        $filesystem->method('listContents')->willReturnCallback(static fn (string $path, bool $deep) => $fixture->filesystem->listContents($path, $deep));
        $store = new AtomicFeedStore($filesystem, $fixture->connection);
        $id = str_repeat('a', 32);
        $manifest = $store->publish($id, static function (string $path): array {
            file_put_contents($path, '<test>remote adapter closes input</test>');
            return ['ids' => ['one']];
        });
        self::assertSame('<test>remote adapter closes input</test>', $fixture->bytes($id, $manifest));
        self::assertIsString($sourcePath);
        self::assertFileDoesNotExist($sourcePath);
    }

    public function testReadSnapshotIsSeekableAndCannotExposeEqualLengthCorruption(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        $xml = '<test>valid synthetic snapshot bytes</test>';
        $manifest = $fixture->store->publish($id, static function (string $path) use ($xml): array {
            file_put_contents($path, $xml);
            return ['ids' => ['one']];
        });
        $snapshot = $fixture->store->open($id, $manifest);
        self::assertIsResource($snapshot);
        $metadata = stream_get_meta_data($snapshot);
        self::assertTrue($metadata['seekable']);
        $fixture->filesystem->write(AtomicFeedStore::PREFIX.'/'.$id.'/'.$manifest['file'], str_replace('valid', 'wrong', $xml));
        self::assertSame($xml, stream_get_contents($snapshot));
        fclose($snapshot);
        self::assertFileDoesNotExist($metadata['uri']);
        self::assertTrue($fixture->store->available($id, $manifest));
        self::assertNull($fixture->store->open($id, $manifest));
    }

    public function testCleanupRetainsCurrentAndPreviousArtifacts(): void
    {
        $fixture = $this->storage();
        $id = str_repeat('a', 32);
        $write = static function (string $path): array {
            file_put_contents($path, '<test>synthetic immutable bytes</test>');
            return ['ids' => ['one']];
        };
        $first = $fixture->store->publish($id, $write);
        $second = $fixture->store->publish($id, $write);
        $prefix = AtomicFeedStore::PREFIX.'/'.$id.'/';
        touch($this->dir.'/'.$prefix.$first['file'], time() - 172800);
        touch($this->dir.'/'.$prefix.substr($first['file'], 0, -4).'.json', time() - 172800);
        $third = $fixture->store->publish($id, $write);
        self::assertFalse($fixture->filesystem->fileExists($prefix.$first['file']));
        self::assertTrue($fixture->filesystem->fileExists($prefix.$second['file']));
        self::assertTrue($fixture->filesystem->fileExists($prefix.$third['file']));
        self::assertSame($third, $fixture->store->current($id));
    }

    private function storage(): UnitStorageFixture
    {
        return new UnitStorageFixture($this->dir, $this->createMock(Connection::class));
    }

}
