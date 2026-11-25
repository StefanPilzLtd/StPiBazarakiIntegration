<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Configuration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, Sorting\FieldSorting};
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\{EqualsAnyFilter, EqualsFilter};
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\Content\{FeedEntity, ListingOverrideEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature, FeatureAccessGuard};

final readonly class ListingSelectionService
{
    /** @param EntityRepository<EntityCollection<\Shopware\Core\Content\Product\ProductEntity>> $products */
    public function __construct(private ConfigurationService $config, private Connection $connection, private FeatureAccessGuard $guard, private EntityRepository $products)
    {
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array{updated:int}
     */
    public function update(string $feedId, array $data, Context $context): array
    {
        if (array_diff(array_keys($data), ['productIds', 'settings']) !== [] || !isset($data['productIds'], $data['settings']) || !is_array($data['productIds']) || !array_is_list($data['productIds']) || count($data['productIds']) < 1 || count($data['productIds']) > 100 || !is_array($data['settings']) || $data['settings'] === [] || array_diff(array_keys($data['settings']), ['enabled', 'sold']) !== []) {
            throw new IntegrationException('invalid_listing_selection');
        }
        $settings = $data['settings'];
        foreach ($settings as $value) {
            if (!is_bool($value)) {
                throw new IntegrationException('invalid_listing_selection');
            }
        }
        $ids = [];
        foreach ($data['productIds'] as $id) {
            if (!is_string($id)) {
                throw new IntegrationException('invalid_listing_selection');
            }
            $ids[] = ConfigurationService::id($id);
        }
        $ids = array_values(array_unique($ids));
        $feedId = ConfigurationService::id($feedId);

        return $this->connection->transactional(function () use ($feedId, $ids, $settings, $context): array {
            // Share the configuration lock so parallel selections cannot overwrite each other's flags.
            $this->connection->fetchOne("SELECT id FROM plugin WHERE name = 'StPiBazarakiIntegration' FOR UPDATE");
            $feed = $this->config->feed($feedId, $context);
            $this->assertFeedScope($feed, $context);
            $criteria = (new Criteria())->setLimit(count($ids))->addFilter(new EqualsFilter('feedId', $feedId), new EqualsAnyFilter('productId', $ids));
            $existing = [];
            $result = $this->config->repository('override')->search($criteria, $context);
            foreach ($result->getEntities() as $row) {
                if ($row instanceof ListingOverrideEntity) {
                    $existing[$row->getProductId()] = $row;
                }
            }
            $availableIds = $this->products->searchIds(new Criteria($ids), $context)->getIds();
            $writes = [];
            foreach ($ids as $productId) {
                $row = $existing[$productId] ?? null;
                $merged = array_replace($row?->getSettings() ?? [], $settings);
                // Deleted products may be excluded or marked sold, but never newly selected or reactivated.
                if (!in_array($productId, $availableIds, true) && ($row === null || (!empty($merged['enabled']) && empty($merged['sold'])))) {
                    throw new IntegrationException('selection_product_not_found', 404);
                }
                $writes[] = ['id' => $row?->getId() ?? Uuid::randomHex(), 'feedId' => $feedId, 'productId' => $productId, 'settings' => $merged];
            }
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->config->repository('override')->upsert($writes, $system));
            $this->config->invalidateJobs();
            return ['updated' => count($writes)];
        });
    }

    private function assertFeedScope(FeedEntity $feed, Context $context): void
    {
        $criteria = (new Criteria())->setLimit(1)->addSorting(new FieldSorting('createdAt'), new FieldSorting('id'));
        $firstFeed = $this->config->repository('feed')->search($criteria, $context)->getEntities()->first();
        $firstAccount = $this->config->repository('account')->search(clone $criteria, $context)->getEntities()->first();
        if (!$firstFeed instanceof FeedEntity || $firstFeed->getId() !== $feed->getId() || $firstAccount === null || $firstAccount->getUniqueIdentifier() !== $feed->getAccountId()) {
            $this->guard->require(Feature::MultiAccount);
        }
        // Local exclusion is a Basic action even if the saved feed retains premium settings after expiry.
    }
}
