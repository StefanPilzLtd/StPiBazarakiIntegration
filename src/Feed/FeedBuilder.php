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
     * @param null|callable(array{processed:int,valid:int,invalid:int,excluded:int}):void $checkpoint
     * @param null|callable():void $beginCommit
     * @param null|callable(array<string,mixed>,\Doctrine\DBAL\Connection):void $commitResult
     *
     * @return array<string,mixed> */
    public function build(string $id, Context $context, bool $dryRun = true, ?callable $checkpoint = null, ?callable $beginCommit = null, ?callable $commitResult = null): array
    {
        $feed = $this->preflight($id, $context, $dryRun);
        $ids = [];
        $physical = [];
        $fingerprints = [];
        $errors = [];
        $count = 0;
        $invalid = 0;
        $excluded = 0;
        $progress = static function () use ($checkpoint, &$count, &$ids, &$invalid, &$excluded): void {
            if ($checkpoint !== null) {
                $checkpoint(['processed' => $count, 'valid' => count($ids), 'invalid' => $invalid, 'excluded' => $excluded]);
            }
        };
        $progress();
        $listings = function () use ($feed, $context, $progress, &$ids, &$physical, &$fingerprints, &$errors, &$count, &$invalid, &$excluded): \Generator {
            foreach ($this->catalog->iterate($feed, $context) as $listing) {
                if ($count > 0 && $count % 500 === 0) {
                    $progress();
                }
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
        };
        try {
            $this->config->assertFeedEntitlements($feed, $context);
            if ($dryRun) {
                foreach ($listings() as $_) {
                }
                $progress();
                $report = ['selected' => $count,'valid' => count($ids),'invalid' => $invalid,'excluded' => $excluded,'errors' => $errors,'contractComplete' => $this->contractFor($feed)->isComplete(),'remoteState' => null];
                $this->config->recordBuild($id, 'dry_run', $report, $context);
                return $report;
            }
            $contract = $this->contractFor($feed);
            $contract->requireComplete();
            $s = $feed->getSettings();
            if (($s['businessApproved'] ?? false) !== true || ($s['imageReviewed'] ?? false) !== true || ($s['ownershipConfirmed'] ?? false) !== true) {
                throw new IntegrationException('merchant_review_required', 409);
            }
            $manifest = $this->store->publish($id, function (string $path, ?array $previous) use ($listings, $contract, &$ids, &$physical, &$fingerprints, &$count, &$invalid, &$errors, $s, $context, $id, $progress): array {
                $this->writer->write($path, $listings(), $contract);
                $progress();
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
            }, function () use ($progress, $beginCommit): void {
                $progress();
                if ($beginCommit !== null) {
                    $beginCommit();
                }
            }, $commitResult);
            $this->config->recordBuild($id, 'included', ['valid' => count($ids),'bytes' => $manifest['bytes'],'sha256' => $manifest['sha256'],'remoteState' => null], $context);
            return $manifest;
        } catch (IntegrationException $e) {
            $this->config->recordBuild($id, 'held', ['error' => $e->errorCode,'remoteState' => null], $context);
            throw $e;
        }
    }
    /** Cheap checks run before queue acceptance and again in the worker. */
    public function preflight(string $id, Context $context, bool $dryRun = true): \StPiBazarakiIntegration\Core\Content\FeedEntity
    {
        $feed = $this->config->feed($id, $context);
        if (!$dryRun && !$feed->getEnabled()) {
            throw new IntegrationException('feed_disabled', 409);
        }
        $this->config->assertFeedEntitlements($feed, $context);
        if (!$dryRun) {
            $this->contractFor($feed)->requireComplete();
            $settings = $feed->getSettings();
            if (($settings['businessApproved'] ?? false) !== true || ($settings['imageReviewed'] ?? false) !== true || ($settings['ownershipConfirmed'] ?? false) !== true) {
                throw new IntegrationException('merchant_review_required', 409);
            }
        }
        return $feed;
    }

    private function contractFor(\StPiBazarakiIntegration\Core\Content\FeedEntity $feed): FeedContract
    {
        return array_key_exists('xmlContract', $feed->getSettings()) ? FeedContract::fromSettings($feed->getSettings()) : $this->contract;
    }

}
