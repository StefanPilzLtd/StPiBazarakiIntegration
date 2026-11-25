<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Optimization\ListingRules;

final class ListingRulesTest extends TestCase
{
    private const CATEGORY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const LOCATION = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testScopeOutranksPriorityAndPriceIsSelectedOnceWithoutCompounding(): void
    {
        $rules = [
            $this->rule('1', ['locationId' => self::LOCATION], ['priceRule' => ['fixed' => '1.00']], 1000),
            $this->rule('2', ['categoryId' => self::CATEGORY], ['priceRule' => ['percent' => '10']], -1000),
            $this->rule('3', ['categoryId' => self::CATEGORY, 'locationId' => self::LOCATION], ['priceRule' => ['fixed' => '7.50']], -1000),
        ];
        $settings = ['priceRule' => ['fixed' => '50.00'], 'rules' => $rules];
        self::assertSame(['fixed' => '7.50'], ListingRules::resolve($settings, [self::CATEGORY], self::LOCATION)['priceRule']);
        $settings['rules'] = array_reverse($rules);
        self::assertSame(['fixed' => '7.50'], ListingRules::resolve($settings, [self::CATEGORY], self::LOCATION)['priceRule'], 'DAL/config order must not change the merchant price');
        self::assertSame(['percent' => '10'], ListingRules::resolve($settings, [self::CATEGORY], null)['priceRule']);
        self::assertSame(['fixed' => '1.00'], ListingRules::resolve($settings, [], self::LOCATION)['priceRule']);
        self::assertSame(['fixed' => '50.00'], ListingRules::resolve($settings, [], null)['priceRule']);
    }

    public function testActionsResolveIndependentlyAndEqualIdenticalValuesAreSafe(): void
    {
        $settings = ['titleTemplate' => '{{ name }}', 'descriptionTemplate' => '{{ description }}', 'rules' => [
            $this->rule('1', ['categoryId' => self::CATEGORY], ['titleTemplate' => 'Category {{ name }}']),
            $this->rule('2', ['locationId' => self::LOCATION], ['descriptionTemplate' => 'Location {{ description }}']),
            $this->rule('3', ['categoryId' => self::CATEGORY], ['titleTemplate' => 'Category {{ name }}']),
            $this->rule('4', ['categoryId' => self::CATEGORY], ['titleTemplate' => 'Preferred {{ name }}'], 1),
        ]];
        $actions = ListingRules::resolve($settings, [self::CATEGORY], self::LOCATION);
        self::assertSame('Preferred {{ name }}', $actions['titleTemplate']);
        self::assertSame('Location {{ description }}', $actions['descriptionTemplate']);
        unset($settings['rules'][3]);
        self::assertSame('Category {{ name }}', ListingRules::resolve($settings, [self::CATEGORY], self::LOCATION)['titleTemplate']);
    }

    public function testAmbiguousCategoriesFailClosedRatherThanSelectArbitraryId(): void
    {
        $settings = ['rules' => [
            $this->rule('1', ['categoryId' => self::CATEGORY], ['priceRule' => ['fixed' => '1']]),
            $this->rule('2', ['categoryId' => self::CATEGORY], ['priceRule' => ['fixed' => '2']]),
        ]];
        $this->expectExceptionMessage('ambiguous_listing_rule');
        ListingRules::resolve($settings, [self::CATEGORY], null);
    }

    public function testDifferentNumericTextTemplatesAreNotTreatedAsIdenticalPrices(): void
    {
        $settings = ['rules' => [
            $this->rule('1', ['categoryId' => self::CATEGORY], ['titleTemplate' => '01']),
            $this->rule('2', ['categoryId' => self::CATEGORY], ['titleTemplate' => '1']),
        ]];
        $this->expectExceptionMessage('ambiguous_listing_rule');
        ListingRules::resolve($settings, [self::CATEGORY], null);
    }

