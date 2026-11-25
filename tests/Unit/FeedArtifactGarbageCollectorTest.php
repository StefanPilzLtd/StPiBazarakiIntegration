<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use League\Flysystem\{Filesystem, UnableToDeleteFile};
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\{LoggerInterface, NullLogger};
use StPiBazarakiIntegration\Feed\FeedArtifactGarbageCollector;

final class FeedArtifactGarbageCollectorTest extends TestCase
{
    public function testOnlyRecognizedOldObjectsWithoutPointersAreDeleted(): void
    {
        [$fs, $db, $collector] = $this->fixture();
        $old = $this->path('a', 'b', 'xml');
        $recent = $this->path('a', 'c', 'xml');
        $unknown = 'stpi-bazaraki/'.str_repeat('a', 32).'/merchant-note.txt';
        $foreign = 'another-plugin/'.str_repeat('a', 32).'/'.str_repeat('b', 64).'-'.str_repeat('0', 16).'.xml';
        $fs->write($old, 'old orphan', ['timestamp' => time() - 90000]);
        $fs->write($recent, 'recent orphan');
        $fs->write($unknown, 'not a generated object', ['timestamp' => time() - 90000]);
        $fs->write($foreign, 'another plugin', ['timestamp' => time() - 90000]);
        self::assertSame(1, $collector->collect());
        self::assertFalse($fs->fileExists($old));
        self::assertTrue($fs->fileExists($recent));
        self::assertTrue($fs->fileExists($unknown));
        self::assertTrue($fs->fileExists($foreign));
    }

    public function testCurrentAndPreviousXmlAndJsonAreProtectedEvenWhenVeryOld(): void
    {
        [$fs, $db, $collector] = $this->fixture($this->pointer('a', 'b'));
        $currentXml = $this->path('a', 'b', 'xml');
        $currentJson = $this->path('a', 'b', 'json');
        $previousXml = $this->path('a', 'c', 'xml');
        $previousJson = $this->path('a', 'c', 'json');
        $orphan = $this->path('a', 'd', 'xml');
        foreach ([$currentXml, $previousXml, $previousJson, $orphan] as $path) {
            $fs->write($path, 'old object', ['timestamp' => time() - 90000]);
        }
        $fs->write($currentJson, json_encode($this->manifest('b', 'c'), JSON_THROW_ON_ERROR), ['timestamp' => time() - 90000]);
        self::assertSame(1, $collector->collect());
        foreach ([$currentXml, $currentJson, $previousXml, $previousJson] as $path) {
            self::assertTrue($fs->fileExists($path), $path.' must remain protected.');
        }
        self::assertFalse($fs->fileExists($orphan));
    }

    #[DataProvider('invalidManifests')]
    public function testInvalidOrUnreadableManifestPreservesWholeFeedButNotOtherOrphans(string $case): void
    {
        $pointers = $this->pointer('a', 'b');
        if ($case === 'invalidPointer') {
            $pointers[0]['manifest_path'] = '../outside.json';
        }
        [$fs, $db, $collector] = $this->fixture($pointers);
        $held = $this->path('a', 'e', 'xml');
        $other = $this->path('c', 'f', 'xml');
        $fs->write($held, 'keep entire uncertain feed', ['timestamp' => time() - 90000]);
        $fs->write($other, 'orphan of another feed', ['timestamp' => time() - 90000]);
        if ($case !== 'missing' && $case !== 'invalidPointer') {
            $manifest = $this->manifest('b', 'd');
            if ($case === 'mismatchedFile') {
                $manifest['file'] = basename($this->path('a', 'e', 'xml'));
            } elseif ($case === 'invalidPrevious') {
                $manifest['previousFile'] = '../do-not-traverse.xml';
            } elseif ($case === 'missingPrevious') {
                unset($manifest['previousFile']);
            } elseif ($case === 'invalidBytes') {
                $manifest['bytes'] = '100';
            }
            $body = $case === 'invalidJson' ? '{bad' : json_encode($manifest, JSON_THROW_ON_ERROR);
            $fs->write($this->path('a', 'b', 'json'), $body, ['timestamp' => time() - 90000]);
        }
        self::assertSame(1, $collector->collect());
        self::assertTrue($fs->fileExists($held));
        self::assertFalse($fs->fileExists($other));
        if ($case !== 'missing' && $case !== 'invalidPointer') {
            self::assertTrue($fs->fileExists($this->path('a', 'b', 'json')));
        }
    }

