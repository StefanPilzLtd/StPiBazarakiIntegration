<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Listings;

use StPiBazarakiIntegration\Core\IntegrationException;

final class ListingIdentity
{
    public static function externalId(string $accountId, string $physicalItemId): string
    {
        if ($accountId === '' || $physicalItemId === '') {
            throw new IntegrationException('invalid_identity');
        }
        return 'sw-' . substr(hash('sha256', $accountId . ':' . $physicalItemId), 0, 32);
    }
    public static function fingerprint(string $physicalItemId, string $condition, string $title): string
    {
        // Location/feed are deliberately excluded: moving an item cannot justify a second ad.
        return hash('sha256', $physicalItemId . '|' . $condition . '|' . mb_strtolower(trim($title)));
    }
    public static function catalogKey(?string $ean, ?string $manufacturerId, ?string $manufacturerNumber, string $title): string
    {
        $ean = trim($ean ?? '');
        $manufacturer = mb_strtolower(trim($manufacturerId ?? ''));
        $number = mb_strtolower(trim($manufacturerNumber ?? ''));
        $title = mb_strtolower(preg_replace('/\s+/u', ' ', trim($title)) ?? $title);
        if ($ean !== '') {
            return 'ean:'.$ean;
        }
        if ($manufacturer !== '' && $number !== '') {
            return 'mpn:'.$manufacturer.':'.$number;
        }
        // A manufacturer alone identifies many different products. Include model/title when no scoped MPN exists.
        return 'title:'.$manufacturer.':'.$number.':'.$title;
    }
    /** @param list<string> $images */
    public static function contentFingerprint(string $catalogIdentity, string $condition, array $images): string
    {
        // New identical catalogue goods form one advertisement. Used physical pieces additionally
        // require their actual distinct photography, rather than cloned stock images.
        $imageIdentity = $condition === '1' ? implode('|', $images) : '';
        return hash('sha256', mb_strtolower(trim($catalogIdentity)) . '|' . $condition . '|' . $imageIdentity);
    }
}
