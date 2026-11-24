<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{Entity,EntityIdTrait};

final class BuildEntity extends Entity
{
    use EntityIdTrait;
    protected string $feedId = '';
    protected string $state = '';
    /** @var array<string,mixed> */
    protected array $report = [];
    public function getFeedId(): string
    {
        return $this->feedId;
    }
    public function setFeedId(string $value): void
    {
        $this->feedId = $value;
    }
    public function getState(): string
    {
        return $this->state;
    }
    public function setState(string $value): void
    {
        $this->state = $value;
    }
    /**
     * @return array<string,mixed> */
    public function getReport(): array
    {
        return $this->report;
    }
    /**
     * @param array<string,mixed> $value */
    public function setReport(array $value): void
    {
        $this->report = $value;
    }
}
