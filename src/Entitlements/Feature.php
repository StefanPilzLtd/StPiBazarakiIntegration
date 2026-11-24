<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Entitlements;

enum Feature: string
{
    case ListingOptimizer = 'listing-optimizer';
    case AdvancedPricing = 'advanced-pricing';
    case Media = 'image-optimization';
    case MultiAccount = 'multi-account';
    case Analytics = 'analytics';
    case LeadManagement = 'lead-management';
}
