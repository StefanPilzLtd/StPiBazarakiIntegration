<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GenerateFeedHandler
{
    public function __construct(private FeedJobs $jobs)
    {
    }
    public function __invoke(GenerateFeedMessage $message): void
    {
        $this->jobs->run($message->jobId);
    }
}
