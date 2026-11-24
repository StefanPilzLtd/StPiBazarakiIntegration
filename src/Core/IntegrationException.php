<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core;

final class IntegrationException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus = 422)
    {
        parent::__construct($errorCode);
    }
}
