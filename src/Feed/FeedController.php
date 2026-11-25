<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Security\FeedToken;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response, StreamedResponse};
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults:['_routeScope' => ['storefront']])]
final class FeedController extends AbstractController
{
    public function __construct(private readonly ConfigurationService $config, private readonly AtomicFeedStore $store, private readonly FeedToken $tokens, private readonly Connection $connection)
    {
    }
    #[Route(path:'/stpi-bazaraki/feed/{id}/{token}.xml', name:'frontend.stpi_bazaraki.feed', methods:['GET','HEAD'], defaults:['_httpCache' => false,'_noStore' => true,'auth_required' => false], requirements:['id' => '[a-f0-9]{32}','token' => '[a-f0-9]{64}'])]
    public function download(string $id, string $token, Request $request, Context $context): Response
    {
        if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
            return new Response('Not found', 404, ['Cache-Control' => 'no-store','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            $feed = $this->config->feed($id, $context);
        } catch (IntegrationException) {
            return new Response('Not found', 404, ['Cache-Control' => 'no-store','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$this->tokens->matches($token, $feed->getTokenHash())) {
            return new Response('Not found', 404, ['Cache-Control' => 'no-store','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$feed->getEnabled()) {
            return new Response('Feed unavailable', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$request->isSecure()) {
            return new Response('HTTPS required', 426, ['Cache-Control' => 'no-store','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            $manifest = $this->store->current($id);
        } catch (IntegrationException) {
            return new Response('Feed unavailable', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if ($manifest === null || !$this->store->available($id, $manifest)) {
            return new Response('Feed unavailable', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        // Conditional and HEAD requests do not open a body stream. No generation is performed here.
        $response = new StreamedResponse(static function (): void {
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8','Content-Length' => (string) $manifest['bytes'],'Cache-Control' => 'private, max-age=0, must-revalidate','X-Robots-Tag' => 'noindex, nofollow, noarchive','Referrer-Policy' => 'no-referrer','X-Content-Type-Options' => 'nosniff']);
        $response->setEtag($manifest['sha256']);
        $response->setLastModified(new \DateTimeImmutable($manifest['builtAt']));
        if ($response->isNotModified($request) || $request->isMethod('HEAD')) {
            return $response;
        }
        $stream = $this->store->open($id, $manifest);
        if ($stream === null) {
            return new Response('Feed unavailable', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600','Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $response->setCallback(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        });
        return $response;
    }
}