    public function testExplicitProductValueResolvesAmbiguityOnlyForItsOwnField(): void
    {
        $settings = ['rules' => [
            $this->rule('1', ['categoryId' => self::CATEGORY], ['priceRule' => ['fixed' => '1']]),
            $this->rule('2', ['categoryId' => self::CATEGORY], ['priceRule' => ['fixed' => '2']]),
        ]];
        self::assertSame([], ListingRules::resolve($settings, [self::CATEGORY], null, ['priceRule']));
    }

    /** @return iterable<string,array{mixed,string}> */
    public static function invalidRules(): iterable
    {
        $valid = ['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => self::CATEGORY, 'priceRule' => ['fixed' => '1.00']];
        yield 'not list' => [['id' => $valid], 'invalid_listing_rules'];
        yield 'non array' => ['invalid', 'invalid_listing_rules'];
        yield 'limit' => [array_fill(0, 201, $valid), 'invalid_listing_rules'];
        yield 'duplicate ids' => [[$valid, $valid], 'invalid_listing_rules'];
        yield 'unknown field' => [[array_replace($valid, ['eval' => '1'])], 'invalid_listing_rules'];
        yield 'missing scope' => [[array_diff_key($valid, ['categoryId' => true])], 'invalid_listing_rules'];
        yield 'invalid category' => [[array_replace($valid, ['categoryId' => 'no'])], 'invalid_listing_rules'];
        yield 'null scope' => [[array_replace($valid, ['locationId' => null])], 'invalid_listing_rules'];
        yield 'priority type' => [[array_replace($valid, ['priority' => '1'])], 'invalid_listing_rules'];
        yield 'priority limit' => [[array_replace($valid, ['priority' => 1001])], 'invalid_listing_rules'];
        yield 'missing action' => [[array_diff_key($valid, ['priceRule' => true])], 'invalid_listing_rules'];
        yield 'empty price' => [[array_replace($valid, ['priceRule' => []])], 'invalid_price_rule'];
        yield 'unknown price field' => [[array_replace($valid, ['priceRule' => ['execute' => '1']])], 'invalid_price_rule'];
        yield 'scientific notation' => [[array_replace($valid, ['priceRule' => ['fixed' => '1e4']])], 'invalid_price'];
        yield 'invalid percentage' => [[array_replace($valid, ['priceRule' => ['percent' => '-100']])], 'invalid_price_rule'];
        yield 'invalid margin' => [[array_replace($valid, ['priceRule' => ['cost' => '10', 'marginPercent' => '100']])], 'invalid_margin'];
        yield 'missing margin pair' => [[array_replace($valid, ['priceRule' => ['cost' => '10']])], 'invalid_margin'];
        yield 'reversed bounds' => [[array_replace($valid, ['priceRule' => ['minimum' => '20', 'maximum' => '10']])], 'invalid_price_rule'];
        yield 'rounding zero' => [[array_replace($valid, ['priceRule' => ['stepCents' => 0]])], 'invalid_rounding'];
        yield 'template type' => [[array_replace($valid, ['titleTemplate' => []])], 'invalid_template'];
        yield 'empty template' => [[array_replace($valid, ['titleTemplate' => ''])], 'invalid_template'];
        yield 'unknown template variable' => [[array_replace($valid, ['titleTemplate' => '{{ password }}'])], 'invalid_template'];
        yield 'malformed template' => [[array_replace($valid, ['descriptionTemplate' => '{{ name'])], 'invalid_template'];
    }

    #[DataProvider('invalidRules')]
    public function testInvalidRulesNeverResolve(mixed $rules, string $code): void
    {
        try {
            ListingRules::resolve(['rules' => $rules], [self::CATEGORY], self::LOCATION);
            self::fail('Invalid rules accepted');
        } catch (IntegrationException $error) {
            self::assertSame($code, $error->errorCode);
        }
    }

    /** @param array<string,string> $scope
     * @param array<string,mixed> $actions
     *
     * @return array<string,mixed> */
    private function rule(string $id, array $scope, array $actions, int $priority = 0): array
    {
        return ['id' => str_repeat($id, 32), 'priority' => $priority, ...$scope, ...$actions];
    }
}
