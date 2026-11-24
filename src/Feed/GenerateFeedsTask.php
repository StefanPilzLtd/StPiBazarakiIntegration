<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class GenerateFeedsTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'stpi_bazaraki.generate_feeds';
    }
    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
