<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class FeatureAccessGuard
{
    public function __construct(private EntitlementService $entitlements)
    {
    }
    public function require(Feature $feature): void
    {
        if (!$this->entitlements->allows($feature)) {
            throw new IntegrationException('entitlement_required', 403);
        }
    }
}
