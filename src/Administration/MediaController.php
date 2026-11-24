<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Administration;

use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Media\MediaOptimizationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults:['_routeScope' => ['api']])]
final class MediaController extends AbstractController
{
    public function __construct(private readonly MediaOptimizationService $optimizer)
    {
    }
    #[Route(path:'/api/_action/stpi-bazaraki/media/{id}/optimize', name:'api.action.stpi_bazaraki.media.optimize', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.media','media:read','media:create','media:update']], requirements:['id' => '[a-f0-9]{32}'])]
    public function optimize(string $id, Context $context): JsonResponse
    {
        return new JsonResponse($this->optimizer->optimize($id, $context));
    }
}
