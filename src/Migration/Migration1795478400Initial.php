<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1795478400Initial extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795478400;
    }
    public function update(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_account` (`id` BINARY(16) NOT NULL, `name` VARCHAR(255) NOT NULL, `settings` JSON NOT NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_location` (`id` BINARY(16) NOT NULL, `account_id` BINARY(16) NOT NULL, `name` VARCHAR(255) NOT NULL, `district` VARCHAR(255) NOT NULL, `settings` JSON NOT NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`), CONSTRAINT `fk.stpi_bz_location.account_id` FOREIGN KEY (`account_id`) REFERENCES `stpi_bz_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_feed` (`id` BINARY(16) NOT NULL, `account_id` BINARY(16) NOT NULL, `name` VARCHAR(255) NOT NULL, `sales_channel_id` BINARY(16) NOT NULL, `language_id` BINARY(16) NOT NULL, `product_stream_id` BINARY(16) NULL, `enabled` TINYINT(1) NOT NULL, `settings` JSON NOT NULL, `token_hash` VARCHAR(255) NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`), UNIQUE KEY `uniq.stpi_bz_feed.token_hash` (`token_hash`), CONSTRAINT `fk.stpi_bz_feed.account_id` FOREIGN KEY (`account_id`) REFERENCES `stpi_bz_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE, CONSTRAINT `fk.stpi_bz_feed.sales_channel_id` FOREIGN KEY (`sales_channel_id`) REFERENCES `sales_channel` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE, CONSTRAINT `fk.stpi_bz_feed.language_id` FOREIGN KEY (`language_id`) REFERENCES `language` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE, CONSTRAINT `fk.stpi_bz_feed.product_stream_id` FOREIGN KEY (`product_stream_id`) REFERENCES `product_stream` (`id`) ON DELETE SET NULL ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_mapping` (`id` BINARY(16) NOT NULL, `feed_id` BINARY(16) NOT NULL, `shopware_category_id` VARCHAR(255) NOT NULL, `bazaraki_category` VARCHAR(255) NOT NULL, `attributes` JSON NOT NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`), UNIQUE KEY `uniq.stpi_bz_mapping.feed_category` (`feed_id`, `shopware_category_id`), CONSTRAINT `fk.stpi_bz_mapping.feed_id` FOREIGN KEY (`feed_id`) REFERENCES `stpi_bz_feed` (`id`) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_listing_override` (`id` BINARY(16) NOT NULL, `feed_id` BINARY(16) NOT NULL, `product_id` VARCHAR(255) NOT NULL, `settings` JSON NOT NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`), UNIQUE KEY `uniq.stpi_bz_override.feed_product` (`feed_id`, `product_id`), CONSTRAINT `fk.stpi_bz_listing_override.feed_id` FOREIGN KEY (`feed_id`) REFERENCES `stpi_bz_feed` (`id`) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS `stpi_bz_build` (`id` BINARY(16) NOT NULL, `feed_id` BINARY(16) NOT NULL, `state` VARCHAR(255) NOT NULL, `report` JSON NOT NULL, `created_at` DATETIME(3) NOT NULL, `updated_at` DATETIME(3) NULL, PRIMARY KEY (`id`), INDEX `idx.stpi_bz_build.feed_date` (`feed_id`, `created_at`), CONSTRAINT `fk.stpi_bz_build.feed_id` FOREIGN KEY (`feed_id`) REFERENCES `stpi_bz_feed` (`id`) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    public function updateDestructive(Connection $connection): void
    {
    }
}
