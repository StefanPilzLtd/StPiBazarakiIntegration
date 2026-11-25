<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

final readonly class FeedJobFailedSubscriber implements EventSubscriberInterface
{
    public function __construct(private FeedJobs $jobs)
    {
    }
    public static function getSubscribedEvents(): array
    {
        // Run after Symfony's retry listener has made its decision.
        return [WorkerMessageFailedEvent::class => ['failed', -200]];
    }
    public function failed(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if ($message instanceof GenerateFeedMessage && !$event->willRetry()) {
            $this->jobs->deliveryFailed($message->jobId);
        }
    }
}
