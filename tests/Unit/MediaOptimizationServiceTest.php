<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Media\File\{FileSaver, MediaFile};
use Shopware\Core\Content\Media\{MediaCollection, MediaEntity};
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver};
use StPiBazarakiIntegration\Media\{ImageOptimizer, MediaOptimizationService};

final class MediaOptimizationServiceTest extends TestCase
{
    public function testDerivativeUsesNativeSaverAndReleasesTemporaryFiles(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $input = $this->imageStream();
        $sourcePath = stream_get_meta_data($input)['uri'];
        $sourceHash = hash_file('sha256', $sourcePath);
        $before = $this->streamIds();
        $filesystem->expects(self::once())->method('readStream')->with('media/source.png')->willReturn($input);
        $createdId = null;
        $media->expects(self::once())->method('create')->willReturnCallback(function (array $rows, Context $actual) use (&$createdId, $context): EntityWrittenContainerEvent {
            self::assertSame($context, $actual);
            self::assertFalse($rows[0]['private']);
            $createdId = $rows[0]['id'];
            self::assertTrue(Uuid::isValid($createdId));
            return $this->createStub(EntityWrittenContainerEvent::class);
        });
        $target = null;
        $saver->expects(self::once())->method('persistFileToMedia')->willReturnCallback(function (MediaFile $file, string $name, string $id, Context $actual) use (&$target, &$createdId, $context, $entity, $sourcePath, $sourceHash): void {
            $target = $file->getFileName();
            self::assertSame(realpath(sys_get_temp_dir()), realpath(dirname($target)));
            self::assertSame('image/jpeg', $file->getMimeType());
            self::assertSame('jpg', $file->getFileExtension());
            self::assertSame([800, 400], array_slice(getimagesize($target), 0, 2));
            self::assertSame($createdId, $id);
            self::assertSame($context, $actual);
            self::assertStringStartsWith('stpi-bazaraki-'.$entity->getId().'-', $name);
            self::assertGreaterThan(0, $file->getFileSize());
            self::assertSame($sourceHash, hash_file('sha256', $sourcePath), 'The original public media stream must remain unchanged.');
        });
        $media->expects(self::never())->method('delete');
        $result = $this->service($media, $filesystem, $saver)->optimize($entity->getId(), $context);
        self::assertSame($createdId, $result['mediaId']);
        self::assertSame('local_shopware_media', $result['source']);
        self::assertGreaterThan(0, $result['bytes']);
        self::assertIsString($target);
        self::assertFileDoesNotExist($target);
        self::assertFalse(is_resource($input));
        $this->assertNoNewStreams($before);
    }

    public function testSaverFailureRemovesNewMediaAndAlwaysReleasesTemporaryFiles(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $input = $this->imageStream();
        $before = $this->streamIds();
        $filesystem->method('readStream')->willReturn($input);
        $media->expects(self::once())->method('create');
        $newId = null;
        $target = null;
        $failure = new \RuntimeException('native saver failed');
        $saver->expects(self::once())->method('persistFileToMedia')->willReturnCallback(static function (MediaFile $file, string $name, string $id) use (&$target, &$newId, $failure): void {
            $target = $file->getFileName();
            $newId = $id;
            throw $failure;
        });
        $media->expects(self::once())->method('delete')->willReturnCallback(function (array $rows) use (&$newId): EntityWrittenContainerEvent {
            self::assertSame([['id' => $newId]], $rows);
            return $this->createStub(EntityWrittenContainerEvent::class);
        });
        try {
            $this->service($media, $filesystem, $saver)->optimize($entity->getId(), $context);
            self::fail('Native persistence failure must propagate.');
        } catch (\RuntimeException $error) {
            self::assertSame($failure, $error);
        }
        self::assertIsString($target);
        self::assertFileDoesNotExist($target);
        self::assertFalse(is_resource($input));
        $this->assertNoNewStreams($before);
    }

    public function testSourceReadFailureReleasesBothTemporaryFiles(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $before = $this->streamIds();
        $failure = new \RuntimeException('public filesystem unavailable');
        $filesystem->expects(self::once())->method('readStream')->willThrowException($failure);
        $media->expects(self::never())->method('create');
        $saver->expects(self::never())->method('persistFileToMedia');
        try {
            $this->service($media, $filesystem, $saver)->optimize($entity->getId(), $context);
            self::fail('Source failure must propagate.');
        } catch (\RuntimeException $error) {
            self::assertSame($failure, $error);
        }
        $this->assertNoNewStreams($before);
    }

    public function testSizeOverflowInSourceCannotLeaveResourcesOrCreateMedia(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $input = tmpfile();
        self::assertIsResource($input);
        self::assertTrue(ftruncate($input, 20971521));
        $before = $this->streamIds();
        $filesystem->expects(self::once())->method('readStream')->willReturn($input);
        $media->expects(self::never())->method('create');
        $saver->expects(self::never())->method('persistFileToMedia');
        $this->assertRejected($this->service($media, $filesystem, $saver), $entity->getId(), $context, 'invalid_image');
        self::assertFalse(is_resource($input));
        $this->assertNoNewStreams($before);
    }

