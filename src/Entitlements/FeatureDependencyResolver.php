<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

final class FeatureDependencyResolver
{
    /**
     * @return list<Feature> */
    public function forTier(SubscriptionTier $tier): array
    {
        return match ($tier) {
            SubscriptionTier::Basic => [],
            SubscriptionTier::Professional => [Feature::ListingOptimizer, Feature::AdvancedPricing, Feature::Media],
            SubscriptionTier::Advanced => [Feature::ListingOptimizer, Feature::AdvancedPricing, Feature::Media, Feature::MultiAccount, Feature::Analytics],
        };
    }
}
