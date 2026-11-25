<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Optimization;

use Shopware\Core\Framework\Uuid\Uuid;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Pricing\PriceStrategy;

/** Bounded, field-wise selection. Prices are never compounded across scopes. */
final class ListingRules
{
    public const MAX_RULES = 200;
    private const ACTIONS = ['priceRule', 'titleTemplate', 'descriptionTemplate'];

    /** @param mixed $rules */
    public static function validate(mixed $rules): void
    {
        if (!is_array($rules) || !array_is_list($rules) || count($rules) > self::MAX_RULES) {
            throw new IntegrationException('invalid_listing_rules');
        }
        $ids = [];
        foreach ($rules as $rule) {
            if (!is_array($rule) || array_diff(array_keys($rule), ['id', 'priority', 'categoryId', 'locationId', ...self::ACTIONS]) !== [] || !is_string($rule['id'] ?? null) || !Uuid::isValid($rule['id']) || isset($ids[strtolower($rule['id'])]) || !is_int($rule['priority'] ?? null) || $rule['priority'] < -1000 || $rule['priority'] > 1000) {
                throw new IntegrationException('invalid_listing_rules');
            }
            $ids[strtolower($rule['id'])] = true;
            if (!isset($rule['categoryId']) && !isset($rule['locationId'])) {
                throw new IntegrationException('invalid_listing_rules');
            }
            foreach (['categoryId', 'locationId'] as $key) {
                if (array_key_exists($key, $rule) && (!is_string($rule[$key]) || !Uuid::isValid($rule[$key]) || strtolower($rule[$key]) !== $rule[$key])) {
                    throw new IntegrationException('invalid_listing_rules');
                }
            }
            $actions = 0;
            foreach (self::ACTIONS as $key) {
                if (!array_key_exists($key, $rule)) {
                    continue;
                }
                ++$actions;
                if ($key === 'priceRule') {
                    if (!is_array($rule[$key]) || $rule[$key] === []) {
                        throw new IntegrationException('invalid_price_rule');
                    }
                    PriceStrategy::validate($rule[$key]);
                } else {
                    TextTemplate::validate($rule[$key]);
                    if ($rule[$key] === '') {
                        throw new IntegrationException('invalid_template');
                    }
                }
            }
            if ($actions === 0) {
                throw new IntegrationException('invalid_listing_rules');
            }
        }
    }

    /** @param array<string,mixed> $settings
     * @param list<string> $categoryIds
     * @param list<string> $ignoredActions
     *
     * @return array<string,mixed> */
    public static function resolve(array $settings, array $categoryIds, ?string $locationId, array $ignoredActions = []): array
    {
        $resolved = array_intersect_key($settings, array_flip(self::ACTIONS));
        $rules = $settings['rules'] ?? [];
        self::validate($rules);
        $candidates = [];
        foreach ($rules as $rule) {
            if (isset($rule['categoryId']) && !in_array($rule['categoryId'], $categoryIds, true) || isset($rule['locationId']) && $rule['locationId'] !== $locationId) {
                continue;
            }
            $specificity = (isset($rule['categoryId']) ? 2 : 0) + (isset($rule['locationId']) ? 1 : 0);
            foreach (self::ACTIONS as $key) {
                if (array_key_exists($key, $rule) && !in_array($key, $ignoredActions, true)) {
                    $candidates[$key][] = ['specificity' => $specificity, 'priority' => $rule['priority'], 'value' => $rule[$key]];
                }
            }
        }
        foreach ($candidates as $key => $values) {
            usort($values, static fn (array $a, array $b): int => [$b['specificity'], $b['priority']] <=> [$a['specificity'], $a['priority']]);
            $winner = $values[0];
            foreach ($values as $candidate) {
                if ($candidate['specificity'] !== $winner['specificity'] || $candidate['priority'] !== $winner['priority']) {
                    break;
                }
                $candidateValue = $candidate['value'];
                $winnerValue = $winner['value'];
                if (is_array($candidateValue) && is_array($winnerValue)) {
                    ksort($candidateValue);
                    ksort($winnerValue);
                }
                if ($candidateValue !== $winnerValue) {
                    throw new IntegrationException('ambiguous_listing_rule');
                }
            }
            $resolved[$key] = $winner['value'];
        }
        return $resolved;
    }
}
