<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Listings;

use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Security\PublicUrl;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

final readonly class ListingValidator
{
    public function __construct(private Taxonomy $taxonomy)
    {
    }
    /**
     * @param array<string,mixed> $listing
     *
     * @return list<string> */
    public function validate(array $listing): array
    {
        $errors = [];
        foreach (['externalId','category','title','description','price','district'] as $key) {
            if (!isset($listing[$key]) || trim((string) $listing[$key]) === '') {
                $errors[] = 'missing_field:' . $key;
            }
        }
        foreach (['title','description'] as $key) {
            $text = (string) ($listing[$key] ?? '');
            if (!mb_check_encoding($text, 'UTF-8') || preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $text)) {
                $errors[] = 'invalid_encoding:' . $key;
            }
            if ($text !== strip_tags($text)) {
                $errors[] = 'html_not_allowed:' . $key;
            }
            if (preg_match('~(?:https?://|www\.|[\p{L}\d-]+\.(?:com|net|org|cy|gr|eu|io|ltd)\b|[\w.+-]+@[\w.-]+\.[a-z]{2,})~iu', $text)) {
                $errors[] = 'contact_or_link:' . $key;
            }
            if (preg_match('/(?:\+\d[\d ()-]{7,}\d|\b(?:2[2-6]|9[4-9])\d{6}\b)/u', $text)) {
                $errors[] = 'contact_or_link:' . $key;
            }
            // Conservative local limits, not claimed as confirmed platform limits.
            if (mb_strlen($text) > ($key === 'title' ? 70 : 10000)) {
                $errors[] = 'text_too_long:' . $key;
            }
        }
        foreach ($this->taxonomy->all()['titleStopWords'] as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/iu', (string) ($listing['title'] ?? ''))) {
                $errors[] = 'title_stop_word';
                break;
            }
        }
        if (mb_stripos((string) ($listing['description'] ?? ''), 'bazaraki') !== false) {
            $errors[] = 'platform_name_in_description';
        }
        $price = (string) ($listing['price'] ?? '');
        if (!is_numeric($price) || !preg_match('/^\d{1,10}\.\d{2}$/D', $price) || bccomp($price, '0', 2) <= 0) {
            $errors[] = 'invalid_price';
        }
        if (($listing['currency'] ?? 'EUR') !== 'EUR') {
            $errors[] = 'unsupported_currency';
        }
        if (!$this->taxonomy->district((string) ($listing['district'] ?? ''))) {
            $errors[] = 'invalid_district';
        }
        try {
            $errors = [...$errors, ...$this->taxonomy->validate((string) ($listing['category'] ?? ''), $listing['attributes'] ?? [])];
        } catch (IntegrationException) {
            $errors[] = 'unsupported_category';
        }
        if (empty($listing['images'])) {
            $errors[] = 'missing_images';
        }
        foreach ($listing['images'] ?? [] as $image) {
            if (!is_string($image) || !PublicUrl::valid($image)) {
                $errors[] = 'invalid_image_url';
            }
        }
        return array_values(array_unique($errors));
    }
}
