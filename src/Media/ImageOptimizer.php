<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Media;

use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature,FeatureAccessGuard};

final readonly class ImageOptimizer
{
    public function __construct(private FeatureAccessGuard $guard)
    {
    }
    public function optimize(string $source, string $destination, int $maxDimension = 1600, int $quality = 85): void
    {
        $this->guard->require(Feature::Media);
        if ($maxDimension < 100 || $maxDimension > 4096 || $quality < 30 || $quality > 95 || !is_file($source) || filesize($source) > 20971520 || realpath($source) === realpath($destination)) {
            throw new IntegrationException('invalid_image');
        }
        $info = @getimagesize($source);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 20000000 || !in_array($info['mime'], ['image/jpeg','image/png','image/webp'], true)) {
            throw new IntegrationException('invalid_image');
        }
        $image = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($source), 'image/png' => @imagecreatefrompng($source), 'image/webp' => @imagecreatefromwebp($source)
        };
        if ($image === false) {
            throw new IntegrationException('invalid_image');
        }
        $ratio = min(1, $maxDimension / max($info[0], $info[1]));
        $out = imagecreatetruecolor(max(1, (int) round($info[0] * $ratio)), max(1, (int) round($info[1] * $ratio)));
        try {
            $white = imagecolorallocate($out, 255, 255, 255);
            if ($white === false) {
                throw new IntegrationException('image_write_failed', 500);
            }
            imagefill($out, 0, 0, $white);
            imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $info[0], $info[1]);
            if (!imagejpeg($out, $destination, $quality)) {
                throw new IntegrationException('image_write_failed', 500);
            }
        } finally {
            imagedestroy($image);
            imagedestroy($out);
        }
    }
}
