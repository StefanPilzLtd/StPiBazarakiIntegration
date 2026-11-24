<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Security;

final class PublicUrl
{
    public static function valid(string $url): bool
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }
        $host = strtolower($parts['host']);
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return false;
        }
        return str_contains($host, '.') && !preg_match('/(^|\.)(localhost|local|internal|test|invalid)$/D', $host) && (bool) preg_match('/^[a-z0-9.-]+$/D', $host);
    }
}
