<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class LocationEntity extends Entity
{
    use EntityIdTrait;
    protected string $accountId = '';
    protected string $name = '';
    protected string $district = '';
    /** @var array<string,mixed> */
    protected array $settings = [];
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
    public function getDistrict(): string
    {
        return $this->district;
    }
    public function setDistrict(string $value): void
    {
        $this->district = $value;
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
