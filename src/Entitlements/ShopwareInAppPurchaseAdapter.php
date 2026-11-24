<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

use Shopware\Core\Framework\Store\InAppPurchase;

final readonly class ShopwareInAppPurchaseAdapter implements PurchaseProvider
{
    public function __construct(private InAppPurchase $purchases)
    {
    }
    public function active(string $identifier): bool
    {
        // Reset worker-local cached claims: verify expiry and current claims on each operation.
        $this->purchases->reset();
        return $this->purchases->isActive('StPiBazarakiIntegration', $identifier);
    }
}
