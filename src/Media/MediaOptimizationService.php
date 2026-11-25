<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Media;

use League\Flysystem\FilesystemOperator;
use Shopware\Core\Content\Media\File\{FileSaver,MediaFile};
use Shopware\Core\Content\Media\{MediaCollection,MediaEntity};
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature,FeatureAccessGuard};

final readonly class MediaOptimizationService
{
    /** @param EntityRepository<MediaCollection> $media */
    public function __construct(private EntityRepository $media, private FilesystemOperator $filesystem, private FileSaver $saver, private ImageOptimizer $optimizer, private FeatureAccessGuard $guard)
    {
    }
    /** @return array{mediaId:string,bytes:int,source:string} */
    public function optimize(string $mediaId, Context $context): array
    {
        $this->guard->require(Feature::Media);
        ConfigurationService::id($mediaId);
        $media = $this->media->search(new Criteria([$mediaId]), $context)->getEntities()->first();
        if (!$media instanceof MediaEntity || $media->isPrivate() || !$media->hasFile()) {
            throw new IntegrationException('invalid_image');
        }
        if (($media->getFileSize() ?? 0) > 20971520) {
            throw new IntegrationException('invalid_image');
        }
        // Native Core media code uses the system temporary directory; tmpfile adds handle-owned cleanup.
        // Persistent output still goes exclusively through Shopware's FileSaver/public Flysystem.
        $sourceTemp = null;
        $targetTemp = null;
        $stream = null;
        $newId = null;
        try {
            $sourceTemp = tmpfile();
            $targetTemp = tmpfile();
            if ($sourceTemp === false || $targetTemp === false) {
                throw new IntegrationException('image_write_failed', 500);
            }
            $sourcePath = stream_get_meta_data($sourceTemp)['uri'] ?? null;
            $targetPath = stream_get_meta_data($targetTemp)['uri'] ?? null;
            $temporaryDirectory = realpath(sys_get_temp_dir());
            if (!is_string($sourcePath) || !is_string($targetPath) || $temporaryDirectory === false || realpath(dirname($sourcePath)) !== $temporaryDirectory || realpath(dirname($targetPath)) !== $temporaryDirectory) {
                throw new IntegrationException('image_write_failed', 500);
            }
            // Read only Shopware's configured public filesystem; never accept a caller-supplied path or URL.
            $stream = $this->filesystem->readStream($media->getPath());
            if (!is_resource($stream)) {
                throw new IntegrationException('invalid_image');
            }
            $copied = stream_copy_to_stream($stream, $sourceTemp, 20971521);
            if ($copied === false || $copied === 0 || $copied > 20971520) {
                throw new IntegrationException('invalid_image');
            }
            if (!fflush($sourceTemp)) {
                throw new IntegrationException('image_write_failed', 500);
            }
            $this->optimizer->optimize($sourcePath, $targetPath);
            clearstatcache(true, $targetPath);
            $size = filesize($targetPath);
            if ($size === false || $size === 0) {
                throw new IntegrationException('image_write_failed', 500);
            }
            $newId = Uuid::randomHex();
            $this->media->create([['id' => $newId,'private' => false,'alt' => 'Bazaraki listing image derivative']], $context);
            $this->saver->persistFileToMedia(new MediaFile($targetPath, 'image/jpeg', 'jpg', $size), 'stpi-bazaraki-'.$mediaId.'-'.substr($newId, 0, 8), $newId, $context);
            return ['mediaId' => $newId,'bytes' => $size,'source' => 'local_shopware_media'];
        } catch (\Throwable $e) {
            if ($newId !== null) {
                $this->media->delete([['id' => $newId]], $context);
            }throw $e;
        } finally {
            // Close every successfully allocated resource, including partial allocation/read failures.
            foreach ([$sourceTemp, $targetTemp, $stream] as $resource) {
                if (is_resource($resource)) {
                    fclose($resource);
                }
            }
        }
    }
}
