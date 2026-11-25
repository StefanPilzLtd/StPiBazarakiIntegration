<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\{CalculatedTaxCollection, TaxRuleCollection};
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\{ProductMediaCollection, ProductMediaEntity};
use Shopware\Core\Content\Product\SalesChannel\{SalesChannelProductCollection, SalesChannelProductEntity};
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\Content\{AccountEntity, FeedEntity, ListingOverrideEntity, LocationEntity, MappingEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

/** Unit mapping tests use native Shopware entities; native DAL loading is verified separately. */
final class ProductCatalogBoundaryTest extends TestCase
{
    public function testVariantNeedsExplicitRepresentativeAndKeepsPhysicalParentIdentity(): void
    {
        $f = $this->fixture();
        $parent = str_repeat('f', 32);
        $f['product']->setParentId($parent);
        $row = $this->row($f);
        self::assertContains('representative_variant_required', $row['errors']);
        self::assertSame($parent, $row['physicalItemId']);
        $externalId = $row['externalId'];
        $f['override']->setSettings(['enabled' => true, 'representative' => true]);
        $row = $this->row($f);
        self::assertNotContains('representative_variant_required', $row['errors']);
        self::assertSame($externalId, $row['externalId']);
        $f['product']->setParentId(null);
        $f['product']->setChildCount(2);
        self::assertContains('representative_variant_required', $this->row($f)['errors']);
    }

    public function testConflictingCategoriesRequireExplicitMerchantChoice(): void
    {
        $f = $this->fixture();
        $additional = clone $f['mapping'];
        $additional->setId(str_repeat('8', 32));
        $additional->setBazarakiCategory('101');
        $f['mappings']->add($additional);
        self::assertContains('ambiguous_category_mapping', $this->row($f)['errors']);
        $f['override']->setSettings(['category' => '263', 'enabled' => true]);
        $row = $this->row($f);
        self::assertSame('263', $row['category']);
        self::assertNotContains('ambiguous_category_mapping', $row['errors']);
    }

    public function testConflictingAttributeSourcesRemainVisibleEvenWhenOverrideProvidesValue(): void
    {
        $f = $this->fixture();
        $additional = clone $f['mapping'];
        $additional->setId(str_repeat('8', 32));
        $additional->setAttributes(['condition' => ['source' => 'static', 'value' => '1']]);
        $f['mappings']->add($additional);
        $f['override']->setSettings(['enabled' => true, 'attributes' => ['condition' => '1']]);
        $row = $this->row($f);
        self::assertContains('ambiguous_attribute_mapping:condition', $row['errors']);
        self::assertSame('1', $row['attributes']['condition']);
    }

    public function testNonScalarCustomFieldCannotLeakIntoAttributeAndOverrideWins(): void
    {
        $f = $this->fixture();
        $f['mapping']->setAttributes(['condition' => ['source' => 'customField', 'field' => 'merchant_condition']]);
        $f['product']->setCustomFields(['merchant_condition' => ['private' => 'unexpected nested data']]);
        self::assertArrayNotHasKey('condition', $this->row($f)['attributes']);
        $f['override']->setSettings(['enabled' => true, 'attributes' => ['condition' => '1']]);
        self::assertSame('1', $this->row($f)['attributes']['condition']);
    }

    public function testPrivateMediaIsExcludedAndPublicMediaIsSortedAndDeduplicated(): void
    {
        $f = $this->fixture();
        $cover = $this->media('1', 'https://cdn.example.com/private-cover.jpg', true, 0);
        $first = $this->media('2', 'https://cdn.example.com/first.jpg', false, 1);
        $last = $this->media('3', 'https://cdn.example.com/last.jpg', false, 9);
        $duplicate = $this->media('4', 'https://cdn.example.com/first.jpg', false, 3);
        $private = $this->media('5', 'https://cdn.example.com/private.jpg', true, 2);
        $f['product']->setCover($cover);
        $f['product']->setMedia(new ProductMediaCollection([$last, $private, $duplicate, $first]));
        $row = $this->row($f);
        self::assertSame(['https://cdn.example.com/first.jpg', 'https://cdn.example.com/last.jpg'], $row['images']);
        self::assertNotContains('missing_images', $row['errors']);
        $f['product']->setCover($first);
        self::assertSame($row['images'], $this->row($f)['images'], 'public cover is first and duplicate relation is emitted once');
    }

    public function testSavedPriceAndTextOverridesStopWorkingAsSoonAsPurchaseExpires(): void
    {
        $purchases = new MutablePurchases(['professional']);
        $f = $this->fixture($purchases);
        $f['override']->setSettings(['enabled' => true, 'price' => '91.995', 'title' => 'Merchant supplied laptop', 'description' => 'Merchant supplied factual description.']);
        $row = $this->row($f);
        self::assertSame('92.00', $row['price']);
        self::assertSame('Merchant supplied laptop', $row['title']);
        self::assertSame('Merchant supplied factual description.', $row['description']);
        $purchases->purchases = [];
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('entitlement_required');
        $this->row($f);
    }

    public function testTextOnlySavedOverrideAlsoRequiresCurrentPurchase(): void
    {
        $purchases = new MutablePurchases(['professional']);
        $f = $this->fixture($purchases);
        $f['override']->setSettings(['enabled' => true, 'description' => 'Merchant supplied factual description.']);
        self::assertSame('Merchant supplied factual description.', $this->row($f)['description']);
        $purchases->purchases = [];
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('entitlement_required');
        $this->row($f);
    }

    public function testCompletePublicProductIsLocallyReadyButHasNoInventedRemoteState(): void
    {
        $f = $this->fixture();
        $f['feed']->setSettings(['locationId' => $f['location']->getId()]);
        $f['product']->setCover($this->media('7', 'https://cdn.example.com/product.jpg', false, 0));
        $row = $this->row($f);
        self::assertSame([], $row['errors']);
        self::assertSame('ready', $row['localState']);
        self::assertNull($row['remoteState']);
        self::assertSame($f['location']->getDistrict(), $row['district']);
    }

    public function testFeedTemplatesAndPriceRuleUseCalculatedGrossInputs(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $f['feed']->setSettings(['priceRule' => ['fixed' => '2.50'], 'titleTemplate' => '{{ name }} {{ productNumber }}', 'descriptionTemplate' => '{{ description }}']);
        $row = $this->row($f);
        self::assertSame('102.50', $row['price']);
        self::assertSame('Synthetic laptop BZ-UNIT', $row['title']);
        self::assertSame('Native translated description & details.', $row['description']);
    }

    public function testScopedRulesUseNativeGrossPriceOnceAndProductOverridesWin(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $category = $f['product']->getCategoryIds()[0];
        $location = $f['location']->getId();
        $f['feed']->setSettings(['locationId' => $location, 'priceRule' => ['fixed' => '90'], 'titleTemplate' => 'Feed {{ name }}', 'rules' => [
            ['id' => str_repeat('1', 32), 'priority' => 10, 'categoryId' => $category, 'priceRule' => ['percent' => '10'], 'titleTemplate' => 'Category {{ name }}'],
            ['id' => str_repeat('2', 32), 'priority' => 0, 'locationId' => $location, 'categoryId' => $category, 'priceRule' => ['fixed' => '7.50']],
        ]]);
        $row = $this->row($f);
        self::assertSame('107.50', $row['price']);
        self::assertSame('Category Synthetic laptop', $row['title']);
        $f['override']->setSettings(['enabled' => true, 'price' => '88.88', 'title' => 'Explicit product title']);
        $row = $this->row($f);
        self::assertSame('88.88', $row['price']);
        self::assertSame('Explicit product title', $row['title']);
        self::assertSame(100.0, $f['product']->getCalculatedPrice()->getUnitPrice(), 'rules never change native shop prices');
    }

    public function testSavedScopedRulesStopImmediatelyAfterDowngrade(): void
    {
        $purchases = new MutablePurchases(['professional']);
        $f = $this->fixture($purchases);
        $f['feed']->setSettings(['rules' => [['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => $f['product']->getCategoryIds()[0], 'titleTemplate' => 'Scoped {{ name }}']]]);
        self::assertSame('Scoped Synthetic laptop', $this->row($f)['title']);
        $purchases->purchases = [];
        $this->expectExceptionMessage('entitlement_required');
        $this->row($f);
    }

    /** @return array<string,array{string,string}> */
    public static function incompatibleContexts(): array
    {
        return ['non_euro' => ['USD', 'gross'], 'net_prices' => ['EUR', 'net'], 'tax_free' => ['EUR', 'tax-free']];
    }

    #[DataProvider('incompatibleContexts')]
    public function testUnsupportedSalesContextFailsBeforeProductSearch(string $currency, string $taxState): void
    {
        $f = $this->fixture(null, $currency, $taxState);
        $f['productsRepository']->expects(self::never())->method('search');
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('gross_eur_sales_channel_required');
        $this->row($f);
    }

    public function testDynamicProductStreamIsAppliedToNativeCriteria(): void
    {
        $f = $this->fixture();
        $stream = str_repeat('9', 32);
        $f['feed']->setProductStreamId($stream);
        $f['streams']->expects(self::once())->method('enrichCriteria')->with(self::isInstanceOf(Criteria::class), $stream, self::isInstanceOf(Context::class));
        self::assertSame($f['product']->getId(), $this->row($f)['productId']);
    }

    public function testSearchInputIsBoundedBeforeNativeQuery(): void
    {
        $f = $this->fixture();
        $f['productsRepository']->expects(self::once())->method('search')->with(self::callback(static function (Criteria $criteria): bool {
            $filters = $criteria->getFilters();
            return count($filters) === 1 && $filters[0]->getField() === 'name' && $filters[0]->getValue() === str_repeat('x', 100);
        }), self::anything());
        $f['catalog']->page($f['feed'], Context::createDefaultContext(), 1, 25, str_repeat('x', 1000), [$f['product']->getId()]);
    }

    public function testPageBeyondExplicitSelectionDoesNotQueryEntireCatalog(): void
    {
        $f = $this->fixture();
        $f['productsRepository']->expects(self::never())->method('search');
        self::assertSame(['total' => 1, 'items' => []], $f['catalog']->page($f['feed'], Context::createDefaultContext(), 2, 25, '', [$f['product']->getId()]));
    }

    public function testInvalidPersistedPremiumOverrideDoesNotBecomePublicText(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $f['override']->setSettings(['enabled' => true, 'title' => ['unexpected' => 'data']]);
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('invalid_override');
        $this->row($f);
    }

    private function media(string $id, string $url, bool $private, int $position): ProductMediaEntity
    {
        $image = new MediaEntity();
        $image->setId(str_repeat($id, 32));
        $image->setUrl($url);
        $image->setPrivate($private);
        $relation = new ProductMediaEntity();
        $relation->setId(str_repeat($id, 32));
        $relation->setMedia($image);
        $relation->setPosition($position);
        return $relation;
    }

    /** @param array<string,mixed> $f
     * @return array<string,mixed> */
    private function row(array $f): array
    {
        return $f['catalog']->page($f['feed'], Context::createDefaultContext(), 1, 25, '', [$f['product']->getId()])['items'][0];
    }

    /** @return array<string,mixed> */
    private function fixture(?MutablePurchases $purchases = null, string $currencyCode = 'EUR', string $taxState = 'gross'): array
    {
        $feed = new FeedEntity();
        $feed->setId(str_repeat('a', 32));
        $feed->setAccountId(str_repeat('b', 32));
        $feed->setSalesChannelId(str_repeat('c', 32));
        $feed->setLanguageId(str_repeat('d', 32));
        $account = new AccountEntity();
        $account->setId($feed->getAccountId());
        $product = new SalesChannelProductEntity();
        $product->setId(str_repeat('e', 32));
        $product->setProductNumber('BZ-UNIT');
        $product->setTranslated(['name' => 'Synthetic laptop', 'description' => '<p>Native translated description &amp; details.</p>']);
        $product->setActive(true);
        $product->setStock(5);
        $product->setMinPurchase(1);
        $product->setCategoryIds([str_repeat('1', 32)]);
        $product->setCalculatedPrice(new CalculatedPrice(100, 100, new CalculatedTaxCollection(), new TaxRuleCollection()));
        $mapping = new MappingEntity();
        $mapping->setId(str_repeat('2', 32));
        $mapping->setFeedId($feed->getId());
        $mapping->setShopwareCategoryId(str_repeat('1', 32));
        $mapping->setBazarakiCategory('263');
        $mapping->setAttributes(['condition' => ['source' => 'static', 'value' => '2']]);
        $override = new ListingOverrideEntity();
        $override->setId(str_repeat('3', 32));
        $override->setFeedId($feed->getId());
        $override->setProductId($product->getId());
        $override->setSettings(['enabled' => true]);
        $location = new LocationEntity();
        $location->setId(str_repeat('6', 32));
        $location->setAccountId($feed->getAccountId());
        $location->setDistrict((string) array_key_first(Taxonomy::bundled()->all()['districts']));
        $mappings = new EntityCollection([$mapping]);
        $repos = [];
        foreach (['feed' => new EntityCollection([$feed]), 'account' => new EntityCollection([$account]), 'mapping' => $mappings, 'override' => new EntityCollection([$override]), 'location' => new EntityCollection([$location])] as $name => $entities) {
            $repos[$name] = $this->createMock(EntityRepository::class);
            $repos[$name]->method('search')->willReturnCallback(static fn (Criteria $criteria, Context $context) => new EntitySearchResult($entities->first()?->getApiAlias() ?? $name, $entities->count(), $entities, null, $criteria, $context));
        }
        $guard = new FeatureAccessGuard(new EntitlementService($purchases ?? new MutablePurchases([]), new FeatureDependencyResolver()));
        $taxonomy = Taxonomy::bundled();
        $config = new ConfigurationService($repos, $this->createMock(Connection::class), $guard, $taxonomy, new FeedToken());
        $salesContext = $this->createMock(SalesChannelContext::class);
        $currency = new CurrencyEntity();
        $currency->setIsoCode($currencyCode);
        $salesContext->method('getCurrency')->willReturn($currency);
        $salesContext->method('getTaxState')->willReturn($taxState);
        $contexts = $this->createMock(AbstractSalesChannelContextFactory::class);
        $contexts->method('create')->willReturn($salesContext);
        $products = new SalesChannelProductCollection([$product]);
        $productsRepository = $this->createMock(SalesChannelRepository::class);
        $productsRepository->method('search')->willReturnCallback(static fn (Criteria $criteria) => new EntitySearchResult($product->getApiAlias(), $products->count(), $products, null, $criteria, Context::createDefaultContext()));
        $streams = $this->createMock(AbstractProductStreamBuilder::class);
        $catalog = new ProductCatalog($productsRepository, $contexts, $streams, $config, new AvailabilityPolicy(), new ListingValidator($taxonomy), new PriceStrategy($guard), new TextTemplate($guard), $guard);
        return compact('feed', 'product', 'location', 'mapping', 'mappings', 'override', 'productsRepository', 'streams', 'catalog');
    }
}
