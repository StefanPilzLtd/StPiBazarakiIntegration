<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class FeedBuilder
{
    public function __construct(private ConfigurationService $config, private ProductCatalog $catalog, private AtomicFeedStore $store, private StreamingXmlWriter $writer, private RemovalGuard $removals, private FeedContract $contract)
    {
    }
    /**
     * @return array<string,mixed> */
    public function build(string $id, Context $context, bool $dryRun = true): array
    {
        $feed = $this->config->feed($id, $context);

        if (!$dryRun && !$feed->getEnabled()) {
            throw new IntegrationException('feed_disabled', 409);
        }
        $ids = [];
        $physical = [];
        $fingerprints = [];
        $errors = [];
        $count = 0;
        $invalid = 0;
        $excluded = 0;
        $selectedIds = $feed->getProductStreamId() === null ? $this->config->selectedProductIds($id) : null;
        $listings = function () use ($feed, $context, $selectedIds, &$ids, &$physical, &$fingerprints, &$errors, &$count, &$invalid, &$excluded): \Generator {
            for ($page = 1;;++$page) {
                $batch = $this->catalog->page($feed, $context, $page, 100, '', $selectedIds);
                foreach ($batch['items'] as $listing) {
                    ++$count;
                    if (in_array($listing['localState'], ['excluded', 'sold', 'unavailable'], true)) {
                        ++$excluded;
                        continue;
                    }
                    if ($listing['errors'] !== []) {
                        ++$invalid;
                        foreach ($listing['errors'] as $code) {
                            $errors[$code] = ($errors[$code] ?? 0) + 1;
                        }continue;
                    }
                    if (isset($ids[$listing['externalId']]) || isset($physical[$listing['physicalItemId']]) || isset($fingerprints[$listing['deduplicationKey']])) {
                        throw new IntegrationException('duplicate_physical_item', 409);
                    }
                    $ids[$listing['externalId']] = true;
                    $physical[$listing['physicalItemId']] = true;
                    $fingerprints[$listing['deduplicationKey']] = true;
                    yield $listing;
                }
                if ($page * 100 >= $batch['total']) {
                    break;
                }
            }
        };
        try {
            $this->config->assertFeedEntitlements($feed, $context);
            if ($dryRun) {
                foreach ($listings() as $_) {
                }$report = ['selected' => $count,'valid' => count($ids),'invalid' => $invalid,'excluded' => $excluded,'errors' => $errors,'contractComplete' => false,'remoteState' => null];
                $this->config->recordBuild($id, 'dry_run', $report, $context);
                return $report;
            }
            $contract = $this->contract;
            $contract->requireComplete();
            $s = $feed->getSettings();
            if (($s['businessApproved'] ?? false) !== true || ($s['imageReviewed'] ?? false) !== true || ($s['ownershipConfirmed'] ?? false) !== true) {
                throw new IntegrationException('merchant_review_required', 409);
            }
            $manifest = $this->store->publish($id, function (string $path, ?array $previous) use ($listings, $contract, &$ids, &$physical, &$fingerprints, &$count, &$invalid, &$errors, $s, $context, $id): array {
                $this->writer->write($path, $listings(), $contract);
                $this->removals->removed($previous['ids'] ?? [], array_keys($ids), (int)($s['removalLimitPercent'] ?? 10));
                // Never silently drop invalid previously exported products, even below removal threshold.
                if ($invalid > 0) {
                    throw new IntegrationException('invalid_products_hold_feed', 409);
                }
                for ($page = 1;;++$page) {
                    $feeds = $this->config->list('feed', $context, null, 100, $page);
                    foreach ($feeds as $other) {
                        if ($other['id'] === $id) {
                            continue;
                        }$old = $this->store->current($other['id']);
                        if (array_intersect(array_keys($physical), $old['physicalItemIds'] ?? []) !== [] || array_intersect(array_keys($fingerprints), $old['fingerprints'] ?? []) !== []) {
                            throw new IntegrationException('duplicate_item_across_feeds', 409);
                        }
                    }if (count($feeds) < 100) {
                        break;
                    }
                }
                return ['ids' => array_keys($ids),'physicalItemIds' => array_keys($physical), 'fingerprints' => array_keys($fingerprints),'selected' => $count,'valid' => count($ids),'invalid' => $invalid,'errors' => $errors,'contract' => $contract->version];
            });
            $this->config->recordBuild($id, 'included', ['valid' => count($ids),'bytes' => $manifest['bytes'],'sha256' => $manifest['sha256'],'remoteState' => null], $context);
            return $manifest;
        } catch (IntegrationException $e) {
            $this->config->recordBuild($id, 'held', ['error' => $e->errorCode,'remoteState' => null], $context);
            throw $e;
        }
    }
}
