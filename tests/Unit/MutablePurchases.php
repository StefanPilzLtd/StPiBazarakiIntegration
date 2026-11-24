<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use StPiBazarakiIntegration\Entitlements\PurchaseProvider;

final class MutablePurchases implements PurchaseProvider
{
    /** @param list<string> $active */
    public function __construct(public array $purchases = [])
    {
    }
    public function active(string $identifier): bool
    {
        return in_array($identifier, $this->purchases, true);
    }
}
