<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Pricing;

use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature, FeatureAccessGuard};

final readonly class PriceStrategy
{
    public function __construct(private FeatureAccessGuard $guard)
    {
    }
    /**
     * @param array<string,mixed> $rule */
    public function calculate(string $base, array $rule): string
    {
        $this->guard->require(Feature::AdvancedPricing);
        $base = DecimalPrice::checked($base);
        self::validate($rule);
        $minimum = null;
        $fixed = DecimalPrice::checked((string) ($rule['fixed'] ?? '0'));
        $percent = (string) ($rule['percent'] ?? '0');
        if (!is_numeric($percent) || !preg_match('/^-?\d{1,4}(\.\d{1,4})?$/D', $percent) || bccomp($percent, '-100', 4) <= 0) {
            throw new IntegrationException('invalid_price_rule');
        }
        $result = bcadd(bcmul($base, bcadd('1', bcdiv($percent, '100', 8), 8), 8), $fixed, 8);
        if (isset($rule['cost'], $rule['marginPercent'])) {
            $cost = DecimalPrice::checked((string) $rule['cost']);
            $margin = DecimalPrice::checked((string) $rule['marginPercent']);
            if (bccomp($margin, '100', 6) >= 0) {
                throw new IntegrationException('invalid_margin');
            }
            $minimum = bcdiv($cost, bcsub('1', bcdiv($margin, '100', 8), 8), 8);
            if (bccomp($result, $minimum, 8) < 0) {
                $result = $minimum;
            }
        }
        $result = DecimalPrice::round($result, (int) ($rule['stepCents'] ?? 1));
        if ($minimum !== null && bccomp($result, $minimum, 8) < 0) {
            $result = DecimalPrice::round(bcadd($result, bcdiv((string) ($rule['stepCents'] ?? 1), '100', 2), 8), (int) ($rule['stepCents'] ?? 1));
        }
        foreach (['minimum' => -1, 'maximum' => 1] as $key => $comparison) {
            if (isset($rule[$key]) && bccomp($result, DecimalPrice::checked((string) $rule[$key]), 6) === $comparison) {
                throw new IntegrationException('price_out_of_bounds');
            }
        }
        if (bccomp($result, '0', 2) <= 0) {
            throw new IntegrationException('invalid_price');
        }
        return $result;
    }
    /** Validate persisted rules before any configuration write, without licensing side effects.
     * @param array<string,mixed> $rule */
    public static function validate(array $rule): void
    {
        if (array_diff(array_keys($rule), ['fixed','percent','cost','marginPercent','stepCents','minimum','maximum']) !== []) {
            throw new IntegrationException('invalid_price_rule');
        }
        foreach ($rule as $key => $value) {
            if ($key !== 'stepCents' && !is_string($value)) {
                throw new IntegrationException('invalid_price_rule');
            }
        }
        if (isset($rule['stepCents']) && !is_int($rule['stepCents'])) {
            throw new IntegrationException('invalid_rounding');
        }
        if (isset($rule['cost']) !== isset($rule['marginPercent'])) {
            throw new IntegrationException('invalid_margin');
        }
        foreach (['fixed', 'cost', 'marginPercent', 'minimum', 'maximum'] as $key) {
            if (isset($rule[$key])) {
                DecimalPrice::checked($rule[$key]);
            }
        }
        if (isset($rule['marginPercent']) && bccomp($rule['marginPercent'], '100', 6) >= 0) {
            throw new IntegrationException('invalid_margin');
        }
        $percent = $rule['percent'] ?? '0';
        if (!preg_match('/^-?\d{1,4}(\.\d{1,4})?$/D', $percent) || bccomp($percent, '-100', 4) <= 0) {
            throw new IntegrationException('invalid_price_rule');
        }
        DecimalPrice::round('1', $rule['stepCents'] ?? 1);
        if (isset($rule['minimum'], $rule['maximum']) && bccomp($rule['minimum'], $rule['maximum'], 6) > 0) {
            throw new IntegrationException('invalid_price_rule');
        }
    }
}
