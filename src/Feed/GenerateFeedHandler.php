<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GenerateFeedHandler
{
    public function __construct(private FeedBuilder $builder, private Connection $connection)
    {
    }
    public function __invoke(GenerateFeedMessage $message): void
    {
        if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
            return;
        }
        try {
            $this->builder->build($message->feedId, Context::createDefaultContext(), false);
        } catch (\StPiBazarakiIntegration\Core\IntegrationException $exception) {
            if ($exception->errorCode === 'feed_build_running') {
                throw $exception;
            }
            throw new \Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException($exception->errorCode, 0, $exception);
        }
    }
}
