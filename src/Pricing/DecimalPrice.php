<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Pricing;

use StPiBazarakiIntegration\Core\IntegrationException;

final class DecimalPrice
{
    /** @return numeric-string */
    public static function checked(string $value): string
    {
        if (!is_numeric($value) || !preg_match('/^\d{1,10}(\.\d{1,6})?$/D', $value)) {
            throw new IntegrationException('invalid_price');
        }
        return $value;
    }
    /** @return numeric-string */
    public static function round(string $value, int $stepCents = 1): string
    {
        if (!is_numeric($value) || !preg_match('/^\d{1,10}(\.\d{1,12})?$/D', $value)) {
            throw new IntegrationException('invalid_price');
        }
        if ($stepCents < 1 || $stepCents > 10000) {
            throw new IntegrationException('invalid_rounding');
        }
        $units = bcdiv(bcmul($value, '100', 12), (string) $stepCents, 12);
        $rounded = bcmul(bcdiv(bcadd($units, '0.5', 12), '1', 0), (string) $stepCents, 0);
        return bcdiv($rounded, '100', 2);
    }
    /** @return numeric-string */
    public static function gross(string $net, string $taxRate): string
    {
        $net = self::checked($net);
        $taxRate = self::checked($taxRate);
        return self::round(bcmul($net, bcadd('1', bcdiv($taxRate, '100', 8), 8), 8));
    }
}
