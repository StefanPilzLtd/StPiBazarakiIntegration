<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Analytics;

use StPiBazarakiIntegration\Entitlements\{Feature,FeatureAccessGuard};
use StPiBazarakiIntegration\Pricing\DecimalPrice;

final readonly class ProfitabilityCalculator
{
    public function __construct(private FeatureAccessGuard $guard)
    {
    }
    /** @return array{source:string,netRevenue:string,cost:string,netProfit:string} */
    public function calculate(string $gross, string $taxRate, string $cost, string $listingFee, string $promotionFee): array
    {
        $this->guard->require(Feature::Analytics);
        $gross = DecimalPrice::checked($gross);
        $taxRate = DecimalPrice::checked($taxRate);
        $cost = DecimalPrice::checked($cost);
        $listingFee = DecimalPrice::checked($listingFee);
        $promotionFee = DecimalPrice::checked($promotionFee);
        $net = bcdiv($gross, bcadd('1', bcdiv($taxRate, '100', 8), 8), 8);
        $total = bcadd(bcadd($cost, $listingFee, 8), $promotionFee, 8);
        $profit = bcsub($net, $total, 8);
        return ['source' => 'merchant_supplied_costs_scenario','netRevenue' => DecimalPrice::round($net),'cost' => DecimalPrice::round($total),'netProfit' => (bccomp($profit, '0', 8) < 0 ? '-' : '').DecimalPrice::round(ltrim($profit, '-'))];
    }
}
