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
        // Read only Shopware's configured public filesystem. Never fetch caller-supplied URLs.
        $stream = $this->filesystem->readStream($media->getPath());
        $source = tempnam(sys_get_temp_dir(), 'stpi-bz-src-');
        $target = tempnam(sys_get_temp_dir(), 'stpi-bz-dst-');
        if ($source === false || $target === false) {
            if (is_resource($stream)) {
                fclose($stream);
            }if ($source !== false) {
                unlink($source);
            }throw new IntegrationException('image_write_failed', 500);
        }
        $newId = null;
        try {
            $out = fopen($source, 'wb');
            if ($out === false) {
                throw new IntegrationException('image_write_failed', 500);
            }
            try {
                $copied = stream_copy_to_stream($stream, $out, 20971521);
            } finally {
                fclose($out);
                fclose($stream);
            }
            if ($copied === false || $copied > 20971520) {
                throw new IntegrationException('invalid_image');
            }
            $this->optimizer->optimize($source, $target);
            $size = filesize($target);
            if ($size === false) {
                throw new IntegrationException('image_write_failed', 500);
            }
            $newId = Uuid::randomHex();
            $this->media->create([['id' => $newId,'private' => false,'alt' => 'Bazaraki listing image derivative']], $context);
            $this->saver->persistFileToMedia(new MediaFile($target, 'image/jpeg', 'jpg', $size), 'stpi-bazaraki-'.$mediaId.'-'.substr($newId, 0, 8), $newId, $context);
            return ['mediaId' => $newId,'bytes' => $size,'source' => 'local_shopware_media'];
        } catch (\Throwable $e) {
            if ($newId !== null) {
                $this->media->delete([['id' => $newId]], $context);
            }throw $e;
        } finally {
            unlink($source);
            unlink($target);
        }
    }
}
