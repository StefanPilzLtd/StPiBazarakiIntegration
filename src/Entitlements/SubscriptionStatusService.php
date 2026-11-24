<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

final readonly class SubscriptionStatusService
{
    public function __construct(private EntitlementService $entitlements)
    {
    }
    /** @return array<string, mixed> */
    public function status(): array
    {
        $features = [];
        foreach (Feature::cases() as $feature) {
            $features[$feature->value] = $this->entitlements->allows($feature);
        }
        // Evaluation gates: no registered catalogue or confirmed native Store refresh service.
        // Change only after the official account/Store integration has been configured and tested.
        return ['tier' => $this->entitlements->tier()->value, 'features' => $features, 'checkoutCatalogRegistered' => false, 'nativeRefreshAvailable' => false];
    }
}
