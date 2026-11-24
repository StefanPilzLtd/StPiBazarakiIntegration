<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver};
use StPiBazarakiIntegration\Media\ImageOptimizer;

final class MediaTest extends TestCase
{
    public function testImageIsCopiedAndResizedWithoutChangingOriginal(): void
    {
        $dir = sys_get_temp_dir().'/stpi-bz-media-'.bin2hex(random_bytes(8));
        mkdir($dir);
        $source = $dir.'/source.png';
        $target = $dir.'/target.jpg';
        $image = imagecreatetruecolor(800, 400);
        imagepng($image, $source);
        imagedestroy($image);
        $before = hash_file('sha256', $source);
        $guard = new FeatureAccessGuard(new EntitlementService(new MutablePurchases(['professional']), new FeatureDependencyResolver()));
        try {
            (new ImageOptimizer($guard))->optimize($source, $target, 400);
            self::assertSame([400,200], array_slice(getimagesize($target), 0, 2));
            self::assertSame($before, hash_file('sha256', $source));
        } finally {
            foreach (glob($dir.'/*') as $p) {
                unlink($p);
            }rmdir($dir);
        }
    }
    public function testBasicCannotProcessImages(): void
    {
        $guard = new FeatureAccessGuard(new EntitlementService(new MutablePurchases(), new FeatureDependencyResolver()));
        $this->expectException(IntegrationException::class);
        (new ImageOptimizer($guard))->optimize('/etc/passwd', '/tmp/should-not-write.jpg');
    }
}
