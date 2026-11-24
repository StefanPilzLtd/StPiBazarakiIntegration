<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Security;

final class FeedToken
{
    /**
     * @return array{token:string,hash:string} */
    public function issue(): array
    {
        $token = bin2hex(random_bytes(32));
        return ['token' => $token, 'hash' => hash('sha256', $token)];
    }
    public function matches(string $token, ?string $hash): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $token) === 1 && $hash !== null && hash_equals($hash, hash('sha256', $token));
    }
}
