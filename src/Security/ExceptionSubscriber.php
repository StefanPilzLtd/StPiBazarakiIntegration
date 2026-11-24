<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Security;

use StPiBazarakiIntegration\Core\IntegrationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

final class ExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['kernel.exception' => ['onException',50]];
    }
    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof IntegrationException) {
            $event->setResponse(new JsonResponse(['errors' => [['code' => 'STPI_BAZARAKI.'.$exception->errorCode,'status' => (string)$exception->httpStatus]]], $exception->httpStatus, ['Cache-Control' => 'no-store']));
        }
    }
}
