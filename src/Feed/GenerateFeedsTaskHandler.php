<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(handles:GenerateFeedsTask::class)]
final class GenerateFeedsTaskHandler extends ScheduledTaskHandler
{
    public function __construct(EntityRepository $scheduledTaskRepository, LoggerInterface $logger, private readonly ConfigurationService $config, private readonly MessageBusInterface $bus, private readonly Connection $connection, private readonly FeedArtifactGarbageCollector $artifacts)
    {
        parent::__construct($scheduledTaskRepository, $logger);
    }
    public function run(): void
    {
        if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
            return;
        }
        $this->artifacts->collect();
        $context = Context::createCLIContext();
        for ($page = 1;;++$page) {
            $feeds = $this->config->list('feed', $context, null, 100, $page);
            foreach ($feeds as $feed) {
                // Retention also applies when a configured feed is disabled and produces no new reports.
                $this->config->purgeExpiredBuilds($feed['id']);
                if ($feed['enabled']) {
                    $this->bus->dispatch(new GenerateFeedMessage($feed['id']));
                }
            }if (count($feeds) < 100) {
                break;
            }
        }
    }
}