    /** @return iterable<string,array{string}> */
    public static function invalidManifests(): iterable
    {
        foreach (['missing', 'invalidPointer', 'invalidJson', 'mismatchedFile', 'invalidPrevious', 'missingPrevious', 'invalidBytes'] as $case) {
            yield $case => [$case];
        }
    }

    public function testCallerTransactionIsNeverJoinedForDeletion(): void
    {
        [$fs, $db] = $this->fixture();
        $db->method('isTransactionActive')->willReturn(true);
        $db->expects(self::never())->method('transactional');
        $db->expects(self::never())->method('fetchOne');
        $path = $this->path('a', 'b', 'xml');
        $fs->write($path, 'keep during caller transaction', ['timestamp' => time() - 90000]);
        $collector = new FeedArtifactGarbageCollector($fs, $db, new NullLogger());
        self::assertSame(0, $collector->collect());
        self::assertTrue($fs->fileExists($path));
    }

    public function testBusyPublisherCausesSafeSkipWithoutDeletingAnything(): void
    {
        [$fs, $db] = $this->fixture();
        $busy = new class () extends \RuntimeException implements RetryableException {};
        $db->method('fetchOne')->willThrowException($busy);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug');
        $path = $this->path('a', 'b', 'xml');
        $fs->write($path, 'keep during publication', ['timestamp' => time() - 90000]);
        self::assertSame(0, (new FeedArtifactGarbageCollector($fs, $db, $logger))->collect());
        self::assertTrue($fs->fileExists($path));
    }

    public function testInactivePluginNeverCleansArtifacts(): void
    {
        [$fs, $db] = $this->fixture([], null, 0);
        $path = $this->path('a', 'b', 'xml');
        $fs->write($path, 'keep while plugin inactive', ['timestamp' => time() - 90000]);
        self::assertSame(0, (new FeedArtifactGarbageCollector($fs, $db, new NullLogger()))->collect());
        self::assertTrue($fs->fileExists($path));
    }

    public function testOneDeleteFailureDoesNotPreventOtherFeedCleanup(): void
    {
        $blocked = $this->path('a', 'b', 'xml');
        $adapter = new class ($blocked) extends InMemoryFilesystemAdapter {
            public function __construct(private readonly string $blocked)
            {
                parent::__construct();
            }
            public function delete(string $path): void
            {
                if ($path === $this->blocked) {
                    throw UnableToDeleteFile::atLocation($path);
                }
                parent::delete($path);
            }
        };
        [$fs, $db, $collector] = $this->fixture([], $adapter);
        $other = $this->path('c', 'd', 'xml');
        $fs->write($blocked, 'delete will fail', ['timestamp' => time() - 90000]);
        $fs->write($other, 'other feed orphan', ['timestamp' => time() - 90000]);
        self::assertSame(1, $collector->collect());
        self::assertTrue($fs->fileExists($blocked));
        self::assertFalse($fs->fileExists($other));
    }

    /**
     * @param list<array{feed_id:string,manifest_path:string}> $pointers
     *
     * @return array{Filesystem,Connection&MockObject,FeedArtifactGarbageCollector}
     */
    private function fixture(array $pointers = [], ?InMemoryFilesystemAdapter $adapter = null, int|false $active = 1): array
    {
        $fs = new Filesystem($adapter ?? new InMemoryFilesystemAdapter());
        $db = $this->createMock(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (callable $work): mixed => $work($db));
        $db->method('fetchOne')->willReturn($active);
        $db->method('fetchAllAssociative')->willReturn($pointers);
        return [$fs, $db, new FeedArtifactGarbageCollector($fs, $db, new NullLogger())];
    }

    /** @return list<array{feed_id:string,manifest_path:string}> */
    private function pointer(string $feed, string $hash): array
    {
        return [['feed_id' => str_repeat($feed, 32), 'manifest_path' => basename($this->path($feed, $hash, 'json'))]];
    }

    private function path(string $feed, string $hash, string $extension): string
    {
        return 'stpi-bazaraki/'.str_repeat($feed, 32).'/'.str_repeat($hash, 64).'-'.str_repeat('0', 16).'.'.$extension;
    }

    /** @return array<string,mixed> */
    private function manifest(string $current, ?string $previous): array
    {
        return ['file' => basename($this->path('a', $current, 'xml')), 'sha256' => str_repeat($current, 64), 'bytes' => 100, 'builtAt' => '2026-11-25T12:00:00Z', 'previousFile' => $previous === null ? null : basename($this->path('a', $previous, 'xml'))];
    }
}
