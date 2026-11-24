<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Availability;

final class AvailabilityPolicy
{
    public function exportable(bool $active, int $stock, int $minimumPurchase, int $buffer = 0): bool
    {
        // Conservative physical-stock policy until to-order semantics are confirmed.
        return $active && $minimumPurchase > 0 && $buffer >= 0 && $stock - $buffer >= $minimumPurchase;
    }
}
