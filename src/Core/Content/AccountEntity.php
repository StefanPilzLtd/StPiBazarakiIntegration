<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class AccountEntity extends Entity
{
    use EntityIdTrait;
    protected string $name = '';
    /** @var array<string,mixed> */
    protected array $settings = [];
    public function getName(): string
    {
        return $this->name;
    }
    public function setName(string $value): void
    {
        $this->name = $value;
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
