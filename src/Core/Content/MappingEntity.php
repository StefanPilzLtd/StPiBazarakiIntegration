<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class MappingEntity extends Entity
{
    use EntityIdTrait;
    protected string $feedId = '';
    protected string $shopwareCategoryId = '';
    protected string $bazarakiCategory = '';
    /** @var array<string,mixed> */
    protected array $attributes = [];
    public function getFeedId(): string
    {
        return $this->feedId;
    }
    public function setFeedId(string $value): void
    {
        $this->feedId = $value;
    }
    public function getShopwareCategoryId(): string
    {
        return $this->shopwareCategoryId;
    }
    public function setShopwareCategoryId(string $value): void
    {
        $this->shopwareCategoryId = $value;
    }
    public function getBazarakiCategory(): string
    {
        return $this->bazarakiCategory;
    }
    public function setBazarakiCategory(string $value): void
    {
        $this->bazarakiCategory = $value;
    }
    /**
     * @return array<string,mixed> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }
    /**
     * @param array<string,mixed> $value */
    public function setAttributes(array $value): void
    {
        $this->attributes = $value;
    }
}
