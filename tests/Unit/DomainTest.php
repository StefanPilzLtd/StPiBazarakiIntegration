<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, Feature, FeatureAccessGuard, FeatureDependencyResolver, SubscriptionTier};
use StPiBazarakiIntegration\Feed\RemovalGuard;
use StPiBazarakiIntegration\Listings\ListingIdentity;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\{DecimalPrice,PriceStrategy};
use StPiBazarakiIntegration\Security\{FeedToken,PublicUrl,SafeCsv};

final class DomainTest extends TestCase
{
    /** @return array<string,array{string,int,string}> */
    public static function rounding(): array
    {
        return ['half_up' => ['1.005',1,'1.01'],'no_double_round' => ['1.005',2,'1.00'],'zero' => ['0',1,'0.00'],'cents' => ['12.994',1,'12.99'],'nickel' => ['1.02',5,'1.00'],'nickel_up' => ['1.03',5,'1.05'],'euro' => ['100.50',100,'101.00'],'large' => ['9999999999.99',1,'9999999999.99']];
    }
    #[DataProvider('rounding')]
    public function testExactRounding(string $value, int $step, string $expected): void
    {
        self::assertSame($expected, DecimalPrice::round($value, $step));
    }
    /** @return array<string,array{string}> */
    public static function invalidPrices(): array
    {
        return ['negative' => ['-1'],'nan' => ['NAN'],'scientific' => ['1e6'],'comma' => ['1,20'],'spaces' => [' 1'],'plus' => ['+2'],'empty' => [''],'overflow' => ['99999999999.99'],'precision' => ['1.1234567']];
    }
    #[DataProvider('invalidPrices')]
    public function testInvalidDecimalRejected(string $value): void
    {
        $this->expectException(IntegrationException::class);
        DecimalPrice::checked($value);
    }
    public function testTax(): void
    {
        self::assertSame('119.00', DecimalPrice::gross('100', '19'));
        self::assertSame('100.00', DecimalPrice::gross('100', '0'));
    }
    /** @return array<string,array{array<string,mixed>,string}> */
    public static function pricing(): array
    {
        return ['fixed' => [['fixed' => '2.50'],'102.50'],'percent' => [['percent' => '10'],'110.00'],'discount' => [['percent' => '-20'],'80.00'],'margin' => [['cost' => '90','marginPercent' => '20'],'112.50'],'round' => [['percent' => '0.123','stepCents' => 5],'100.10']];
    }
    #[DataProvider('pricing')]
    public function testPricing(array $rule, string $expected): void
    {
        $p = new MutablePurchases(['professional']);
        $s = new PriceStrategy($this->guard($p));
        self::assertSame($expected, $s->calculate('100.00', $rule));
    }
    /** @return list<array{array<string,mixed>}> */
    public static function invalidRules(): array
    {
        return [[['fixed' => []]], [['percent' => true]], [['cost' => 0.1, 'marginPercent' => '20']], [['stepCents' => 1.5]], [['stepCents' => '5']], [['cost' => '20']], [['marginPercent' => '20']], [['marginPercent' => '100', 'cost' => '20']]];
    }
    #[DataProvider('invalidRules')]
    public function testInvalidRulesCannotSilentlyChangePrices(array $rule): void
    {
        $this->expectException(IntegrationException::class);
        (new PriceStrategy($this->guard(new MutablePurchases(['professional']))))->calculate('100', $rule);
    }
    public function testMarginCannotBeUndercutByStepRounding(): void
    {
        self::assertSame('100.05', (new PriceStrategy($this->guard(new MutablePurchases(['professional']))))->calculate('1', ['cost' => '100.01', 'marginPercent' => '0', 'stepCents' => 5]));
    }
    public function testZeroRoundingStepIsRejected(): void
    {
        $this->expectException(IntegrationException::class);
        DecimalPrice::round('10', 0);
    }
    public function testInvalidRemovalThresholdIsRejected(): void
    {
        $this->expectException(IntegrationException::class);
        (new RemovalGuard())->removed(['a'], ['a'], 100);
    }
    public function testFractionalCentMinimumCannotBeUndercutByTruncation(): void
    {
        $this->expectException(IntegrationException::class);
        (new PriceStrategy($this->guard(new MutablePurchases(['professional']))))->calculate('1.99', ['minimum' => '1.999']);
    }
    public function testPriceBoundsFailRatherThanAdvertiseBelowMargin(): void
    {
        $this->expectException(IntegrationException::class);
        (new PriceStrategy($this->guard(new MutablePurchases(['professional']))))->calculate('100', ['maximum' => '99']);
    }
    public function testExpiredEntitlementStopsPreviouslyCreatedPriceService(): void
    {
        $p = new MutablePurchases(['advanced']);
        $s = new PriceStrategy($this->guard($p));
        self::assertSame('100.00', $s->calculate('100', []));
        $p->purchases = [];
        $this->expectException(IntegrationException::class);
        $s->calculate('100', []);
    }
    /** @return array<string,array{array<string>,Feature,bool}> */
    public static function entitlements(): array
    {
        return ['basic' => [[],Feature::AdvancedPricing,false],'pro' => [['professional'],Feature::Media,true],'advanced' => [['advanced'],Feature::MultiAccount,true],'addon' => [['advanced-pricing'],Feature::AdvancedPricing,true],'unrelated' => [['analytics'],Feature::AdvancedPricing,false],'leads_always_closed' => [['advanced','lead-management'],Feature::LeadManagement,false],'pro_no_multi' => [['professional'],Feature::MultiAccount,false]];
    }
    #[DataProvider('entitlements')]
    public function testEntitlementMatrix(array $purchases, Feature $feature, bool $expected): void
    {
        $s = new EntitlementService(new MutablePurchases($purchases), new FeatureDependencyResolver());
        self::assertSame($expected, $s->allows($feature));
    }
    public function testTierOrder(): void
    {
        $s = new EntitlementService(new MutablePurchases(['professional','advanced']), new FeatureDependencyResolver());
        self::assertSame(SubscriptionTier::Advanced, $s->tier());
    }
    public function testTemplateOnlyUsesSuppliedData(): void
    {
        $s = new TextTemplate($this->guard(new MutablePurchases(['listing-optimizer'])));
        self::assertSame('Laptop α & β', $s->render('{{ name }}', ['name' => 'Laptop α & β']));
    }
    public function testMissingVariableIsNotInvented(): void
    {
        $s = new TextTemplate($this->guard(new MutablePurchases(['professional'])));
        $this->expectException(IntegrationException::class);
        $s->render('{{ model }}', ['name' => 'Laptop']);
    }
    public function testTemplateDoesNotEvaluateCode(): void
    {
        $s = new TextTemplate($this->guard(new MutablePurchases(['professional'])));
        $this->expectException(IntegrationException::class);
        $s->render('{{ system("id") }}', []);
    }
    /** @return array<string,array{bool,int,int,int,bool}> */
    public static function availability(): array
    {
        return ['stock' => [true,2,1,0,true],'sold' => [true,0,1,0,false],'inactive' => [false,10,1,0,false],'buffer' => [true,2,1,2,false],'minimum' => [true,1,2,0,false],'negative' => [true,-1,1,0,false]];
    }
    #[DataProvider('availability')]
    public function testAvailability(bool $active, int $stock, int $min, int $buffer, bool $expected): void
    {
        self::assertSame($expected, (new AvailabilityPolicy())->exportable($active, $stock, $min, $buffer));
    }
    public function testStableIdentity(): void
    {
        self::assertSame(ListingIdentity::externalId('a', 'b'), ListingIdentity::externalId('a', 'b'));
        self::assertNotSame(ListingIdentity::externalId('a', 'b'), ListingIdentity::externalId('a', 'c'));
    }
    /** @return array<string,array{array{?string,?string,?string,string},array{?string,?string,?string,string},bool}> */
    public static function catalogIdentities(): array
    {
        return [
            'manufacturer_is_not_product_identity' => [[null, 'brand', null, 'Laptop A'], [null, 'brand', null, 'Laptop B'], false],
            'same_ean_is_same_goods' => [['123', 'a', null, 'A'], ['123', 'b', null, 'B'], true],
            'scoped_mpn_is_same_goods' => [[null, 'brand', 'M1', 'A'], [null, 'brand', 'M1', 'B'], true],
            'mpn_is_manufacturer_specific' => [[null, 'a', 'M1', 'A'], [null, 'b', 'M1', 'A'], false],
            'unscoped_mpn_needs_model' => [[null, null, 'M1', 'A'], [null, null, 'M1', 'B'], false],
            'normalized_title_fallback' => [[null, 'brand', null, ' Laptop  A '], [null, 'brand', null, 'laptop a'], true],
        ];
    }
    #[DataProvider('catalogIdentities')]
    public function testCatalogIdentityDoesNotCollapseUnrelatedModels(array $first, array $second, bool $same): void
    {
        self::assertSame($same, ListingIdentity::catalogKey(...$first) === ListingIdentity::catalogKey(...$second));
    }
    public function testFingerprintIgnoresCaseAndWhitespace(): void
    {
        self::assertSame(ListingIdentity::fingerprint('1', '2', ' Laptop '), ListingIdentity::fingerprint('1', '2', 'laptop'));
    }
    public function testMassRemovalCountsIdsNotNetCount(): void
    {
        $this->expectException(IntegrationException::class);
        (new RemovalGuard())->removed(['a','b'], ['c','d']);
    }
    public function testEmptyFeedCannotReplaceGoodFeed(): void
    {
        $this->expectException(IntegrationException::class);
        (new RemovalGuard())->removed(['a'], []);
    }
    public function testDuplicateIdsCannotPublish(): void
    {
        $this->expectException(IntegrationException::class);
        (new RemovalGuard())->removed([], ['a','a']);
    }
    public function testSmallRemoval(): void
    {
        $ids = array_map(strval(...), range(1, 10));
        self::assertSame(['10'], (new RemovalGuard())->removed($ids, array_slice($ids, 0, 9)));
    }
    public function testTokenRotation(): void
    {
        $s = new FeedToken();
        $a = $s->issue();
        $b = $s->issue();
        self::assertTrue($s->matches($a['token'], $a['hash']));
        self::assertFalse($s->matches($a['token'], $b['hash']));
        self::assertFalse($s->matches('../file', null));
        self::assertNotSame($a['token'], $a['hash']);
    }
    /** @return array<string,array{string,bool}> */
    public static function urls(): array
    {
        return ['public' => ['https://cdn.example.com/a.jpg',true],'localhost' => ['https://localhost/a',false],'ip' => ['https://127.0.0.1/a',false],'ip_private' => ['https://10.0.0.1/a',false],'ipv6' => ['https://[::1]/a',false],'file' => ['file:///etc/passwd',false],'http' => ['http://cdn.example.com/a',false],'credentials' => ['https://user:pass@example.com/a',false],'fragment' => ['https://example.com/a#x',false],'port' => ['https://example.com:8080/a',false],'internal' => ['https://data.internal/a',false],'control' => ["https://example.com/a\r\nX:Y",false]];
    }
    #[DataProvider('urls')]
    public function testPublicImageUrls(string $value, bool $expected): void
    {
        self::assertSame($expected, PublicUrl::valid($value));
    }
    /** @return list<array{string}> */
    public static function formulas(): array
    {
        return [['=SUM(1,2)'],['+cmd'],['-1+2'],['@SUM(1)'],["\t=1"],[" \r@1"]];
    }
    #[DataProvider('formulas')]
    public function testCsvFormulaProtection(string $value): void
    {
        self::assertSame("'".$value, SafeCsv::cell($value));
    }
    public function testNewStockDuplicatesIgnoreDifferentShopwareRecords(): void
    {
        self::assertSame(ListingIdentity::contentFingerprint('EAN-123', '2', ['https://a.example.com/one.jpg']), ListingIdentity::contentFingerprint('EAN-123', '2', ['https://b.example.com/two.jpg']));
    }
    public function testUsedPhysicalPiecesNeedDifferentActualImages(): void
    {
        self::assertNotSame(ListingIdentity::contentFingerprint('EAN-123', '1', ['https://a.example.com/one.jpg']), ListingIdentity::contentFingerprint('EAN-123', '1', ['https://a.example.com/two.jpg']));
    }
    private function guard(MutablePurchases $p): FeatureAccessGuard
    {
        return new FeatureAccessGuard(new EntitlementService($p, new FeatureDependencyResolver()));
    }
}
