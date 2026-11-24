<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class FeedEntity extends Entity
{
    use EntityIdTrait;
    protected string $accountId = '';
    protected string $name = '';
    protected string $salesChannelId = '';
    protected string $languageId = '';
    protected ?string $productStreamId = null;
    protected bool $enabled = false;
    /** @var array<string,mixed> */
    protected array $settings = [];
    protected ?string $tokenHash = null;
    public function getAccountId(): string
    {
        return $this->accountId;
    }
    public function setAccountId(string $value): void
    {
        $this->accountId = $value;
    }
    public function getName(): string
    {
        return $this->name;
    }
    public function setName(string $value): void
    {
        $this->name = $value;
    }
    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }
    public function setSalesChannelId(string $value): void
    {
        $this->salesChannelId = $value;
    }
    public function getLanguageId(): string
    {
        return $this->languageId;
    }
    public function setLanguageId(string $value): void
    {
        $this->languageId = $value;
    }
    public function getProductStreamId(): ?string
    {
        return $this->productStreamId;
    }
    public function setProductStreamId(?string $value): void
    {
        $this->productStreamId = $value;
    }
    public function getEnabled(): bool
    {
        return $this->enabled;
    }
    public function setEnabled(bool $value): void
    {
        $this->enabled = $value;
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
    public function getTokenHash(): ?string
    {
        return $this->tokenHash;
    }
    public function setTokenHash(?string $value): void
    {
        $this->tokenHash = $value;
    }
}
