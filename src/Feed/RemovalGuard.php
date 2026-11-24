<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use StPiBazarakiIntegration\Core\IntegrationException;

final class RemovalGuard
{
    /**
     * @param list<string> $previous
     * @param list<string> $current
     *
     * @return list<string> */
    public function removed(array $previous, array $current, int $maximumPercent = 10): array
    {
        if ($maximumPercent < 0 || $maximumPercent > 50) {
            throw new IntegrationException('invalid_removal_limit');
        }
        if ($current === [] || count($current) !== count(array_unique($current))) {
            throw new IntegrationException('empty_or_duplicate_feed');
        }
        $removed = array_values(array_diff($previous, $current));
        if ($previous !== [] && count($removed) * 100 > count($previous) * $maximumPercent) {
            throw new IntegrationException('removal_threshold_exceeded', 409);
        }
        return $removed;
    }
}
