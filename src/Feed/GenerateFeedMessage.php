<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

final readonly class GenerateFeedMessage implements AsyncMessageInterface
{
    public function __construct(public string $feedId)
    {
    }
}
