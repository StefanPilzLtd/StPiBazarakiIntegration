<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

final readonly class EntitlementService
{
    public function __construct(private PurchaseProvider $purchases, private FeatureDependencyResolver $resolver)
    {
    }
    public function tier(): SubscriptionTier
    {
        if ($this->purchases->active('advanced')) {
            return SubscriptionTier::Advanced;
        }
        return $this->purchases->active('professional') ? SubscriptionTier::Professional : SubscriptionTier::Basic;
    }
    public function allows(Feature $feature): bool
    {
        // No official lead API has been verified. A purchase must never enable a private API.
        if ($feature === Feature::LeadManagement) {
            return false;
        }
        return in_array($feature, $this->resolver->forTier($this->tier()), true) || $this->purchases->active($feature->value);
    }
}
