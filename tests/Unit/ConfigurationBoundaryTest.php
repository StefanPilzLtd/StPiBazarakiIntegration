<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult, IdSearchResult};
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\Content\{AccountEntity, FeedEntity, LocationEntity, MappingEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver};
use StPiBazarakiIntegration\Security\FeedToken;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

final class ConfigurationBoundaryTest extends TestCase
{
    private const FEED = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const ACCOUNT = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const CATEGORY = 'cccccccccccccccccccccccccccccccc';
    private const PRODUCT = 'dddddddddddddddddddddddddddddddd';

    /** @return array<string,array{string,array<string,mixed>,string}> */
    public static function invalidConfigurations(): array
    {
        $account = ['name' => 'Merchant', 'settings' => []];
        $feed = ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => []];
        $mapping = ['feedId' => self::FEED, 'shopwareCategoryId' => self::CATEGORY, 'bazarakiCategory' => '263', 'attributes' => []];
        $override = ['feedId' => self::FEED, 'productId' => self::PRODUCT, 'settings' => []];
        $cases = [
            'build_is_read_only' => ['build', [], 'read_only_resource'],
            'resource_allowlist' => ['user', [], 'unknown_resource'],
            'top_level_allowlist' => ['account', [...$account, 'tokenHash' => 'forged'], 'unknown_configuration_field'],
            'name_required' => ['account', [...$account, 'name' => ' '], 'invalid_configuration:name'],
            'name_type' => ['account', [...$account, 'name' => true], 'invalid_configuration:name'],
            'settings_type' => ['account', [...$account, 'settings' => 'invalid'], 'invalid_configuration:settings'],
            'settings_size' => ['account', [...$account, 'settings' => ['externalReference' => str_repeat('x', 65537)]], 'invalid_configuration:settings'],
            'external_reference_type' => ['account', [...$account, 'settings' => ['externalReference' => []]], 'invalid_configuration'],
            'external_reference_length' => ['account', [...$account, 'settings' => ['externalReference' => str_repeat('x', 121)]], 'invalid_configuration'],
            'settings_allowlist' => ['account', [...$account, 'settings' => ['password' => 'must-never-be-stored']], 'unknown_configuration_field'],
            'feed_enabled_type' => ['feed', [...$feed, 'enabled' => 'true'], 'invalid_configuration:enabled'],
            'feed_invalid_uuid' => ['feed', [...$feed, 'salesChannelId' => 'invalid'], 'invalid_id'],
            'stream_invalid_uuid' => ['feed', [...$feed, 'productStreamId' => 'invalid'], 'invalid_id'],
            'stock_negative' => ['feed', [...$feed, 'settings' => ['stockBuffer' => -1]], 'invalid_stock_buffer'],
            'stock_float' => ['feed', [...$feed, 'settings' => ['stockBuffer' => 0.5]], 'invalid_stock_buffer'],
            'stock_overflow' => ['feed', [...$feed, 'settings' => ['stockBuffer' => 100001]], 'invalid_stock_buffer'],
            'removal_type' => ['feed', [...$feed, 'settings' => ['removalLimitPercent' => '10']], 'invalid_removal_limit'],
            'removal_overflow' => ['feed', [...$feed, 'settings' => ['removalLimitPercent' => 51]], 'invalid_removal_limit'],
            'variant_allowlist' => ['feed', [...$feed, 'settings' => ['variantStrategy' => 'all']], 'invalid_variant_strategy'],
            'review_is_explicit_boolean' => ['feed', [...$feed, 'settings' => ['ownershipConfirmed' => 'yes']], 'invalid_configuration:ownershipConfirmed'],
            'template_type' => ['feed', [...$feed, 'settings' => ['titleTemplate' => []]], 'invalid_template'],
            'template_length' => ['feed', [...$feed, 'settings' => ['descriptionTemplate' => str_repeat('x', 10001)]], 'invalid_template'],
            'price_rule_type' => ['feed', [...$feed, 'settings' => ['priceRule' => '20%']], 'invalid_price_rule'],
            'mapping_attributes_type' => ['mapping', [...$mapping, 'attributes' => true], 'invalid_configuration:attributes'],
            'mapping_unknown_attribute' => ['mapping', [...$mapping, 'attributes' => ['invented' => ['source' => 'static', 'value' => '2']]], 'invalid_attribute_mapping'],
            'mapping_source_allowlist' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'evaluate', 'value' => '2']]], 'invalid_attribute_mapping'],
            'mapping_source_type' => ['mapping', [...$mapping, 'attributes' => ['condition' => '2']], 'invalid_attribute_mapping'],
            'mapping_static_type' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'static', 'value' => 2]]], 'invalid_attribute_mapping'],
            'mapping_path_injection' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'customField', 'field' => '../secrets']]], 'invalid_attribute_mapping'],
            'mapping_field_required' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'property']]], 'invalid_attribute_mapping'],
            'mapping_source_fields_allowlist' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'static', 'value' => '2', 'callback' => 'system']]], 'unknown_configuration_field'],
            'mapping_values_type' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'customField', 'field' => 'condition', 'values' => 'invalid']]], 'invalid_attribute_mapping'],
            'mapping_values_count' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'customField', 'field' => 'condition', 'values' => array_fill(0, 501, '2')]]], 'invalid_attribute_mapping'],
            'mapping_value_type' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'customField', 'field' => 'condition', 'values' => ['new' => 2]]]], 'invalid_attribute_mapping'],
            'mapping_value_length' => ['mapping', [...$mapping, 'attributes' => ['condition' => ['source' => 'customField', 'field' => 'condition', 'values' => ['new' => str_repeat('x', 256)]]]], 'invalid_attribute_mapping'],
            'override_enabled_type' => ['override', [...$override, 'settings' => ['enabled' => 'true']], 'invalid_configuration:enabled'],
            'override_title_type' => ['override', [...$override, 'settings' => ['title' => []]], 'invalid_configuration:title'],
            'override_title_length' => ['override', [...$override, 'settings' => ['title' => str_repeat('x', 10001)]], 'invalid_configuration:title'],
            'override_attributes_type' => ['override', [...$override, 'settings' => ['attributes' => 'invalid']], 'invalid_attribute_value'],
            'override_attributes_count' => ['override', [...$override, 'settings' => ['attributes' => array_fill(0, 101, '2')]], 'invalid_attribute_value'],
            'override_attribute_type' => ['override', [...$override, 'settings' => ['attributes' => ['condition' => 2]]], 'invalid_attribute_value'],
            'override_attribute_length' => ['override', [...$override, 'settings' => ['attributes' => ['condition' => str_repeat('x', 256)]]], 'invalid_attribute_value'],
        ];
        return $cases;
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidInputIsRejectedBeforeAnyDatabaseWrite(string $resource, array $input, string $expected): void
    {
        $f = $this->fixture();
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects($expected, fn () => $f['config']->save($resource, $input, Context::createDefaultContext()));
    }

    public function testCrossAccountLocationCannotBeAssignedToFeedOrOverride(): void
    {
        $f = $this->fixture();
        $f['location']->setAccountId(str_repeat('e', 32));
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects('invalid_location', fn () => $f['config']->save('feed', ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => ['locationId' => $f['location']->getId()]], Context::createDefaultContext()));
        $this->rejects('invalid_location', fn () => $f['config']->save('override', ['feedId' => self::FEED, 'productId' => self::PRODUCT, 'settings' => ['locationId' => $f['location']->getId()]], Context::createDefaultContext()));
    }

    public function testExistingFeedCannotMoveToAnotherAccount(): void
    {
        $f = $this->fixture();
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects('account_change_requires_new_feed', fn () => $f['config']->save('feed', ['id' => self::FEED, 'accountId' => str_repeat('e', 32), 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => []], Context::createDefaultContext()));
    }

    public function testStoredPremiumRulesAreRetainedButCannotRunAfterDowngrade(): void
    {
        $purchases = new MutablePurchases(['advanced']);
        $f = $this->fixture($purchases);
        $settings = ['priceRule' => ['fixed' => '2.50'], 'titleTemplate' => '{{ name }}', 'descriptionTemplate' => '{{ description }}'];
        $f['feed']->setSettings($settings);
        $f['config']->assertFeedEntitlements($f['feed'], Context::createDefaultContext());
        $purchases->purchases = [];
        $this->rejects('entitlement_required', fn () => $f['config']->assertFeedEntitlements($f['feed'], Context::createDefaultContext()));
        self::assertSame($settings, $f['feed']->getSettings());
        $f['feed']->setSettings(['descriptionTemplate' => '{{ description }}']);
        $this->rejects('entitlement_required', fn () => $f['config']->assertFeedEntitlements($f['feed'], Context::createDefaultContext()));
    }

    public function testBasicCannotUseAdditionalFeedAccountOrLocation(): void
    {
        $f = $this->fixture();
        $otherFeed = clone $f['feed'];
        $otherFeed->setId(str_repeat('e', 32));
        $this->rejects('entitlement_required', fn () => $f['config']->assertFeedEntitlements($otherFeed, Context::createDefaultContext()));
        $f['feed']->setAccountId(str_repeat('f', 32));
        $this->rejects('entitlement_required', fn () => $f['config']->assertFeedEntitlements($f['feed'], Context::createDefaultContext()));
        $f['config']->assertLocationEntitlements([], self::ACCOUNT, Context::createDefaultContext());
        $f['config']->assertLocationEntitlements([$f['location']->getId()], self::ACCOUNT, Context::createDefaultContext());
        $this->rejects('entitlement_required', fn () => $f['config']->assertLocationEntitlements([str_repeat('e', 32)], self::ACCOUNT, Context::createDefaultContext()));
    }

    public function testBasicCannotSavePremiumFeedRulesOrListingOverrides(): void
    {
        $f = $this->fixture();
        $f['db']->expects(self::never())->method('transactional');
        $base = ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT];
        $this->rejects('entitlement_required', fn () => $f['config']->save('feed', [...$base, 'settings' => ['titleTemplate' => '{{ name }}']], Context::createDefaultContext()));
        $this->rejects('entitlement_required', fn () => $f['config']->save('feed', [...$base, 'settings' => ['priceRule' => ['fixed' => '2.50']]], Context::createDefaultContext()));
        $this->rejects('entitlement_required', fn () => $f['config']->save('override', ['feedId' => self::FEED, 'productId' => self::PRODUCT, 'settings' => ['title' => 'Merchant text']], Context::createDefaultContext()));
    }

    public function testScopedRulesRequireAnActivePurchaseBeforeAnyWrite(): void
    {
        $f = $this->fixture();
        $f['db']->expects(self::never())->method('transactional');
        foreach (['priceRule' => ['fixed' => '1.00'], 'titleTemplate' => '{{ name }}'] as $action => $value) {
            $settings = ['rules' => [['id' => str_repeat('2', 32), 'priority' => 0, 'categoryId' => self::CATEGORY, $action => $value]]];
            $this->rejects('entitlement_required', fn () => $f['config']->save('feed', ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => $settings], Context::createDefaultContext()));
        }
    }

    public function testScopedRulesCannotReferToAnotherAccountsLocation(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $f['location']->setAccountId(str_repeat('e', 32));
        $f['db']->expects(self::never())->method('transactional');
        $settings = ['rules' => [['id' => str_repeat('2', 32), 'priority' => 0, 'locationId' => $f['location']->getId(), 'priceRule' => ['fixed' => '1.00']]]];
        $this->rejects('invalid_location', fn () => $f['config']->save('feed', ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => $settings], Context::createDefaultContext()));
    }

    public function testNativeAdminSourceNeedsFieldSpecificPermissionsIncludingRemoval(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.feeds', 'stpi_bazaraki.listings']);
        $context = Context::createDefaultContext($source);
        $f['db']->expects(self::never())->method('transactional');
        $base = ['id' => self::FEED, 'accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT];
        $this->rejects('action_permission_required:prices', fn () => $f['config']->save('feed', [...$base, 'settings' => ['priceRule' => ['fixed' => '1']]], $context));
        $this->rejects('action_permission_required:templates', fn () => $f['config']->save('feed', [...$base, 'settings' => ['titleTemplate' => '{{ name }}']], $context));
        $f['feed']->setSettings(['rules' => [['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => self::CATEGORY, 'priceRule' => ['fixed' => '1']]]]);
        $this->rejects('action_permission_required:prices', fn () => $f['config']->save('feed', [...$base, 'settings' => []], $context));
    }

    /** @return array<string,array{string,string}> */
    public static function distinctNumericTemplates(): array
    {
        return ['leading zero' => ['01', '1'], 'decimal notation' => ['1.0', '1'], 'magic zero' => ['0e123', '0e456']];
    }

    #[DataProvider('distinctNumericTemplates')]
    public function testNumericLiteralTemplateChangesRequireFieldPermission(string $previous, string $next): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.feeds']);
        $f['feed']->setSettings(['titleTemplate' => $previous]);
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects('action_permission_required:templates', fn () => $f['config']->save('feed', ['id' => self::FEED, 'accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => ['titleTemplate' => $next]], Context::createDefaultContext($source)));
    }

    public function testScopedNumericLiteralAndScalarTypeChangesRequireFieldPermission(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.feeds']);
        $rule = ['id' => str_repeat('1', 32), 'priority' => 1, 'categoryId' => self::CATEGORY, 'titleTemplate' => '01'];
        $f['feed']->setSettings(['rules' => [$rule]]);
        $f['db']->expects(self::never())->method('transactional');
        $base = ['id' => self::FEED, 'accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT];
        foreach ([['titleTemplate' => '1'], ['priority' => '1']] as $change) {
            $this->rejects('action_permission_required:templates', fn () => $f['config']->save('feed', [...$base, 'settings' => ['rules' => [array_replace($rule, $change)]]], Context::createDefaultContext($source)));
        }
    }

    public function testObjectKeyAndRuleOrderChangesPreserveSemanticPermissions(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.feeds']);
        $rules = [
            ['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => self::CATEGORY, 'priceRule' => ['fixed' => '1', 'percent' => '10']],
            ['id' => str_repeat('2', 32), 'priority' => 1, 'categoryId' => self::CATEGORY, 'priceRule' => ['fixed' => '2', 'percent' => '20']],
        ];
        $f['feed']->setSettings(['rules' => $rules]);
        $f['db']->expects(self::once())->method('transactional')->willReturnCallback(static fn (callable $run) => $run());
        $f['feedRepository']->expects(self::once())->method('upsert');
        $reordered = array_map(static function (array $rule): array {
            $rule['priceRule'] = array_reverse($rule['priceRule'], true);
            return array_reverse($rule, true);
        }, array_reverse($rules));
        self::assertSame(['id' => self::FEED], $f['config']->save('feed', ['id' => self::FEED, 'accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => ['rules' => $reordered]], Context::createDefaultContext($source)));
    }

    public function testAuthorizedFieldPermissionStillRequiresRealEntitlement(): void
    {
        $f = $this->fixture();
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.feeds', 'stpi_bazaraki.prices', 'stpi_bazaraki.templates']);
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects('entitlement_required', fn () => $f['config']->save('feed', ['accountId' => self::ACCOUNT, 'name' => 'Feed', 'salesChannelId' => self::CATEGORY, 'languageId' => self::PRODUCT, 'settings' => ['priceRule' => ['fixed' => '1']]], Context::createDefaultContext($source)));
    }

    public function testPremiumPurchaseDoesNotPermitInvalidDecimalOverride(): void
    {
        $f = $this->fixture(new MutablePurchases(['professional']));
        $f['db']->expects(self::never())->method('transactional');
        $this->rejects('invalid_price', fn () => $f['config']->save('override', ['feedId' => self::FEED, 'productId' => self::PRODUCT, 'settings' => ['price' => '1e6']], Context::createDefaultContext()));
    }

    public function testExistingNativeMappingWithoutSettingsCanBeUpdated(): void
    {
        $f = $this->fixture();
        $source = new \Shopware\Core\Framework\Api\Context\AdminApiSource(self::PRODUCT);
        $source->setPermissions(['stpi_bazaraki.mapping']);
        $f['db']->expects(self::once())->method('transactional')->willReturnCallback(static fn (callable $run) => $run());
        $data = ['id' => str_repeat('2', 32), 'feedId' => self::FEED, 'shopwareCategoryId' => self::CATEGORY, 'bazarakiCategory' => '263', 'attributes' => ['condition' => ['source' => 'static', 'value' => '1']]];
        $f['mappingRepository']->expects(self::once())->method('upsert')->with([$data], self::isInstanceOf(Context::class));
        self::assertSame(['id' => $data['id']], $f['config']->save('mapping', $data, Context::createDefaultContext($source)));
    }

    public function testSecondAccountQuotaIsCheckedInsideTransactionBeforeSystemWrite(): void
    {
        $f = $this->fixture();
        $f['db']->expects(self::once())->method('transactional')->willReturnCallback(static fn (callable $run) => $run());
        $f['db']->expects(self::once())->method('fetchOne')->with(self::stringContains('FOR UPDATE'));
        $f['accountRepository']->method('searchIds')->willReturn(IdSearchResult::fromIds([self::ACCOUNT], new Criteria(), Context::createDefaultContext()));
        $f['accountRepository']->expects(self::never())->method('upsert');
        $this->rejects('entitlement_required', fn () => $f['config']->save('account', ['name' => 'Second account', 'settings' => []], Context::createDefaultContext()));
    }

    private function rejects(string $expected, callable $run): void
    {
        try {
            $run();
            self::fail('Expected '.$expected);
        } catch (IntegrationException $error) {
            self::assertSame($expected, $error->errorCode);
        }
    }

    /** @return array<string,mixed> */
    private function fixture(?MutablePurchases $purchases = null): array
    {
        $db = $this->createMock(Connection::class);
        $feed = new FeedEntity();
        $feed->setId(self::FEED);
        $feed->setAccountId(self::ACCOUNT);
        $account = new AccountEntity();
        $account->setId(self::ACCOUNT);
        $location = new LocationEntity();
        $location->setId(str_repeat('1', 32));
        $location->setAccountId(self::ACCOUNT);
        $mapping = new MappingEntity();
        $mapping->setId(str_repeat('2', 32));
        $mapping->setFeedId(self::FEED);
        $mapping->setShopwareCategoryId(self::CATEGORY);
        $mapping->setBazarakiCategory('263');
        $mapping->setAttributes(['condition' => ['source' => 'static', 'value' => '2']]);
        $repos = [];
        foreach (['feed' => $feed, 'account' => $account, 'location' => $location, 'mapping' => $mapping] as $name => $entity) {
            $repos[$name] = $this->createMock(EntityRepository::class);
            $repos[$name]->method('search')->willReturn(new EntitySearchResult($entity->getApiAlias(), 1, new EntityCollection([$entity]), null, new Criteria(), Context::createDefaultContext()));
        }
        $guard = new FeatureAccessGuard(new EntitlementService($purchases ?? new MutablePurchases([]), new FeatureDependencyResolver()));
        return ['config' => new ConfigurationService($repos, $db, $guard, Taxonomy::bundled(), new FeedToken()), 'db' => $db, 'feed' => $feed, 'location' => $location, 'accountRepository' => $repos['account'], 'feedRepository' => $repos['feed'], 'mappingRepository' => $repos['mapping']];
    }
}
