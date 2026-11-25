<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1795564800PrivateFeedPointer extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795564800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_feed_artifact` (`feed_id` BINARY(16) NOT NULL, `manifest_path` VARCHAR(255) NOT NULL, `updated_at` DATETIME(3) NOT NULL, PRIMARY KEY (`feed_id`), CONSTRAINT `fk.stpi_bz_feed_artifact.feed_id` FOREIGN KEY (`feed_id`) REFERENCES `stpi_bz_feed` (`id`) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
