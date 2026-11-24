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
        if ($this->container === null) {
            throw new \LogicException('Plugin container is unavailable');
        }
        $connection = $this->container->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new \LogicException('Database connection is unavailable');
        }
        foreach (['stpi_bz_build','stpi_bz_listing_override','stpi_bz_mapping','stpi_bz_feed','stpi_bz_location','stpi_bz_account'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $project = $this->container->getParameter('kernel.project_dir');
        if (!is_string($project)) {
            throw new \LogicException('Project path is unavailable');
        }
        $path = $project . '/files/stpi-bazaraki';
        (new \Symfony\Component\Filesystem\Filesystem())->remove($path);
    }
}
