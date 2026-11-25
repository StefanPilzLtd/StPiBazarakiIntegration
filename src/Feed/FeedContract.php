<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class FeedContract
{
    private const PROFILE_KEYS = ['version', 'source', 'root', 'item', 'fields', 'imagesContainer', 'image', 'attributesContainer'];
    private const REQUIRED_FIELDS = ['externalId', 'category', 'title', 'description', 'price', 'district'];
    private const ALLOWED_FIELDS = [...self::REQUIRED_FIELDS, 'currency'];

    /**
     * @param array<string,string> $fields */
    public function __construct(public string $version, public string $source, public ?string $root, public ?string $item, public array $fields, public ?string $imagesContainer = null, public ?string $image = null, public string $attributesContainer = 'attrs', public string $provenance = 'application_contract', public bool $confirmed = true)
    {
    }
    public static function bundled(): self
    {
        // Public XML guide confirms attrs and district, but not the complete envelope.
        // No guessed root/item/id/price tags may be exposed as a Bazaraki feed.
        return new self('2026-11-24-incomplete', 'https://www.bazaraki.com/business-xml-guide/', null, null, ['district' => 'district'], provenance: 'public_documentation_incomplete', confirmed: false);
    }

    /**
     * A source URL is a merchant reference, never proof of operator approval.
     * Nothing in this method downloads a document or contacts Bazaraki.
     *
     * @param array<string,mixed> $settings
     */
    public static function fromSettings(array $settings): self
    {
        if (!array_key_exists('xmlContract', $settings) || $settings['xmlContract'] === null) {
            return self::bundled();
        }
        if (!is_array($settings['xmlContract'])) {
            throw new IntegrationException('invalid_xml_contract');
        }
        $profile = self::validateProfile($settings['xmlContract']);
        $hash = $settings['xmlContractConfirmedHash'] ?? null;
        $confirmed = ($settings['xmlContractConfirmed'] ?? false) === true
            && is_string($hash) && hash_equals($profile->fingerprint(), $hash);
        return new self($profile->version, $profile->source, $profile->root, $profile->item, $profile->fields, $profile->imagesContainer, $profile->image, $profile->attributesContainer, 'merchant_provided', $confirmed);
    }

    /** Validate a bounded merchant profile before storing its confirmation hash.
     * @param array<mixed> $profile
     */
    public static function validateProfile(array $profile): self
    {
        if (array_is_list($profile) || array_diff(array_keys($profile), self::PROFILE_KEYS) !== []) {
            throw new IntegrationException('invalid_xml_contract');
        }
        try {
            $encoded = json_encode($profile, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new IntegrationException('invalid_xml_contract');
        }
        if (strlen($encoded) > 8192) {
            throw new IntegrationException('invalid_xml_contract');
        }
        foreach (['version', 'source', 'root', 'item', 'imagesContainer', 'image'] as $key) {
            if (!is_string($profile[$key] ?? null) || trim($profile[$key]) === '') {
                throw new IntegrationException('invalid_xml_contract');
            }
        }
        if (strlen($profile['version']) > 100 || preg_match('/[\x00-\x1F\x7F]/', $profile['version'])
            || strlen($profile['source']) > 512 || preg_match('/[\x00-\x20\x7F]/', $profile['source'])) {
            throw new IntegrationException('invalid_xml_contract');
        }
        $source = parse_url($profile['source']);
        if ($source === false || isset($source['user']) || isset($source['pass'])
            || !in_array($source['scheme'] ?? '', ['https', 'http', 'urn'], true)
            || (in_array($source['scheme'], ['https', 'http'], true) && empty($source['host']))) {
            throw new IntegrationException('invalid_xml_contract');
        }
        $fields = $profile['fields'] ?? null;
        if (!is_array($fields) || array_is_list($fields) || array_diff(array_keys($fields), self::ALLOWED_FIELDS) !== []
            || array_diff(self::REQUIRED_FIELDS, array_keys($fields)) !== []) {
            throw new IntegrationException('invalid_xml_contract');
        }
        foreach ($fields as $tag) {
            if (!is_string($tag)) {
                throw new IntegrationException('invalid_xml_contract');
            }
        }
        $attributes = $profile['attributesContainer'] ?? 'attrs';
        if (!is_string($attributes)) {
            throw new IntegrationException('invalid_xml_contract');
        }
        $contract = new self($profile['version'], $profile['source'], $profile['root'], $profile['item'], $fields, $profile['imagesContainer'], $profile['image'], $attributes, 'merchant_provided', true);
        $contract->requireComplete();
        $siblings = [...array_values($fields), $attributes, $profile['imagesContainer']];
        if (count($siblings) !== count(array_unique($siblings))) {
            throw new IntegrationException('invalid_xml_contract');
        }
        return new self($contract->version, $contract->source, $contract->root, $contract->item, $contract->fields, $contract->imagesContainer, $contract->image, $contract->attributesContainer, 'merchant_provided', false);
    }

    /** @return array<string,mixed> */
    public function profile(): array
    {
        return ['version' => $this->version, 'source' => $this->source, 'root' => $this->root, 'item' => $this->item,
            'fields' => $this->fields, 'imagesContainer' => $this->imagesContainer, 'image' => $this->image, 'attributesContainer' => $this->attributesContainer];
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->profile(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function isComplete(): bool
    {
        try {
            $this->requireComplete();
            return true;
        } catch (IntegrationException) {
            return false;
        }
    }

    /** @return array<string,mixed> */
    public function describe(): array
    {
        return ['complete' => $this->isComplete(), 'version' => $this->version, 'source' => $this->source,
            'provenance' => $this->provenance, 'confirmed' => $this->confirmed, 'operatorVerified' => false, 'fingerprint' => $this->fingerprint()];
    }
    public function requireComplete(): void
    {
        if ($this->root === null || $this->item === null || $this->source === '' || $this->imagesContainer === null || $this->image === null) {
            throw new IntegrationException('official_xml_contract_missing', 503);
        }
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($this->fields[$field])) {
                throw new IntegrationException('official_xml_contract_missing', 503);
            }
        }
        foreach ([$this->root, $this->item, $this->imagesContainer, $this->image, $this->attributesContainer, ...array_values($this->fields)] as $tag) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,63}$/D', $tag)) {
                throw new IntegrationException('invalid_xml_contract');
            }
        }
        if (!$this->confirmed) {
            throw new IntegrationException('xml_contract_confirmation_required', 409);
        }
    }
}
