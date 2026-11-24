<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Security\FeedToken;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults:['_routeScope' => ['storefront']])]
final class FeedController extends AbstractController
{
    public function __construct(private readonly ConfigurationService $config, private readonly AtomicFeedStore $store, private readonly FeedToken $tokens, private readonly Connection $connection)
    {
    }
    #[Route(path:'/stpi-bazaraki/feed/{id}/{token}.xml', name:'frontend.stpi_bazaraki.feed', methods:['GET','HEAD'], defaults:['_httpCache' => false,'_noStore' => true,'auth_required' => false], requirements:['id' => '[a-f0-9]{32}','token' => '[a-f0-9]{64}'])]
    public function download(string $id, string $token, Request $request): Response
    {
        if (!(bool)$this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'StPiBazarakiIntegration'")) {
            return new Response('', 404);
        }
        try {
            $feed = $this->config->feed($id, Context::createDefaultContext());
        } catch (IntegrationException) {
            return new Response('', 404);
        }
        if (!$this->tokens->matches($token, $feed->getTokenHash())) {
            return new Response('', 404, ['Cache-Control' => 'no-store']);
        }
        if (!$feed->getEnabled()) {
            return new Response('', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600']);
        }
        if (!$request->isSecure()) {
            return new Response('', 426, ['Cache-Control' => 'no-store']);
        }
        $path = $this->store->path($id);
        if ($path === null) {
            return new Response('', 503, ['Cache-Control' => 'no-store','Retry-After' => '3600']);
        }
        // This endpoint only serves immutable last-good artifacts. No generation or outbound calls.
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => 'application/xml; charset=UTF-8','Cache-Control' => 'private, max-age=0, must-revalidate','X-Robots-Tag' => 'noindex, nofollow, noarchive','Referrer-Policy' => 'no-referrer','X-Content-Type-Options' => 'nosniff']);
        $response->setAutoEtag();
        $response->setAutoLastModified();
        $response->isNotModified($request);
        return $response;
    }
}
