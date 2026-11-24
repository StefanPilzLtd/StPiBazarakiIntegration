<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Taxonomy;

use StPiBazarakiIntegration\Core\IntegrationException;

final readonly class Taxonomy
{
    /**
     * @param array<string,mixed> $data */
    public function __construct(private array $data)
    {
    }
    public static function bundled(): self
    {
        return new self(json_decode((string) file_get_contents(__DIR__ . '/../Resources/taxonomy/reviewed.json'), true, 512, JSON_THROW_ON_ERROR));
    }
    /**
     * @return array<string,mixed> */
    public function all(): array
    {
        return $this->data;
    }
    /**
     * @return array<string,mixed> */
    public function category(string $id): array
    {
        if (!isset($this->data['categories'][$id])) {
            throw new IntegrationException('unsupported_category');
        }
        return $this->data['categories'][$id];
    }
    public function district(string $id): bool
    {
        return isset($this->data['districts'][$id]);
    }
    /**
     * @param array<string,string> $attributes
     *
     * @return list<string> */
    public function validate(string $category, array $attributes): array
    {
        $definition = $this->category($category);
        $errors = [];
        foreach ($definition['attributes'] as $key => $field) {
            $value = $attributes[$key] ?? '';
            if ($value === '' && $field['required']) {
                $errors[] = 'missing_attribute:' . $key;
            } elseif ($value !== '' && isset($field['values']) && !array_key_exists($value, $field['values'])) {
                $errors[] = 'invalid_attribute:' . $key;
            } elseif ($value !== '' && ($field['type'] ?? '') === 'integer' && !ctype_digit($value)) {
                $errors[] = 'invalid_attribute:' . $key;
            }
        }
        foreach ($attributes as $key => $value) {
            if (!isset($definition['attributes'][$key])) {
                $errors[] = 'unknown_attribute:' . $key;
            }
        }
        return $errors;
    }
}
