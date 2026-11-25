<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Configuration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria,Sorting\FieldSorting};
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\Content\{FeedEntity,LocationEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature,FeatureAccessGuard};
use StPiBazarakiIntegration\Feed\FeedContract;
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

final readonly class ConfigurationService
{
    /**
     * @param array<string,EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>>> $repositories */
    public function __construct(private array $repositories, private Connection $connection, private FeatureAccessGuard $guard, private Taxonomy $taxonomy, private FeedToken $tokens)
    {
    }
    public static function id(string $id): string
    {
        if (!Uuid::isValid($id)) {
            throw new IntegrationException('invalid_id');
        }
        return strtolower($id);
    }
    /** @return EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> */
    public function repository(string $resource): EntityRepository
    {
        return $this->repositories[$resource] ?? throw new IntegrationException('unknown_resource', 404);
    }
    /**
     * @return list<array<string,mixed>> */
    public function list(string $resource, Context $context, ?string $feedId = null, int $limit = 100, int $page = 1): array
    {
        $criteria = (new Criteria())->setLimit(max(1, min(100, $limit)))->setOffset((max(1, $page) - 1) * max(1, min(100, $limit)))->addSorting(new FieldSorting('createdAt'), new FieldSorting('id'));
        if ($feedId !== null) {
            $criteria->addFilter(new EqualsFilter('feedId', self::id($feedId)));
        }
        $rows = [];
        $result = $this->repository($resource)->search($criteria, $context);
        foreach ($result->getEntities() as $entity) {
            $row = $entity->jsonSerialize();
            unset($row['tokenHash'],$row['extensions'],$row['_uniqueIdentifier'],$row['translated']);
            if ($resource === 'build' && str_starts_with((string)($row['state'] ?? ''), 'job_')) {
                $row['report'] = array_intersect_key(is_array($row['report'] ?? null) ? $row['report'] : [], array_flip(['kind', 'progress', 'cancelRequested', 'result', 'error']));
            }
            $rows[] = $row;
        }
        return $rows;
    }
    /** @return list<string> */
    public function selectedProductIds(string $feedId): array
    {
        self::id($feedId);
        return $this->connection->fetchFirstColumn("SELECT product_id FROM stpi_bz_listing_override WHERE feed_id = UNHEX(:feed) AND JSON_EXTRACT(settings, '$.enabled') = true ORDER BY product_id", ['feed' => $feedId]);
    }

    public function feed(string $id, Context $context): FeedEntity
    {
        $entity = $this->repository('feed')->search(new Criteria([self::id($id)]), $context)->getEntities()->first();
        if (!$entity instanceof FeedEntity) {
            throw new IntegrationException('feed_not_found', 404);
        }
        return $entity;
    }
    public function location(string $id, string $accountId, Context $context): LocationEntity
    {
        $entity = $this->repository('location')->search(new Criteria([self::id($id)]), $context)->getEntities()->first();
        if (!$entity instanceof LocationEntity || $entity->getAccountId() !== $accountId) {
            throw new IntegrationException('invalid_location');
        }
        return $entity;
    }
    public function assertFeedEntitlements(FeedEntity $feed, Context $context): void
    {
        $first = $this->repository('feed')->search((new Criteria())->setLimit(1)->addSorting(new FieldSorting('createdAt'), new FieldSorting('id')), $context)->getEntities()->first();
        if ($first instanceof FeedEntity && $first->getId() !== $feed->getId()) {
            $this->guard->require(Feature::MultiAccount);
        }
        $firstAccount = $this->repository('account')->search((new Criteria())->setLimit(1)->addSorting(new FieldSorting('createdAt'), new FieldSorting('id')), $context)->getEntities()->first();
        if ($firstAccount === null || $firstAccount->getUniqueIdentifier() !== $feed->getAccountId()) {
            $this->guard->require(Feature::MultiAccount);
        }
        $this->premium($feed->getSettings());
    }
    /** @param list<string> $locationIds */
    public function assertLocationEntitlements(array $locationIds, string $accountId, Context $context): void
    {
        if ($locationIds === []) {
            return;
        }
        $first = $this->repository('location')->search((new Criteria())->setLimit(1)->addFilter(new EqualsFilter('accountId', $accountId))->addSorting(new FieldSorting('createdAt'), new FieldSorting('id')), $context)->getEntities()->first();
        if (!$first instanceof LocationEntity || array_diff($locationIds, [$first->getId()]) !== []) {
            $this->guard->require(Feature::MultiAccount);
        }
    }
    /**
     * @param array<string,mixed> $data
     *
     * @return array{id:string} */
    public function save(string $resource, array $data, Context $context): array
    {
        if ($resource === 'build') {
            throw new IntegrationException('read_only_resource', 403);
        }
        $allowed = match($resource) {
            'account' => ['id','name','settings'], 'location' => ['id','accountId','name','district','settings'],
            'feed' => ['id','accountId','name','salesChannelId','languageId','productStreamId','enabled','settings'],
            'mapping' => ['id','feedId','shopwareCategoryId','bazarakiCategory','attributes'], 'override' => ['id','feedId','productId','settings'],
            default => throw new IntegrationException('unknown_resource', 404),
        };
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw new IntegrationException('unknown_configuration_field');
        }
        $isNew = !isset($data['id']);
        $data['id'] = self::id((string)($data['id'] ?? Uuid::randomHex()));
        $existing = $isNew ? null : $this->repository($resource)->search(new Criteria([$data['id']]), $context)->getEntities()->first();
        if (!$isNew && $existing === null) {
            throw new IntegrationException('configuration_not_found', 404);
        }
        foreach ($allowed as $key) {
            if (in_array($key, ['settings','attributes','productStreamId','enabled','id'], true)) {
                continue;
            }
            if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === '' || mb_strlen($data[$key]) > 255) {
                throw new IntegrationException('invalid_configuration:'.$key);
            }
            $data[$key] = trim($data[$key]);
            if (str_ends_with($key, 'Id') && $key !== 'bazarakiCategory') {
                self::id($data[$key]);
            }
        }
        foreach (['settings','attributes'] as $key) {
            if (in_array($key, $allowed, true)) {
                $data[$key] ??= [];
                if (!is_array($data[$key]) || strlen(json_encode($data[$key], JSON_THROW_ON_ERROR)) > 65536) {
                    throw new IntegrationException('invalid_configuration:'.$key);
                }
            }
        }
        if (in_array($resource, ['feed', 'override'], true)) {
            $this->assertActionPermissions($resource, $data['settings'] ?? [], $existing?->get('settings') ?? [], $context);
        }
        if ($resource === 'account') {
            $this->keys($data['settings'], ['externalReference']);
            if (isset($data['settings']['externalReference']) && (!is_string($data['settings']['externalReference']) || strlen($data['settings']['externalReference']) > 120)) {
                throw new IntegrationException('invalid_configuration');
            }
        }
        if ($resource === 'location') {
            $this->keys($data['settings'], []);
            if (!$this->taxonomy->district($data['district'])) {
                throw new IntegrationException('invalid_district');
            }
        }
        if ($resource === 'feed') {
            $data['enabled'] ??= false;
            if (!is_bool($data['enabled'])) {
                throw new IntegrationException('invalid_configuration:enabled');
            }
            if (isset($data['productStreamId'])) {
                self::id((string)$data['productStreamId']);
            } else {
                $data['productStreamId'] = null;
            }
            $s = $data['settings'];
            $this->keys($s, ['locationId','stockBuffer','variantStrategy','removalLimitPercent','titleTemplate','descriptionTemplate','priceRule','rules','xmlContract','xmlContractConfirmed','xmlContractConfirmedHash','businessApproved','imageReviewed','ownershipConfirmed']);
            if (array_key_exists('xmlContract', $s)) {
                if (!is_array($s['xmlContract'])) {
                    throw new IntegrationException('invalid_xml_contract');
                }
                $profile = FeedContract::validateProfile($s['xmlContract']);
                if (isset($s['xmlContractConfirmed']) && !is_bool($s['xmlContractConfirmed'])) {
                    throw new IntegrationException('invalid_xml_contract');
                }
                if (($s['xmlContractConfirmed'] ?? false) === true) {
                    $s['xmlContractConfirmedHash'] = $profile->fingerprint();
                } else {
                    unset($s['xmlContractConfirmedHash']);
                }
            } elseif (isset($s['xmlContractConfirmed']) || isset($s['xmlContractConfirmedHash'])) {
                throw new IntegrationException('invalid_xml_contract');
            }
            if ($data['enabled']) {
                FeedContract::fromSettings($s)->requireComplete();
                foreach (['businessApproved', 'imageReviewed', 'ownershipConfirmed'] as $review) {
                    if (($s[$review] ?? false) !== true) {
                        throw new IntegrationException('merchant_review_required', 409);
                    }
                }
            }
            $data['settings'] = $s;
            if (isset($s['locationId'])) {
                $this->location((string)$s['locationId'], $data['accountId'], $context);
            }
            if (isset($s['stockBuffer']) && (!is_int($s['stockBuffer']) || $s['stockBuffer'] < 0 || $s['stockBuffer'] > 100000)) {
                throw new IntegrationException('invalid_stock_buffer');
            }
            if (isset($s['removalLimitPercent']) && (!is_int($s['removalLimitPercent']) || $s['removalLimitPercent'] < 0 || $s['removalLimitPercent'] > 50)) {
                throw new IntegrationException('invalid_removal_limit');
            }
            if (isset($s['variantStrategy']) && $s['variantStrategy'] !== 'representative') {
                throw new IntegrationException('invalid_variant_strategy');
            }
            foreach (['businessApproved','imageReviewed','ownershipConfirmed'] as $key) {
                if (isset($s[$key]) && !is_bool($s[$key])) {
                    throw new IntegrationException('invalid_configuration:'.$key);
                }
            }
            $this->premium($s);
            foreach ($s['rules'] ?? [] as $rule) {
                if (isset($rule['locationId'])) {
                    $this->location($rule['locationId'], $data['accountId'], $context);
                }
            }
            if ($existing instanceof FeedEntity && $existing->getAccountId() !== $data['accountId']) {
                throw new IntegrationException('account_change_requires_new_feed');
            }
        }
        if ($resource === 'mapping') {
            $this->feed($data['feedId'], $context);
            $this->taxonomy->category($data['bazarakiCategory']);
            // Each mapping source is explicit; no arbitrary property paths or evaluation.
            foreach ($data['attributes'] as $key => $source) {
                if (!isset($this->taxonomy->category($data['bazarakiCategory'])['attributes'][$key]) || !is_array($source)) {
                    throw new IntegrationException('invalid_attribute_mapping');
                }
                $this->keys($source, ['source','value','field','values']);
                if (!in_array($source['source'] ?? '', ['static','customField','property'], true)) {
                    throw new IntegrationException('invalid_attribute_mapping');
                }
                if ($source['source'] === 'static' && (!isset($source['value']) || !is_string($source['value']))) {
                    throw new IntegrationException('invalid_attribute_mapping');
                }
                if ($source['source'] !== 'static' && (!isset($source['field']) || !is_string($source['field']) || !preg_match('/^[a-zA-Z0-9_-]{1,120}$/D', $source['field']))) {
                    throw new IntegrationException('invalid_attribute_mapping');
                }
                if (isset($source['values'])) {
                    if (!is_array($source['values']) || count($source['values']) > 500) {
                        throw new IntegrationException('invalid_attribute_mapping');
                    }
                    foreach ($source['values'] as $value) {
                        if (!is_string($value) || strlen($value) > 255) {
                            throw new IntegrationException('invalid_attribute_mapping');
                        }
                    }
                }
            }
        }
        if ($resource === 'override') {
            $feed = $this->feed($data['feedId'], $context);
            $s = $data['settings'];
            $this->keys($s, ['enabled','category','attributes','representative','sold','title','description','price','locationId']);
            foreach (['enabled','representative','sold'] as $key) {
                if (isset($s[$key]) && !is_bool($s[$key])) {
                    throw new IntegrationException('invalid_configuration:'.$key);
                }
            }
            foreach (['category', 'locationId', 'price', 'title', 'description'] as $key) {
                if (isset($s[$key]) && (!is_string($s[$key]) || mb_strlen($s[$key]) > 10000)) {
                    throw new IntegrationException('invalid_configuration:'.$key);
                }
            }
            if (isset($s['category'])) {
                $this->taxonomy->category((string)$s['category']);
            }
            if (isset($s['attributes'])) {
                if (!is_array($s['attributes']) || count($s['attributes']) > 100) {
                    throw new IntegrationException('invalid_attribute_value');
                }
                foreach ($s['attributes'] as $k => $v) {
                    if (!is_string($v) || strlen($v) > 255) {
                        throw new IntegrationException('invalid_attribute_value');
                    }
                }
            }
            if (isset($s['locationId'])) {
                $this->location((string)$s['locationId'], $feed->getAccountId(), $context);
            }
            if (isset($s['title']) || isset($s['description'])) {
                $this->guard->require(Feature::ListingOptimizer);
            }
            if (isset($s['price'])) {
                $this->guard->require(Feature::AdvancedPricing);
                \StPiBazarakiIntegration\Pricing\DecimalPrice::checked((string)$s['price']);
            }
        }
        return $this->connection->transactional(function () use ($resource, $data, $context, $isNew): array {
            // Serialize configuration creates to prevent Basic quota races, also on an empty table.
            $this->connection->fetchOne("SELECT id FROM plugin WHERE name = 'StPiBazarakiIntegration' FOR UPDATE");
            if ($isNew && in_array($resource, ['account','feed'], true) && $this->repository($resource)->searchIds((new Criteria())->setLimit(1), $context)->getTotal() > 0) {
                $this->guard->require(Feature::MultiAccount);
            }
            if ($isNew && $resource === 'location') {
                $c = (new Criteria())->setLimit(1)->addFilter(new EqualsFilter('accountId', $data['accountId']));
                if ($this->repository('location')->searchIds($c, $context)->getTotal() > 0) {
                    $this->guard->require(Feature::MultiAccount);
                }
            }
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->repository($resource)->upsert([$data], $system));
            $this->invalidateJobs();
            return ['id' => $data['id']];
        });
    }
    /**
     * @return array{token:string} */
    public function rotateToken(string $id, Context $context): array
    {
        $this->feed($id, $context);
        $token = $this->tokens->issue();
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->repository('feed')->update([['id' => $id,'tokenHash' => $token['hash']]], $system));
        return ['token' => $token['token']];
    }
    /**
     * @param array<string,mixed> $report */
    public function recordBuild(string $id, string $state, array $report, Context $context): void
    {
        // Reports contain error codes and counts only; never tokens, product descriptions or credentials.
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->repository('build')->create([['id' => Uuid::randomHex(),'feedId' => $id,'state' => $state,'report' => $report]], $system));
        $this->purgeExpiredBuilds($id);
    }
    public function invalidateJobs(): void
    {
        $this->connection->executeStatement("UPDATE stpi_bz_build SET report = JSON_SET(report, '$.configurationChanged', true), updated_at = UTC_TIMESTAMP(3) WHERE state IN ('job_queued','job_running')");
    }
    public function purgeExpiredBuilds(string $feedId): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM stpi_bz_build WHERE feed_id = :feed AND state NOT IN (\'job_queued\',\'job_running\') AND created_at < :cutoff', ['feed' => Uuid::fromHexToBytes(self::id($feedId)), 'cutoff' => (new \DateTimeImmutable('-30 days'))->format('Y-m-d H:i:s')]);
    }
    /**
     * @param array<string,mixed> $data
     * @param list<string> $allowed */
    private function keys(array $data, array $allowed): void
    {
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw new IntegrationException('unknown_configuration_field');
        }
    }
    /** @param array<string,mixed> $settings
     * @param array<string,mixed> $previous */
    private function assertActionPermissions(string $resource, array $settings, array $previous, Context $context): void
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || !in_array($resource, ['feed', 'override'], true)) {
            return;
        }
        $actions = $resource === 'feed' ? ['prices' => ['priceRule'], 'templates' => ['titleTemplate', 'descriptionTemplate']] : ['prices' => ['price'], 'templates' => ['title', 'description']];
        foreach ($actions as $right => $fields) {
            $signature = static function (array $data) use ($fields, $resource): array {
                $values = array_intersect_key($data, array_flip($fields));
                foreach ($resource === 'feed' && is_array($data['rules'] ?? null) ? $data['rules'] : [] as $index => $rule) {
                    if (!is_array($rule)) {
                        continue;
                    }
                    $configured = array_intersect_key($rule, array_flip($fields));
                    if ($configured !== []) {
                        $key = is_string($rule['id'] ?? null) ? $rule['id'] : 'invalid-'.$index;
                        $values['rules'][$key] = array_intersect_key($rule, array_flip(['id', 'priority', 'categoryId', 'locationId', ...$fields]));
                    }
                }
                return self::canonicalActionValues($values);
            };
            if ($signature($settings) !== $signature($previous) && !$source->isAllowed('stpi_bazaraki.'.$right)) {
                throw new IntegrationException('action_permission_required:'.$right, 403);
            }
        }
    }

    /** Canonicalize object keys while retaining every scalar type and value.
     * @param array<mixed> $values
     *
     * @return array<mixed> */
    private static function canonicalActionValues(array $values): array
    {
        ksort($values, SORT_STRING);
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::canonicalActionValues($value);
            }
        }
        return $values;
    }

    /**
     * @param array<string,mixed> $settings */
    private function premium(array $settings): void
    {
        foreach (['titleTemplate','descriptionTemplate'] as $key) {
            if (isset($settings[$key])) {
                if (!is_string($settings[$key]) || mb_strlen($settings[$key]) > 10000) {
                    throw new IntegrationException('invalid_template');
                }if ($settings[$key] !== '') {
                    $this->guard->require(Feature::ListingOptimizer);
                }
            }
        }
        if (!empty($settings['priceRule'])) {
            if (!is_array($settings['priceRule'])) {
                throw new IntegrationException('invalid_price_rule');
            }\StPiBazarakiIntegration\Pricing\PriceStrategy::validate($settings['priceRule']);
            $this->guard->require(Feature::AdvancedPricing);
        }
        \StPiBazarakiIntegration\Optimization\ListingRules::validate($settings['rules'] ?? []);
        foreach ($settings['rules'] ?? [] as $rule) {
            if (isset($rule['priceRule'])) {
                $this->guard->require(Feature::AdvancedPricing);
            }
            if (isset($rule['titleTemplate']) || isset($rule['descriptionTemplate'])) {
                $this->guard->require(Feature::ListingOptimizer);
            }
        }
    }
}
