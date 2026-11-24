<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Core\IntegrationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument,InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'stpi:bazaraki:feed', description:'Validate selected listings or build an approved Bazaraki feed')]
final class FeedCommand extends Command
{
    public function __construct(private readonly FeedBuilder $builder)
    {
        parent::__construct();
    }
    protected function configure(): void
    {
        $this->addArgument('feed', InputArgument::REQUIRED, 'Feed UUID')->addOption('publish', null, InputOption::VALUE_NONE, 'Publish only with confirmed official contract and enabled feed');
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $result = $this->builder->build((string)$input->getArgument('feed'), Context::createDefaultContext(), !$input->getOption('publish'));
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        } catch (IntegrationException $e) {
            $output->writeln($e->errorCode);
            return self::FAILURE;
        }
    }
}
