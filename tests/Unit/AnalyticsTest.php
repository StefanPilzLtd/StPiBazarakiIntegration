<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Analytics\ProfitabilityCalculator;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver, PurchaseProvider};

final class AnalyticsTest extends TestCase
{
    private function service(bool $active): ProfitabilityCalculator
    {
        $provider = new class ($active) implements PurchaseProvider {
            public function __construct(private bool $active)
            {
            }
            public function active(string $identifier): bool
            {
                return $this->active && $identifier === 'analytics';
            }
        };
        return new ProfitabilityCalculator(new FeatureAccessGuard(new EntitlementService($provider, new FeatureDependencyResolver())));
    }
    public function testMerchantSuppliedScenarioIsExplicitlyLabelled(): void
    {
        $result = $this->service(true)->calculate('119', '19', '60', '5', '2');
        self::assertSame('100.00', $result['netRevenue']);
        self::assertSame('67.00', $result['cost']);
        self::assertSame('33.00', $result['netProfit']);
        self::assertSame('merchant_supplied_costs_scenario', $result['source']);
    }
    public function testLossIsNotClampedToProfit(): void
    {
        self::assertSame('-10.00', $this->service(true)->calculate('100', '0', '110', '0', '0')['netProfit']);
    }
    public function testBasicCannotRunPaidScenarios(): void
    {
        $this->expectException(IntegrationException::class);
        $this->service(false)->calculate('100', '0', '50', '0', '0');
    }
}