    public function testInvalidImageCannotCreateMediaAndReleasesResources(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $input = tmpfile();
        self::assertIsResource($input);
        fwrite($input, 'not an image');
        rewind($input);
        $before = $this->streamIds();
        $filesystem->method('readStream')->willReturn($input);
        $media->expects(self::never())->method('create');
        $saver->expects(self::never())->method('persistFileToMedia');
        $this->assertRejected($this->service($media, $filesystem, $saver), $entity->getId(), $context, 'invalid_image');
        self::assertFalse(is_resource($input));
        $this->assertNoNewStreams($before);
    }

    public function testEmptySourceCannotCreateMediaAndReleasesResources(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $input = tmpfile();
        self::assertIsResource($input);
        $before = $this->streamIds();
        $filesystem->method('readStream')->willReturn($input);
        $media->expects(self::never())->method('create');
        $saver->expects(self::never())->method('persistFileToMedia');
        $this->assertRejected($this->service($media, $filesystem, $saver), $entity->getId(), $context, 'invalid_image');
        self::assertFalse(is_resource($input));
        $this->assertNoNewStreams($before);
    }

    public function testPrivateMediaIsRejectedBeforeFilesystemAccess(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $entity->setPrivate(true);
        $filesystem->expects(self::never())->method('readStream');
        $media->expects(self::never())->method('create');
        $this->assertRejected($this->service($media, $filesystem, $saver), $entity->getId(), $context, 'invalid_image');
    }

    public function testOversizedMetadataIsRejectedBeforeFilesystemAccess(): void
    {
        [$media, $filesystem, $saver, $context, $entity] = $this->boundaries();
        $entity->setFileSize(20971521);
        $filesystem->expects(self::never())->method('readStream');
        $media->expects(self::never())->method('create');
        $this->assertRejected($this->service($media, $filesystem, $saver), $entity->getId(), $context, 'invalid_image');
    }

    public function testBasicCannotReadMediaOrCreateTemporaryFiles(): void
    {
        $media = $this->createMock(EntityRepository::class);
        $filesystem = $this->createMock(FilesystemOperator::class);
        $saver = $this->createMock(FileSaver::class);
        $media->expects(self::never())->method('search');
        $filesystem->expects(self::never())->method('readStream');
        $saver->expects(self::never())->method('persistFileToMedia');
        $before = $this->streamIds();
        $this->assertRejected($this->service($media, $filesystem, $saver, false), Uuid::randomHex(), Context::createDefaultContext(), 'entitlement_required');
        $this->assertNoNewStreams($before);
    }

    /** @return array{EntityRepository<MediaCollection>&MockObject,FilesystemOperator&MockObject,FileSaver&MockObject,Context,MediaEntity} */
    private function boundaries(): array
    {
        $context = Context::createDefaultContext();
        $entity = new MediaEntity();
        $entity->setId(Uuid::randomHex());
        $entity->setPrivate(false);
        $entity->setPath('media/source.png');
        $entity->setFileSize(1);
        $media = $this->createMock(EntityRepository::class);
        $result = new EntitySearchResult('media', 1, new MediaCollection([$entity]), null, new Criteria([$entity->getId()]), $context);
        $media->expects(self::once())->method('search')->willReturn($result);
        return [$media, $this->createMock(FilesystemOperator::class), $this->createMock(FileSaver::class), $context, $entity];
    }

    /** @param EntityRepository<MediaCollection> $media */
    private function service(EntityRepository $media, FilesystemOperator $filesystem, FileSaver $saver, bool $premium = true): MediaOptimizationService
    {
        $guard = new FeatureAccessGuard(new EntitlementService(new MutablePurchases($premium ? ['professional'] : []), new FeatureDependencyResolver()));
        return new MediaOptimizationService($media, $filesystem, $saver, new ImageOptimizer($guard), $guard);
    }

    /** @return resource */
    private function imageStream()
    {
        $stream = tmpfile();
        self::assertIsResource($stream);
        $image = imagecreatetruecolor(800, 400);
        imagepng($image, $stream);
        imagedestroy($image);
        rewind($stream);
        return $stream;
    }

    /** @return list<int> */
    private function streamIds(): array
    {
        return array_keys(get_resources('stream'));
    }

    /** @param list<int> $before */
    private function assertNoNewStreams(array $before): void
    {
        self::assertSame([], array_values(array_diff($this->streamIds(), $before)), 'All service temporary/source streams must be closed.');
    }

    private function assertRejected(MediaOptimizationService $service, string $id, Context $context, string $code): void
    {
        try {
            $service->optimize($id, $context);
            self::fail('Invalid media operation must fail.');
        } catch (IntegrationException $error) {
            self::assertSame($code, $error->errorCode);
        }
    }
}
