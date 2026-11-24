<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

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
        $store = new AtomicFeedStore($this->dir);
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
        self::assertSame('<test>last valid artifact</test>', file_get_contents($store->path($id)));
        self::assertSame([], glob($store->directory($id).'/.building-*'));
    }
    public function testPathTraversalRejected(): void
    {
        $this->expectException(IntegrationException::class);
        (new AtomicFeedStore($this->dir))->directory('../outside');
    }
    public function testConcurrentLockIsHeldDuringPublication(): void
    {
        $store = new AtomicFeedStore($this->dir);
        $id = str_repeat('a', 32);
        $lock = fopen($store->directory($id).'/build.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $store->publish($id, fn () => []);
            self::fail('second writer must fail');
        } catch (IntegrationException $e) {
            self::assertSame('feed_build_running', $e->errorCode);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    public function testPublicationsAcrossDifferentFeedsCannotRace(): void
    {
        $store = new AtomicFeedStore($this->dir);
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
    public function testInvalidManifestCannotEscapeStorageDirectory(): void
    {
        $store = new AtomicFeedStore($this->dir);
        $id = str_repeat('a', 32);
        self::assertNull($store->path($id));
        file_put_contents($store->directory($id).'/current.json', json_encode(['file' => '../outside.xml']));
        self::assertNull($store->path($id));
    }
    public function testTinyPublicationCannotReplaceLastGoodVersion(): void
    {
        $store = new AtomicFeedStore($this->dir);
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

}
