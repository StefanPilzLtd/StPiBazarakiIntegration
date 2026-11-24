<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Optimization;

use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{Feature, FeatureAccessGuard};

final readonly class TextTemplate
{
    private const ALLOWED = ['name','description','manufacturer','productNumber','condition','colour','size','material','model','pickup'];
    public function __construct(private FeatureAccessGuard $guard)
    {
    }
    /**
     * @param array<string,string> $data */
    public function render(string $template, array $data): string
    {
        $this->guard->require(Feature::ListingOptimizer);
        if (mb_strlen($template) > 10000) {
            throw new IntegrationException('template_too_long');
        }
        $text = preg_replace_callback('/\{\{\s*([a-zA-Z]+)\s*\}\}/u', static function (array $m) use ($data): string {
            if (!in_array($m[1], self::ALLOWED, true) || !array_key_exists($m[1], $data)) {
                throw new IntegrationException('missing_template_variable');
            }
            return $data[$m[1]];
        }, $template);
        if ($text === null || str_contains($text, '{{') || str_contains($text, '}}')) {
            throw new IntegrationException('invalid_template');
        }
        return $text;
    }
}
