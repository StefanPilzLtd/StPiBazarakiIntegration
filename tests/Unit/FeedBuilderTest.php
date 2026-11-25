<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\{CalculatedTaxCollection, TaxRuleCollection};
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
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
use StPiBazarakiIntegration\Feed\{FeedBuilder, FeedContract, RemovalGuard, StreamingXmlWriter};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

/** Publication policy with an explicitly synthetic XML contract, never an official Bazaraki import. */
final class FeedBuilderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/stpi-bz-builder-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testSyntheticPublicationUsesValidatedProductsAndRecordsNoRemoteSuccess(): void
    {
        $f = $this->fixture();
        $manifest = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        self::assertSame('synthetic-unit-only', $manifest['contract']);
        self::assertSame(2, $manifest['valid']);
        self::assertSame(0, $manifest['invalid']);
        self::assertSame($manifest, $f['storage']->store->current($f['feed']->getId()));
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML($f['storage']->bytes($f['feed']->getId(), $manifest), LIBXML_NONET));
        self::assertSame(2, $xml->getElementsByTagName('synthetic_item')->length);
        self::assertSame('included', $f['reports']->rows[0]['state']);
        self::assertNull($f['reports']->rows[0]['report']['remoteState']);
    }

    public function testMissingMerchantReviewCannotCreateArtifact(): void
    {
        $f = $this->fixture();
        $f['feed']->setSettings(['locationId' => $f['location']->getId(), 'businessApproved' => true, 'ownershipConfirmed' => true]);
        $this->rejects('merchant_review_required', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertNull($f['storage']->store->current($f['feed']->getId()));
        self::assertSame([], $f['reports']->rows, 'Rejected preflight starts no job or build report.');
    }

    public function testInvalidPreviouslyExportedProductHoldsExactLastGoodManifest(): void
    {
        $f = $this->fixture();
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $f['products']->last()->getCover()->getMedia()->setPrivate(true);
        $this->rejects('invalid_products_hold_feed', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
        self::assertSame('held', $f['reports']->rows[1]['state']);
        self::assertSame('invalid_products_hold_feed', $f['reports']->rows[1]['report']['error']);
    }

    public function testMassRemovalCannotReplaceGoodManifest(): void
    {
        $f = $this->fixture();
        $f['feed']->setSettings([...$f['feed']->getSettings(), 'removalLimitPercent' => 10]);
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $f['selection']->ids = [$f['products']->first()->getId()];
        $this->rejects('removal_threshold_exceeded', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
    }

    public function testEmptyExportCannotReplaceGoodManifest(): void
    {
        $f = $this->fixture();
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $f['selection']->ids = [];
        $this->rejects('empty_or_duplicate_feed', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
    }

    public function testSiblingRepresentativesCannotPublishSamePhysicalItemTwice(): void
    {
        $f = $this->fixture();
        foreach ($f['products'] as $product) {
            $product->setParentId(str_repeat('9', 32));
        }
        foreach ($f['overrides'] as $override) {
            $override->setSettings(['enabled' => true, 'representative' => true]);
        }
        $this->rejects('duplicate_physical_item', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertNull($f['storage']->store->current($f['feed']->getId()));
    }

    public function testAnotherFeedCannotPublishSamePhysicalItem(): void
    {
        $f = $this->fixture();
        $other = clone $f['feed'];
        $other->setId(str_repeat('8', 32));
        $f['feeds']->add($other);
        $f['storage']->store->publish($other->getId(), static function (string $path) use ($f): array {
            file_put_contents($path, '<synthetic>existing other feed artifact</synthetic>');
            return ['ids' => ['synthetic-other'], 'physicalItemIds' => [$f['products']->first()->getId()], 'fingerprints' => []];
        });
        $this->rejects('duplicate_item_across_feeds', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertNull($f['storage']->store->current($f['feed']->getId()));
        self::assertNotNull($f['storage']->store->current($other->getId()));
    }

    public function testDifferentProductRecordsWithSameCatalogIdentityCannotPublishTwice(): void
    {
        $f = $this->fixture();
        foreach ($f['products'] as $product) {
            $product->setEan('1234567890123');
        }
        $this->rejects('duplicate_physical_item', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertNull($f['storage']->store->current($f['feed']->getId()));
    }

    public function testCrossFeedFingerprintCollisionPreservesExistingCurrentFeed(): void
    {
        $f = $this->fixture();
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $other = clone $f['feed'];
        $other->setId(str_repeat('8', 32));
        $f['feeds']->add($other);
        $f['storage']->store->publish($other->getId(), static function (string $path) use ($previous): array {
            file_put_contents($path, '<synthetic>other catalog fingerprint</synthetic>');
            return ['ids' => ['synthetic-other'], 'physicalItemIds' => [], 'fingerprints' => [$previous['fingerprints'][0]]];
        });
        $this->rejects('duplicate_item_across_feeds', fn () => $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false));
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
    }

    public function testDryRunCountsSoldAndInvalidSeparatelyWithoutPublishing(): void
    {
        $f = $this->fixture();
        $f['overrides']->first()->setSettings(['enabled' => true, 'sold' => true]);
        $f['products']->last()->getCover()->getMedia()->setPrivate(true);
        $report = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), true);
        self::assertSame(2, $report['selected']);
        self::assertSame(1, $report['excluded']);
        self::assertSame(1, $report['invalid']);
        self::assertSame(0, $report['valid']);
        self::assertSame(1, $report['errors']['missing_images']);
        self::assertNull($f['storage']->store->current($f['feed']->getId()));
    }

    public function testPublishingPreservesRetryableBusyBuildInsteadOfDiscardingIt(): void
    {
        $f = $this->fixture();
        $f['storage']->active = true;
        $f['db']->method('fetchOne')->willReturn(1);
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('feed_build_running');
        $f['builder']->build($f['feed']->getId(), Context::createCLIContext(), false);
    }

    public function testCancellationAfterPrivateObjectWriteKeepsExactPreviousPublishedPointerAndBytes(): void
    {
        $f = $this->fixture();
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $previousBytes = $f['storage']->bytes($f['feed']->getId(), $previous);
        $previousPointer = $f['storage']->pointers[$f['feed']->getId()];
        $f['products']->first()->setTranslated(['name' => 'Changed synthetic laptop', 'description' => 'A changed safe description.']);
        $endCheckpoints = 0;
        $this->rejects('job_cancelled', function () use ($f, $previousPointer, &$endCheckpoints): void {
            $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false, function (array $progress) use ($f, $previousPointer, &$endCheckpoints): void {
                if ($progress['processed'] === 0 || ++$endCheckpoints < 2) {
                    return;
                }
                $xmlObjects = 0;
                foreach ($f['storage']->filesystem->listContents('stpi-bazaraki/'.$f['feed']->getId(), false) as $object) {
                    if ($object->isFile() && str_ends_with($object->path(), '.xml')) {
                        ++$xmlObjects;
                    }
                }
                self::assertSame(2, $xmlObjects, 'The final cancellation checkpoint runs after the new private XML object was written.');
                self::assertSame($previousPointer, $f['storage']->pointers[$f['feed']->getId()], 'The pointer must still identify the previous verified artifact.');
                throw new IntegrationException('job_cancelled', 409);
            });
        });
        self::assertSame(2, $endCheckpoints);
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
        self::assertSame($previousBytes, $f['storage']->bytes($f['feed']->getId(), $previous));
        self::assertSame($previous['sha256'], hash('sha256', $previousBytes));
        self::assertSame('held', $f['reports']->rows[array_key_last($f['reports']->rows)]['state']);
        self::assertSame('job_cancelled', $f['reports']->rows[array_key_last($f['reports']->rows)]['report']['error']);
    }

    public function testProgressAcrossThousandProductsAndCancellationAtBatchBoundaryPreservesPreviousFeed(): void
    {
        $f = $this->fixture();
        $previous = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false);
        $previousBytes = $f['storage']->bytes($f['feed']->getId(), $previous);
        $prototype = $f['products']->first();
        $f['products']->clear();
        for ($index = 1; $index <= 1001; ++$index) {
            $product = clone $prototype;
            $product->setId(str_pad(dechex($index), 32, '0', STR_PAD_LEFT));
            $product->setProductNumber('BZ-PROGRESS-'.$index);
            $product->setTranslated(['name' => 'Synthetic checkpoint laptop '.$index, 'description' => 'Synthetic batch checkpoint description.']);
            $f['products']->add($product);
        }
        $f['selection']->ids = $f['products']->getIds();
        $progress = [];
        $report = $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), true, static function (array $checkpoint) use (&$progress): void {
            $progress[] = $checkpoint;
        });
        self::assertSame(1001, $report['selected']);
        self::assertSame(1001, $report['valid']);
        self::assertSame([0, 500, 1000, 1001], array_column($progress, 'processed'));
        foreach ($progress as $checkpoint) {
            self::assertSame($checkpoint['processed'], $checkpoint['valid']);
            self::assertSame(0, $checkpoint['invalid']);
            self::assertSame(0, $checkpoint['excluded']);
        }
        $cancelledAt = null;
        $this->rejects('job_cancelled', function () use ($f, &$cancelledAt): void {
            $f['builder']->build($f['feed']->getId(), Context::createDefaultContext(), false, static function (array $checkpoint) use (&$cancelledAt): void {
                if ($checkpoint['processed'] === 500) {
                    $cancelledAt = $checkpoint;
                    throw new IntegrationException('job_cancelled', 409);
                }
            });
        });
        self::assertSame(['processed' => 500, 'valid' => 500, 'invalid' => 0, 'excluded' => 0], $cancelledAt);
        self::assertSame($previous, $f['storage']->store->current($f['feed']->getId()));
        self::assertSame($previousBytes, $f['storage']->bytes($f['feed']->getId(), $previous));
    }

    private function rejects(string $code, callable $run): void
    {
        try {
            $run();
            self::fail('Expected '.$code);
        } catch (IntegrationException $error) {
            self::assertSame($code, $error->errorCode);
        }
    }

    /** @return array<string,mixed> */
    private function fixture(): array
    {
        $db = $this->createMock(Connection::class);
        $feed = new FeedEntity();
        $feed->setId(str_repeat('a', 32));
        $feed->setAccountId(str_repeat('b', 32));
        $feed->setSalesChannelId(str_repeat('c', 32));
        $feed->setLanguageId(str_repeat('d', 32));
        $feed->setEnabled(true);
        $account = new AccountEntity();
        $account->setId($feed->getAccountId());
        $location = new LocationEntity();
        $location->setId(str_repeat('6', 32));
        $location->setAccountId($feed->getAccountId());
        $location->setDistrict((string) array_key_first(Taxonomy::bundled()->all()['districts']));
        $feed->setSettings(['locationId' => $location->getId(), 'businessApproved' => true, 'imageReviewed' => true, 'ownershipConfirmed' => true, 'removalLimitPercent' => 50]);
        $mapping = new MappingEntity();
        $mapping->setId(str_repeat('2', 32));
        $mapping->setFeedId($feed->getId());
        $mapping->setShopwareCategoryId(str_repeat('1', 32));
        $mapping->setBazarakiCategory('263');
        $mapping->setAttributes(['condition' => ['source' => 'static', 'value' => '2']]);
        $products = new SalesChannelProductCollection();
        $overrides = new EntityCollection();
        foreach (['e', 'f'] as $index => $id) {
            $product = new SalesChannelProductEntity();
            $product->setId(str_repeat($id, 32));
            $product->setProductNumber('BZ-SYNTHETIC-'.$index);
            $product->setTranslated(['name' => 'Synthetic laptop '.$index, 'description' => 'Synthetic native product for publication policy unit tests.']);
            $product->setActive(true);
            $product->setStock(5);
            $product->setMinPurchase(1);
            $product->setCategoryIds([str_repeat('1', 32)]);
            $product->setCalculatedPrice(new CalculatedPrice(100, 100, new CalculatedTaxCollection(), new TaxRuleCollection()));
            $image = new MediaEntity();
            $image->setId(str_repeat((string) ($index + 3), 32));
            $image->setUrl('https://cdn.example.com/synthetic-'.$index.'.jpg');
            $image->setPrivate(false);
            $cover = new ProductMediaEntity();
            $cover->setId($image->getId());
            $cover->setMedia($image);
            $cover->setPosition(0);
            $product->setCover($cover);
            $products->add($product);
            $override = new ListingOverrideEntity();
            $override->setId(str_repeat((string) ($index + 3), 32));
            $override->setFeedId($feed->getId());
            $override->setProductId($product->getId());
            $override->setSettings(['enabled' => true]);
            $overrides->add($override);
        }
        $selection = (object) ['ids' => $products->getIds()];
        $db->method('fetchFirstColumn')->willReturnCallback(static fn (): array => $selection->ids);
        $feeds = new EntityCollection([$feed]);
        $repos = [];
        foreach (['feed' => $feeds, 'account' => new EntityCollection([$account]), 'mapping' => new EntityCollection([$mapping]), 'override' => $overrides, 'location' => new EntityCollection([$location])] as $name => $entities) {
            $repos[$name] = $this->createMock(EntityRepository::class);
            $repos[$name]->method('search')->willReturnCallback(static function (Criteria $criteria, Context $context) use ($entities, $name): EntitySearchResult {
                $ids = $criteria->getIds();
                $rows = $ids === [] ? $entities : $entities->filter(static fn ($entity): bool => in_array($entity->getId(), $ids, true));
                return new EntitySearchResult($rows->first()?->getApiAlias() ?? $name, $rows->count(), $rows, null, $criteria, $context);
            });
        }
        $reports = (object) ['rows' => []];
        $repos['build'] = $this->createMock(EntityRepository::class);
        $repos['build']->method('create')->willReturnCallback(static function (array $rows) use ($reports): \Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent {
            $reports->rows = [...$reports->rows, ...$rows];
            return new \Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent(Context::createDefaultContext(), new \Shopware\Core\Framework\Event\NestedEventCollection(), []);
        });
        $guard = new FeatureAccessGuard(new EntitlementService(new MutablePurchases([]), new FeatureDependencyResolver()));
        $taxonomy = Taxonomy::bundled();
        $config = new ConfigurationService($repos, $db, $guard, $taxonomy, new FeedToken());
        $salesContext = $this->createMock(SalesChannelContext::class);
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $salesContext->method('getCurrency')->willReturn($currency);
        $salesContext->method('getTaxState')->willReturn('gross');
        $contexts = $this->createMock(AbstractSalesChannelContextFactory::class);
        $contexts->method('create')->willReturn($salesContext);
        $productRepository = $this->createMock(SalesChannelRepository::class);
        $productRepository->method('search')->willReturnCallback(static function (Criteria $criteria) use ($products): EntitySearchResult {
            $rows = $products->filter(static fn ($product): bool => in_array($product->getId(), $criteria->getIds(), true));
            return new EntitySearchResult($products->first()->getApiAlias(), $rows->count(), $rows, null, $criteria, Context::createDefaultContext());
        });
        $catalog = new ProductCatalog($productRepository, $contexts, $this->createMock(AbstractProductStreamBuilder::class), $config, new AvailabilityPolicy(), new ListingValidator($taxonomy), new PriceStrategy($guard), new TextTemplate($guard), $guard);
        $storage = new UnitStorageFixture($this->directory, $this->createMock(Connection::class));
        $contract = new FeedContract('synthetic-unit-only', 'urn:stpi:synthetic-unit-only', 'synthetic_items', 'synthetic_item', ['externalId' => 'test_id', 'category' => 'test_category', 'title' => 'test_title', 'description' => 'test_description', 'price' => 'test_price', 'district' => 'test_district'], 'test_images', 'test_image');
        $builder = new FeedBuilder($config, $catalog, $storage->store, new StreamingXmlWriter(), new RemovalGuard(), $contract);
        return compact('feed', 'location', 'products', 'overrides', 'selection', 'feeds', 'reports', 'storage', 'builder', 'db');
    }
}
