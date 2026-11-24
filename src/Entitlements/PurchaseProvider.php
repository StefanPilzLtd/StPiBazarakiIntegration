<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

interface PurchaseProvider
{
    public function active(string $identifier): bool;
}
