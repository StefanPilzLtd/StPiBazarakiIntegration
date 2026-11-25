<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

final class StPiBazarakiIntegration extends Plugin
{
    public function uninstall(UninstallContext $context): void
    {
        parent::uninstall($context);
        if ($context->keepUserData()) {
            return;
        }
        if (!isset($this->container)) {
            throw new \LogicException('Plugin container is unavailable');
        }
        $connection = $this->container->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new \LogicException('Database connection is unavailable');
        }
        $filesystem = $this->container->get('shopware.filesystem.private');
        if (!$filesystem instanceof \League\Flysystem\FilesystemOperator) {
            throw new \LogicException('Private filesystem is unavailable');
        }
        foreach (['stpi_bz_feed_artifact','stpi_bz_build','stpi_bz_listing_override','stpi_bz_mapping','stpi_bz_feed','stpi_bz_location','stpi_bz_account'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $filesystem->deleteDirectory(\StPiBazarakiIntegration\Feed\AtomicFeedStore::PREFIX);
    }
}
