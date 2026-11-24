<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class ListingOverrideEntity extends Entity
{
    use EntityIdTrait;
    protected string $feedId = '';
    protected string $productId = '';
    /** @var array<string,mixed> */
    protected array $settings = [];
    public function getFeedId(): string
    {
        return $this->feedId;
    }
    public function setFeedId(string $value): void
    {
        $this->feedId = $value;
    }
    public function getProductId(): string
    {
        return $this->productId;
    }
    public function setProductId(string $value): void
    {
        $this->productId = $value;
    }
    /**
     * @return array<string,mixed> */
    public function getSettings(): array
    {
        return $this->settings;
    }
    /**
     * @param array<string,mixed> $value */
    public function setSettings(array $value): void
    {
        $this->settings = $value;
    }
}
