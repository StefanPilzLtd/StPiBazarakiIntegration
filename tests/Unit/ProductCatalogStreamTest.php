<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\{CalculatedTaxCollection, TaxRuleCollection};
use Shopware\Core\Content\Product\SalesChannel\{SalesChannelProductCollection, SalesChannelProductEntity};
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult, IdSearchResult};
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\{EqualsFilter, RangeFilter};
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\Content\{AccountEntity, FeedEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

/** Native Shopware result/criteria/entity types; repository I/O is the unit boundary. */
final class ProductCatalogStreamTest extends TestCase
{
    public function testDynamicStreamVisitsEveryProductOnceAcrossMoreThanTwoBatches(): void
    {
        $fixture = $this->fixture();
        $ids = $this->ids(1003);
        $queries = [];
        $fixture['streams']->expects(self::atLeastOnce())->method('enrichCriteria')->willReturnCallback(static function (Criteria $criteria): void {
            $criteria->addFilter(new EqualsFilter('active', true));
        });
        $fixture['products']->expects(self::exactly(3))->method('searchIds')->willReturnCallback(function (Criteria $criteria, SalesChannelContext $context) use (&$queries, $ids, $fixture): IdSearchResult {
            $index = count($queries);
            $this->assertIdBatchCriteria($criteria, $index === 0 ? null : $ids[$index * 500 - 1]);
            self::assertSame($fixture['salesContext'], $context);
            self::assertNotEmpty(array_filter($criteria->getFilters(), static fn ($filter): bool => $filter instanceof EqualsFilter && $filter->getField() === 'active' && $filter->getValue() === true), 'The product stream filter must survive every cursor request.');
            $batch = array_slice($ids, $index * 500, 500);
            $queries[] = $batch;
            return IdSearchResult::fromIds($batch, $criteria, $fixture['context']);
        });
        $details = 0;
        $fixture['products']->expects(self::exactly(3))->method('search')->willReturnCallback(function (Criteria $criteria, SalesChannelContext $context) use (&$details, $ids, $fixture): EntitySearchResult {
            self::assertSame($fixture['salesContext'], $context);
            self::assertSame(array_slice($ids, $details++ * 500, 500), $criteria->getIds());
            $this->assertDetailBatchCriteria($criteria);
            return $this->nativeResult($criteria->getIds(), $criteria, $fixture['context']);
        });
        $rows = iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false);
        self::assertSame($ids, array_column($rows, 'productId'));
        self::assertCount(1003, array_unique(array_column($rows, 'productId')));
        self::assertSame([500, 500, 3], array_map('count', $queries));
    }

    public function testGeneratorLoadsOnlyOneDetailBatchUntilConsumerCrossesItsBoundary(): void
    {
        $fixture = $this->fixture();
        $ids = $this->ids(1001);
        $idReads = $detailReads = 0;
        $fixture['products']->method('searchIds')->willReturnCallback(static function (Criteria $criteria) use (&$idReads, $ids, $fixture): IdSearchResult {
            return IdSearchResult::fromIds(array_slice($ids, $idReads++ * 500, 500), $criteria, $fixture['context']);
        });
        $fixture['products']->method('search')->willReturnCallback(function (Criteria $criteria) use (&$detailReads, $fixture): EntitySearchResult {
            ++$detailReads;
            return $this->nativeResult($criteria->getIds(), $criteria, $fixture['context']);
        });
        $iterator = $fixture['catalog']->iterate($fixture['feed'], $fixture['context']);
        self::assertInstanceOf(\Generator::class, $iterator);
        self::assertSame(0, $idReads);
        self::assertSame(0, $detailReads);
        $iterator->rewind();
        self::assertSame($ids[0], $iterator->current()['productId']);
        self::assertSame(1, $idReads);
        self::assertSame(1, $detailReads);
        for ($index = 1; $index < 500; ++$index) {
            $iterator->next();
        }
        self::assertSame($ids[499], $iterator->current()['productId']);
        self::assertSame(1, $detailReads, 'No second batch may be eagerly hydrated.');
        $iterator->next();
        self::assertSame($ids[500], $iterator->current()['productId']);
        self::assertSame(2, $idReads);
        self::assertSame(2, $detailReads);
    }

    public function testExactlyFullLastBatchTerminatesOnTheFollowingEmptyIdResult(): void
    {
        $fixture = $this->fixture();
        $ids = $this->ids(500);
        $calls = 0;
        $fixture['products']->expects(self::exactly(2))->method('searchIds')->willReturnCallback(function (Criteria $criteria) use (&$calls, $ids, $fixture): IdSearchResult {
            $this->assertIdBatchCriteria($criteria, $calls === 0 ? null : $ids[499]);
            return IdSearchResult::fromIds($calls++ === 0 ? $ids : [], $criteria, $fixture['context']);
        });
        $fixture['products']->expects(self::once())->method('search')->willReturnCallback(fn (Criteria $criteria): EntitySearchResult => $this->nativeResult($ids, $criteria, $fixture['context']));
        self::assertCount(500, iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false));
    }

    public function testEmptyDynamicStreamDoesNotHydrateAnyProducts(): void
    {
        $fixture = $this->fixture();
        $fixture['products']->expects(self::once())->method('searchIds')->willReturnCallback(static fn (Criteria $criteria): IdSearchResult => IdSearchResult::fromIds([], $criteria, $fixture['context']));
        $fixture['products']->expects(self::never())->method('search');
        self::assertSame([], iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false));
    }

    public function testManualSelectionReadsScalarIdsOnceAndHydratesBoundedChunks(): void
    {
        $ids = $this->ids(1003);
        $fixture = $this->fixture(false, $ids);
        $fixture['streams']->expects(self::never())->method('enrichCriteria');
        $fixture['products']->expects(self::never())->method('searchIds');
        $details = 0;
        $fixture['products']->expects(self::exactly(3))->method('search')->willReturnCallback(function (Criteria $criteria) use (&$details, $ids, $fixture): EntitySearchResult {
            self::assertSame(array_slice($ids, $details++ * 500, 500), $criteria->getIds());
            $this->assertDetailBatchCriteria($criteria);
            return $this->nativeResult($criteria->getIds(), $criteria, $fixture['context']);
        });
        $rows = iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false);
        self::assertSame($ids, array_column($rows, 'productId'));
    }

    public function testEmptyManualSelectionCannotAccidentallyQueryEntireCatalog(): void
    {
        $fixture = $this->fixture(false);
        $fixture['products']->expects(self::never())->method('searchIds');
        $fixture['products']->expects(self::never())->method('search');
        $fixture['streams']->expects(self::never())->method('enrichCriteria');
        self::assertSame([], iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false));
    }

    public function testSelectedProductsMissingFromSalesChannelRemainExplicitlyUnavailable(): void
    {
        $ids = $this->ids(3);
        $fixture = $this->fixture(false, $ids);
        $fixture['products']->expects(self::never())->method('searchIds');
        $fixture['products']->expects(self::once())->method('search')->willReturnCallback(fn (Criteria $criteria): EntitySearchResult => $this->nativeResult([$ids[0], $ids[2]], $criteria, $fixture['context']));
        $rows = iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false);
        self::assertCount(3, $rows);
        self::assertEqualsCanonicalizing($ids, array_column($rows, 'productId'));
        $missing = array_values(array_filter($rows, static fn (array $row): bool => $row['productId'] === $ids[1]));
        self::assertCount(1, $missing);
        self::assertSame('unavailable', $missing[0]['localState']);
        self::assertSame(['product_missing_or_unavailable'], $missing[0]['errors']);
        self::assertNull($missing[0]['remoteState']);
    }

    public function testNonAdvancingCursorStopsRatherThanLoopingOrDuplicatingForever(): void
    {
        $fixture = $this->fixture();
        $ids = $this->ids(500);
        $fixture['products']->expects(self::exactly(2))->method('searchIds')->willReturnCallback(static fn (Criteria $criteria): IdSearchResult => IdSearchResult::fromIds($ids, $criteria, $fixture['context']));
        $fixture['products']->method('search')->willReturnCallback(fn (Criteria $criteria): EntitySearchResult => $this->nativeResult($ids, $criteria, $fixture['context']));
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('catalog_cursor_did_not_advance');
        iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false);
    }

    /** @return array<string,array{list<string>}> */
    public static function malformedIdBatches(): array
    {
        return [
            'invalid uuid' => [['not-a-native-uuid']],
            'duplicated native uuid' => [[str_repeat('1', 32), str_repeat('1', 32)]],
        ];
    }

    /** @param list<string> $ids */
    #[DataProvider('malformedIdBatches')]
    public function testMalformedIdSelectionIsRejectedBeforeHydratingProducts(array $ids): void
    {
        $fixture = $this->fixture();
        $fixture['products']->expects(self::once())->method('searchIds')->willReturnCallback(static function (Criteria $criteria) use ($ids, $fixture): IdSearchResult {
            // fromIds() deduplicates keys itself; preserve a malformed native
            // result's duplicate primary keys to exercise the consumer boundary.
            $data = [];
            foreach ($ids as $index => $id) {
                $data['row-'.$index] = ['primaryKey' => $id, 'data' => []];
            }
            return new IdSearchResult(count($ids), $data, $criteria, $fixture['context']);
        });
        $fixture['products']->expects(self::never())->method('search');
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('catalog_cursor_did_not_advance');
        iterator_to_array($fixture['catalog']->iterate($fixture['feed'], $fixture['context']), false);
    }

    private function assertIdBatchCriteria(Criteria $criteria, ?string $previous): void
    {
        self::assertSame(500, $criteria->getLimit());
        self::assertTrue(in_array($criteria->getOffset(), [null, 0], true));
        self::assertSame(Criteria::TOTAL_COUNT_MODE_NONE, $criteria->getTotalCountMode());
        self::assertSame([], $criteria->getAssociations(), 'ID scan must not hydrate product associations.');
        $sorting = $criteria->getSorting();
        self::assertCount(1, $sorting);
        self::assertSame('id', $sorting[0]->getField());
        self::assertSame(FieldSorting::ASCENDING, $sorting[0]->getDirection());
        $ranges = array_values(array_filter($criteria->getFilters(), static fn ($filter): bool => $filter instanceof RangeFilter && $filter->getField() === 'id'));
        if ($previous === null) {
            self::assertSame([], $ranges);
        } else {
            self::assertCount(1, $ranges);
            self::assertSame([RangeFilter::GT => Uuid::fromHexToBytes($previous)], $ranges[0]->getParameters(), 'Native binary UUID comparison must advance from the last emitted ID.');
        }
    }

    private function assertDetailBatchCriteria(Criteria $criteria): void
    {
        self::assertNotEmpty($criteria->getIds());
        self::assertLessThanOrEqual(500, count($criteria->getIds()));
        self::assertTrue(in_array($criteria->getOffset(), [null, 0], true));
        self::assertSame(Criteria::TOTAL_COUNT_MODE_NONE, $criteria->getTotalCountMode());
        foreach (['cover.media', 'media.media', 'categories', 'manufacturer', 'properties.group', 'options.group'] as $association) {
            $nested = $criteria;
            foreach (explode('.', $association) as $field) {
                self::assertTrue($nested->hasAssociation($field), $association.' is required to map the bounded detail batch.');
                $nested = $nested->getAssociation($field);
            }
        }
    }

    /** @return list<string> */
    private function ids(int $count): array
    {
        return array_map(static fn (int $index): string => str_pad(dechex($index), 32, '0', STR_PAD_LEFT), range(1, $count));
    }

    /** @param list<string> $ids */
    private function nativeResult(array $ids, Criteria $criteria, Context $context): EntitySearchResult
    {
        $products = new SalesChannelProductCollection();
        foreach ($ids as $id) {
            $product = new SalesChannelProductEntity();
            $product->setId($id);
            $product->setProductNumber('BZ-STREAM-'.$id);
            $product->setTranslated(['name' => 'Synthetic bounded product', 'description' => 'Synthetic description.']);
            $product->setActive(true);
            $product->setStock(5);
            $product->setMinPurchase(1);
            $product->setCategoryIds([]);
            $product->setCalculatedPrice(new CalculatedPrice(100, 100, new CalculatedTaxCollection(), new TaxRuleCollection()));
            $products->add($product);
        }
        return new EntitySearchResult($products->first()?->getApiAlias() ?? 'sales_channel_product', count($ids), $products, null, $criteria, $context);
    }

    /** @param list<string> $selected
     * @return array<string,mixed> */
    private function fixture(bool $dynamic = true, array $selected = []): array
    {
        $context = Context::createDefaultContext();
        $feed = new FeedEntity();
        $feed->setId(str_repeat('a', 32));
        $feed->setAccountId(str_repeat('b', 32));
        $feed->setSalesChannelId(str_repeat('c', 32));
        $feed->setLanguageId(str_repeat('d', 32));
        $feed->setProductStreamId($dynamic ? str_repeat('e', 32) : null);
        $account = new AccountEntity();
        $account->setId($feed->getAccountId());
        $repositories = [];
        foreach (['feed' => new EntityCollection([$feed]), 'account' => new EntityCollection([$account]), 'override' => new EntityCollection(), 'mapping' => new EntityCollection(), 'location' => new EntityCollection()] as $name => $entities) {
            $repository = $this->createMock(EntityRepository::class);
            $repository->method('search')->willReturnCallback(static fn (Criteria $criteria, Context $context): EntitySearchResult => new EntitySearchResult($entities->first()?->getApiAlias() ?? $name, $entities->count(), $entities, null, $criteria, $context));
            $repositories[$name] = $repository;
        }
        $database = $this->createMock(Connection::class);
        if ($dynamic) {
            $database->expects(self::never())->method('fetchFirstColumn');
        } else {
            $database->expects(self::once())->method('fetchFirstColumn')->with(self::stringContains('WHERE feed_id = UNHEX(:feed)'), ['feed' => $feed->getId()])->willReturn($selected);
        }
        $guard = new FeatureAccessGuard(new EntitlementService(new MutablePurchases(), new FeatureDependencyResolver()));
        $taxonomy = Taxonomy::bundled();
        $config = new ConfigurationService($repositories, $database, $guard, $taxonomy, new FeedToken());
        $salesContext = $this->createMock(SalesChannelContext::class);
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $salesContext->method('getCurrency')->willReturn($currency);
        $salesContext->method('getTaxState')->willReturn('gross');
        $contexts = $this->createMock(AbstractSalesChannelContextFactory::class);
        $contexts->expects(self::once())->method('create')->with(self::isType('string'), $feed->getSalesChannelId(), ['languageId' => $feed->getLanguageId()])->willReturn($salesContext);
        $products = $this->createMock(SalesChannelRepository::class);
        $streams = $this->createMock(AbstractProductStreamBuilder::class);
        $catalog = new ProductCatalog($products, $contexts, $streams, $config, new AvailabilityPolicy(), new ListingValidator($taxonomy), new PriceStrategy($guard), new TextTemplate($guard), $guard);
        return compact('feed', 'context', 'salesContext', 'products', 'streams', 'catalog');
    }
}
