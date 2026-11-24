<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class FeedContract
{
    /**
     * @param array<string,string> $fields */
    public function __construct(public string $version, public string $source, public ?string $root, public ?string $item, public array $fields, public ?string $imagesContainer = null, public ?string $image = null)
    {
    }
    public static function bundled(): self
    {
        // Public XML guide confirms attrs and district, but not the complete envelope.
        // No guessed root/item/id/price tags may be exposed as a Bazaraki feed.
        return new self('2026-11-24-incomplete', 'https://www.bazaraki.com/business-xml-guide/', null, null, ['district' => 'district']);
    }
    public function requireComplete(): void
    {
        if ($this->root === null || $this->item === null || $this->source === '' || $this->imagesContainer === null || $this->image === null) {
            throw new IntegrationException('official_xml_contract_missing', 503);
        }
        foreach (['externalId','category','title','description','price','district'] as $field) {
            if (!isset($this->fields[$field])) {
                throw new IntegrationException('official_xml_contract_missing', 503);
            }
        }
        foreach ([$this->root, $this->item, $this->imagesContainer, $this->image, ...array_values($this->fields)] as $tag) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/D', $tag)) {
                throw new IntegrationException('invalid_xml_contract');
            }
        }
    }
}
