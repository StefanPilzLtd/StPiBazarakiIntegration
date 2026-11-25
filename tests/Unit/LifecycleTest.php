<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use League\Flysystem\{Filesystem, FilesystemOperator, UnableToDeleteDirectory};
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use StPiBazarakiIntegration\StPiBazarakiIntegration;
use Symfony\Component\DependencyInjection\Container;

final class LifecycleTest extends TestCase
{
    private string $directory;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/stpi-bz-lifecycle-'.bin2hex(random_bytes(12));
        $this->filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory));
        $this->filesystem->write('stpi-bazaraki/feed/current.xml', 'private generated feed');
        $this->filesystem->write('stpi-bazaraki/feed/nested/manifest.json', '{}');
        $this->filesystem->write('other-plugin/keep.txt', 'unrelated private data');
        $this->filesystem->write('stpi-bazaraki-other/keep.txt', 'similar prefix must survive');
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->directory);
    }

    public function testRemovingDataDropsExactlyOwnedTablesAndOnlyOwnedPrivateDirectory(): void
    {
        $statements = [];
        $database = $this->createMock(Connection::class);
        $database->expects(self::exactly(7))->method('executeStatement')->willReturnCallback(static function (string $sql) use (&$statements): int {
            $statements[] = $sql;
            return 0;
        });
        $plugin = $this->plugin($database, $this->filesystem);
        $plugin->uninstall($this->context($plugin, false));
        self::assertSame(array_map(static fn (string $table): string => 'DROP TABLE IF EXISTS `'.$table.'`', ['stpi_bz_feed_artifact', 'stpi_bz_build', 'stpi_bz_listing_override', 'stpi_bz_mapping', 'stpi_bz_feed', 'stpi_bz_location', 'stpi_bz_account']), $statements);
        self::assertFalse($this->filesystem->directoryExists('stpi-bazaraki'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testKeepingDataDoesNotResolveContainerOrChangePrivateFiles(): void
    {
        $plugin = new StPiBazarakiIntegration(true, dirname(__DIR__, 2));
        // No container is supplied: even dependency resolution would fail this test.
        $plugin->uninstall($this->context($plugin, true));
        self::assertSame('private generated feed', $this->filesystem->read('stpi-bazaraki/feed/current.xml'));
        self::assertSame('{}', $this->filesystem->read('stpi-bazaraki/feed/nested/manifest.json'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testMissingContainerFailsExplicitlyBeforeDeletingAnything(): void
    {
        $plugin = new StPiBazarakiIntegration(true, dirname(__DIR__, 2));
        try {
            $plugin->uninstall($this->context($plugin, false));
            self::fail('Missing container must stop uninstall.');
        } catch (\LogicException $error) {
            self::assertSame('Plugin container is unavailable', $error->getMessage());
        }
        self::assertTrue($this->filesystem->fileExists('stpi-bazaraki/feed/current.xml'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testWrongDatabaseServiceCannotDeletePrivateData(): void
    {
        $plugin = $this->plugin(new \stdClass(), $this->filesystem);
        try {
            $plugin->uninstall($this->context($plugin, false));
            self::fail('Invalid database must stop uninstall.');
        } catch (\LogicException $error) {
            self::assertSame('Database connection is unavailable', $error->getMessage());
        }
        self::assertTrue($this->filesystem->fileExists('stpi-bazaraki/feed/current.xml'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testDatabaseFailurePropagatesWithoutDeletingFilesOrContinuingDrops(): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('executeStatement')->with('DROP TABLE IF EXISTS `stpi_bz_feed_artifact`')->willThrowException(new \RuntimeException('database unavailable'));
        $plugin = $this->plugin($database, $this->filesystem);
        try {
            $plugin->uninstall($this->context($plugin, false));
            self::fail('Database failure must be reported.');
        } catch (\RuntimeException $error) {
            self::assertSame('database unavailable', $error->getMessage());
        }
        self::assertTrue($this->filesystem->fileExists('stpi-bazaraki/feed/current.xml'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testWrongFilesystemServiceIsRejectedBeforeAnyTableIsDropped(): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::never())->method('executeStatement');
        $plugin = $this->plugin($database, new \stdClass());
        try {
            $plugin->uninstall($this->context($plugin, false));
            self::fail('Invalid filesystem must be reported.');
        } catch (\LogicException $error) {
            self::assertSame('Private filesystem is unavailable', $error->getMessage());
        }
        self::assertTrue($this->filesystem->fileExists('stpi-bazaraki/feed/current.xml'));
        $this->assertUnrelatedFilesSurvive();
    }

    public function testFilesystemDeletionFailurePropagatesAndNeverTargetsAnotherDirectory(): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::exactly(7))->method('executeStatement')->willReturn(0);
        $filesystem = $this->createMock(FilesystemOperator::class);
        $filesystem->expects(self::once())->method('deleteDirectory')->with('stpi-bazaraki')->willThrowException(UnableToDeleteDirectory::atLocation('stpi-bazaraki', 'synthetic permission failure'));
        $plugin = $this->plugin($database, $filesystem);
        try {
            $plugin->uninstall($this->context($plugin, false));
            self::fail('Filesystem failure must be reported.');
        } catch (UnableToDeleteDirectory $error) {
            self::assertSame('stpi-bazaraki', $error->location());
        }
        $this->assertUnrelatedFilesSurvive();
    }

    private function plugin(object $database, object $filesystem): StPiBazarakiIntegration
    {
        $container = new Container();
        $container->set(Connection::class, $database);
        $container->set('shopware.filesystem.private', $filesystem);
        $plugin = new StPiBazarakiIntegration(true, dirname(__DIR__, 2));
        $plugin->setContainer($container);
        return $plugin;
    }

    private function context(StPiBazarakiIntegration $plugin, bool $keep): UninstallContext
    {
        return new UninstallContext($plugin, Context::createDefaultContext(), '6.7.16.2', '1.0.0', $this->createMock(MigrationCollection::class), $keep);
    }

    private function assertUnrelatedFilesSurvive(): void
    {
        self::assertSame('unrelated private data', $this->filesystem->read('other-plugin/keep.txt'));
        self::assertSame('similar prefix must survive', $this->filesystem->read('stpi-bazaraki-other/keep.txt'));
    }
}
