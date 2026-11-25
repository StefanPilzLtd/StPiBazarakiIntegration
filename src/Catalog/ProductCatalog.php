<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Catalog;

use Shopware\Core\Content\Product\SalesChannel\{SalesChannelProductCollection, SalesChannelProductEntity};
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria,Sorting\FieldSorting};
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\{ContainsFilter, EqualsAnyFilter, EqualsFilter, RangeFilter};
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\Content\{FeedEntity,ListingOverrideEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature,FeatureAccessGuard};
use StPiBazarakiIntegration\Listings\{ListingIdentity,ListingValidator};
use StPiBazarakiIntegration\Optimization\{ListingRules,TextTemplate};
use StPiBazarakiIntegration\Pricing\{DecimalPrice,PriceStrategy};

final readonly class ProductCatalog
{
    /** @param SalesChannelRepository<\Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection> $products */
    public function __construct(private SalesChannelRepository $products, private AbstractSalesChannelContextFactory $contexts, private AbstractProductStreamBuilder $streams, private ConfigurationService $config, private AvailabilityPolicy $availability, private ListingValidator $validator, private PriceStrategy $pricing, private TextTemplate $templates, private FeatureAccessGuard $guard)
    {
    }
    /**
     * @param list<string>|null $selectedIds
     *
     * @return array{total:int,items:list<array<string,mixed>>} */

    public function page(FeedEntity $feed, Context $context, int $page = 1, int $limit = 25, string $search = '', ?array $selectedIds = null): array
    {
        $this->config->assertFeedEntitlements($feed, $context);
        $requestedIds = [];
        $limit = max(1, min(100, $limit));
        $page = max(1, min(1000000, $page));
        $salesContext = $this->salesContext($feed);
        $criteria = (new Criteria())->setLimit($limit)->setOffset(($page - 1) * $limit)->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT)->addSorting(new FieldSorting('id'));
        $criteria->addAssociations(['cover.media','media.media','categories','manufacturer','properties.group','options.group']);
        if ($feed->getProductStreamId() !== null) {
            $this->streams->enrichCriteria($criteria, $feed->getProductStreamId(), $context);
        } else {
            // Read only scalar selected UUIDs once, never all override/product objects.
            $ids = $selectedIds ?? $this->config->selectedProductIds($feed->getId());
            if ($ids === []) {
                return ['total' => 0, 'items' => []];
            }
            if ($search === '') {
                $selectedTotal = count($ids);
                $ids = array_slice($ids, ($page - 1) * $limit, $limit);
                if ($ids === []) {
                    return ['total' => $selectedTotal, 'items' => []];
                }
                $requestedIds = $ids;
                $criteria->setOffset(0);
            }
            $criteria->setIds($ids);
        }
        if ($search !== '') {
            $criteria->addFilter(new ContainsFilter('name', mb_substr($search, 0, 100)));
        }
        $result = $this->products->search($criteria, $salesContext);
        return ['total' => $selectedTotal ?? $result->getTotal(), 'items' => $this->mapBatch($result->getEntities(), $feed, $context, $requestedIds)];
    }

    /**
     * Read native IDs in bounded batches, then hydrate only those products. Export
     * never repeats an exact catalog count or advances a growing SQL OFFSET.
     *
     * @return \Generator<int, array<string,mixed>>
     */
    public function iterate(FeedEntity $feed, Context $context): \Generator
    {
        $this->config->assertFeedEntitlements($feed, $context);
        $salesContext = $this->salesContext($feed);
        if ($feed->getProductStreamId() === null) {
            $selectedIds = $this->config->selectedProductIds($feed->getId());
            foreach (array_chunk($selectedIds, 500) as $ids) {
                $this->config->assertFeedEntitlements($feed, $context);
                yield from $this->loadBatch($ids, $feed, $context, $salesContext);
            }
            return;
        }

        $criteria = (new Criteria())->setLimit(500)->setOffset(0)->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_NONE)->addSorting(new FieldSorting('id'));
        $criteria->addFields(['id']);
        $this->streams->enrichCriteria($criteria, $feed->getProductStreamId(), $context);
        $cursor = null;
        while (true) {
            $this->config->assertFeedEntitlements($feed, $context);
            $selection = clone $criteria;
            if ($cursor !== null) {
                // DAL RangeFilter parameters compare the binary UUID column directly.
                $selection->addFilter(new RangeFilter('id', [RangeFilter::GT => Uuid::fromHexToBytes($cursor)]));
            }
            $ids = $this->products->searchIds($selection, $salesContext)->getIds();
            if ($ids === []) {
                return;
            }
            foreach ($ids as $id) {
                if (!Uuid::isValid($id) || ($cursor !== null && strcmp($id, $cursor) <= 0)) {
                    throw new IntegrationException('catalog_cursor_did_not_advance', 409);
                }
            }
            if (count(array_unique($ids)) !== count($ids)) {
                throw new IntegrationException('catalog_cursor_did_not_advance', 409);
            }
            sort($ids, SORT_STRING);
            $cursor = $ids[array_key_last($ids)];
            yield from $this->loadBatch($ids, $feed, $context, $salesContext);
            if (count($ids) < 500) {
                return;
            }
        }
    }

    private function salesContext(FeedEntity $feed): SalesChannelContext
    {
        $salesContext = $this->contexts->create(Uuid::randomHex(), $feed->getSalesChannelId(), ['languageId' => $feed->getLanguageId()]);
        if ($salesContext->getCurrency()->getIsoCode() !== 'EUR' || $salesContext->getTaxState() !== 'gross') {
            throw new IntegrationException('gross_eur_sales_channel_required');
        }
        return $salesContext;
    }

    /**
     * @param list<string> $ids
     *
     * @return list<array<string,mixed>>
     */
    private function loadBatch(array $ids, FeedEntity $feed, Context $context, SalesChannelContext $salesContext): array
    {
        $criteria = (new Criteria($ids))->setLimit(count($ids))->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_NONE);
        $criteria->addAssociations(['cover.media', 'media.media', 'categories', 'manufacturer', 'properties.group', 'options.group']);
        $products = $this->products->search($criteria, $salesContext)->getEntities();
        return $this->mapBatch($products, $feed, $context, $ids);
    }

    /**
     * @param list<string> $requestedIds
     *
     * @return list<array<string,mixed>>
     */
    private function mapBatch(SalesChannelProductCollection $products, FeedEntity $feed, Context $context, array $requestedIds): array
    {
        $ids = $products->getIds();
        $overrides = [];
        if ($ids !== []) {
            $rows = $this->config->repository('override')->search((new Criteria())->addFilter(new EqualsFilter('feedId', $feed->getId()), new EqualsAnyFilter('productId', $ids)), $context);
            foreach ($rows->getEntities() as $row) {
                if (!$row instanceof ListingOverrideEntity) {
                    continue;
                }$overrides[$row->getProductId()] = $row->getSettings();
            }
        }
        // Query every mapping relevant to this product batch; a UI page limit must not truncate export mappings.
        $categoryIds = [];
        foreach ($products as $product) {
            $categoryIds = [...$categoryIds, ...($product->getCategoryIds() ?? [])];
        }
        $mappings = [];
        if ($categoryIds !== []) {
            $rows = $this->config->repository('mapping')->search((new Criteria())->addFilter(new EqualsFilter('feedId', $feed->getId()), new EqualsAnyFilter('shopwareCategoryId', array_values(array_unique($categoryIds)))), $context);
            foreach ($rows->getEntities() as $mapping) {
                $mappings[] = $mapping->jsonSerialize();
            }
        }
        $locationIds = [];
        if (is_string($feed->getSettings()['locationId'] ?? null)) {
            $locationIds[] = $feed->getSettings()['locationId'];
        }
        foreach ($overrides as $override) {
            if (is_string($override['locationId'] ?? null)) {
                $locationIds[] = $override['locationId'];
            }
        }
        $this->config->assertLocationEntitlements(array_values(array_unique($locationIds)), $feed->getAccountId(), $context);
        $locations = [];
        if ($locationIds !== []) {
            $rows = $this->config->repository('location')->search((new Criteria(array_values(array_unique($locationIds))))->addFilter(new EqualsFilter('accountId', $feed->getAccountId())), $context);
            foreach ($rows->getEntities() as $location) {
                if ($location instanceof \StPiBazarakiIntegration\Core\Content\LocationEntity) {
                    $locations[$location->getId()] = $location->getDistrict();
                }
            }
        }
        $items = [];
        foreach ($products as $product) {
            $items[] = $this->map($product, $feed, $overrides[$product->getId()] ?? [], $mappings, $locations);
        }
        foreach (array_diff($requestedIds, $ids) as $missingId) {
            $items[] = ['id' => $missingId, 'productId' => $missingId, 'productNumber' => $missingId, 'title' => '', 'description' => '', 'price' => null, 'currency' => 'EUR', 'category' => '', 'attributes' => [], 'images' => [], 'localState' => 'unavailable', 'remoteState' => null, 'errors' => ['product_missing_or_unavailable']];
        }
        return $items;
    }
    /**
     * @param array<string,mixed> $override
     * @param list<array<string,mixed>> $mappings
     * @param array<string,string> $locations
     *
     * @return array<string,mixed> */
    private function map(SalesChannelProductEntity $product, FeedEntity $feed, array $override, array $mappings, array $locations): array
    {
        $settings = $feed->getSettings();
        $errors = [];
        $category = (string)($override['category'] ?? '');
        $attributes = [];
        $matched = [];
        $categoryIds = $product->getCategoryIds() ?? [];
        foreach ($mappings as $mapping) {
            if (in_array($mapping['shopwareCategoryId'], $categoryIds, true)) {
                $matched[] = $mapping;
            }
        }
        if ($category === '') {
            $targets = array_unique(array_column($matched, 'bazarakiCategory'));
            if (count($targets) !== 1) {
                $errors[] = count($targets) > 1 ? 'ambiguous_category_mapping' : 'missing_category_mapping';
            } else {
                $category = (string)reset($targets);
            }
        }
        $sources = [];
        foreach ($matched as $mapping) {
            if ($mapping['bazarakiCategory'] === $category) {
                foreach ($mapping['attributes'] ?? [] as $key => $source) {
                    if (isset($sources[$key]) && $sources[$key] !== $source) {
                        $errors[] = 'ambiguous_attribute_mapping:'.$key;
                    } else {
                        $sources[$key] = $source;
                    }
                }
            }
        }
        foreach ($sources as $key => $source) {
            $value = null;
            if (($source['source'] ?? '') === 'static') {
                $value = $source['value'] ?? null;
            } elseif (($source['source'] ?? '') === 'customField') {
                $value = $product->getCustomFields()[$source['field'] ?? ''] ?? null;
            } elseif (($source['source'] ?? '') === 'property') {
                $found = [];
                foreach ([$product->getProperties(),$product->getOptions()] as $collection) {
                    foreach ($collection ?? [] as $property) {
                        if ($property->getGroupId() === ($source['field'] ?? '')) {
                            $found[] = $property->getId();
                        }
                    }
                }
                $found = array_values(array_unique($found));
                if (count($found) === 1) {
                    $value = $found[0];
                } elseif (count($found) > 1) {
                    $errors[] = 'ambiguous_property:'.$key;
                }
            }
            if ($value !== null && is_scalar($value)) {
                $value = (string)$value;
                if (isset($source['values'])) {
                    $value = $source['values'][$value] ?? null;
                }if (is_string($value)) {
                    $attributes[$key] = $value;
                }
            }
        }
        foreach ($override['attributes'] ?? [] as $key => $value) {
            $attributes[$key] = $value;
        }
        $parent = $product->getParentId();
        $physicalId = $parent ?? $product->getId();
        if ($parent !== null && ($override['representative'] ?? false) !== true) {
            $errors[] = 'representative_variant_required';
        }
        if (($product->getChildCount() ?? 0) > 0) {
            $errors[] = 'representative_variant_required';
        }
        if (($override['enabled'] ?? true) === false) {
            $errors[] = 'product_excluded';
        }
        if (($override['sold'] ?? false) === true) {
            $errors[] = 'product_sold';
        }
        if (!$this->availability->exportable((bool)$product->getActive(), $product->getStock(), $product->getMinPurchase() ?? 1, (int)($settings['stockBuffer'] ?? 0))) {
            $errors[] = 'product_unavailable';
        }
        $locationId = $override['locationId'] ?? $settings['locationId'] ?? null;
        $ignoredActions = [];
        foreach (['price' => 'priceRule', 'title' => 'titleTemplate', 'description' => 'descriptionTemplate'] as $overrideKey => $action) {
            if (isset($override[$overrideKey])) {
                $ignoredActions[] = $action;
            }
        }
        $actions = ListingRules::resolve($settings, array_values($categoryIds), is_string($locationId) ? $locationId : null, $ignoredActions);
        $price = DecimalPrice::round(number_format($product->getCalculatedPrice()->getUnitPrice(), 6, '.', ''));
        if (isset($override['price'])) {
            $this->guard->require(Feature::AdvancedPricing);
            $price = DecimalPrice::round((string)$override['price']);
        } elseif (!empty($actions['priceRule'])) {
            $price = $this->pricing->calculate($price, $actions['priceRule']);
        }
        $title = (string)$product->getTranslation('name');
        $description = trim(html_entity_decode(strip_tags((string)$product->getTranslation('description')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $variables = ['name' => $title,'description' => $description,'manufacturer' => (string)($product->getManufacturer()?->getTranslation('name') ?? ''),'productNumber' => $product->getProductNumber()];
        if (!empty($actions['titleTemplate'])) {
            $title = $this->templates->render($actions['titleTemplate'], $variables);
        }
        if (!empty($actions['descriptionTemplate'])) {
            $description = $this->templates->render($actions['descriptionTemplate'], $variables);
        }
        foreach (['title','description'] as $key) {
            if (isset($override[$key])) {
                $this->guard->require(Feature::ListingOptimizer);
                if (!is_string($override[$key])) {
                    throw new IntegrationException('invalid_override');
                }if ($key === 'title') {
                    $title = $override[$key];
                } else {
                    $description = $override[$key];
                }
            }
        }
        $images = [];
        $cover = $product->getCover()?->getMedia();
        if ($cover !== null && !$cover->isPrivate()) {
            $images[] = $cover->getUrl();
        }
        $media = $product->getMedia();
        if ($media !== null) {
            $media->sort(fn ($a, $b) => $a->getPosition() <=> $b->getPosition());
            foreach ($media as $relation) {
                $image = $relation->getMedia();
                if ($image !== null && !$image->isPrivate()) {
                    $images[] = $image->getUrl();
                }
            }
        }
        $district = '';
        if (is_string($locationId)) {
            if (isset($locations[$locationId])) {
                $district = $locations[$locationId];
            } else {
                $errors[] = 'invalid_location';
            }
        }
        $listing = ['id' => $product->getId(), 'productId' => $product->getId(),'productNumber' => $product->getProductNumber(),'externalId' => ListingIdentity::externalId($feed->getAccountId(), $physicalId),'physicalItemId' => $physicalId,'category' => $category,'title' => $title,'description' => $description,'price' => $price,'currency' => 'EUR','district' => $district,'attributes' => $attributes,'images' => array_values(array_unique($images))];
        $catalogIdentity = ListingIdentity::catalogKey($product->getEan(), $product->getManufacturerId(), $product->getManufacturerNumber(), $title);
        $listing['deduplicationKey'] = \StPiBazarakiIntegration\Listings\ListingIdentity::contentFingerprint($catalogIdentity, (string) ($attributes['condition'] ?? ''), $listing['images']);
        $listing['errors'] = array_values(array_unique([...$errors,...$this->validator->validate($listing)]));
        $listing['localState'] = in_array('product_excluded', $errors, true) ? 'excluded' : (in_array('product_sold', $errors, true) ? 'sold' : (in_array('product_unavailable', $errors, true) ? 'unavailable' : ($listing['errors'] === [] ? 'ready' : 'invalid')));
        $listing['remoteState'] = null;
        return $listing;
    }
}
