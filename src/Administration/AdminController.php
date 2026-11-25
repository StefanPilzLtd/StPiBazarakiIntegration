<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Administration;

use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
use StPiBazarakiIntegration\Configuration\ListingSelectionService;
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\SubscriptionStatusService;
use StPiBazarakiIntegration\Feed\FeedJobs;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\SafeCsv;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, StreamedResponse};
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final class AdminController extends AbstractController
{
    public function __construct(private readonly ConfigurationService $config, private readonly ProductCatalog $products, private readonly FeedJobs $jobs, private readonly Taxonomy $taxonomy, private readonly SubscriptionStatusService $subscriptions, private readonly PriceStrategy $prices, private readonly TextTemplate $templates, private readonly \StPiBazarakiIntegration\Analytics\ProfitabilityCalculator $profitability, private readonly ListingSelectionService $selectionService)
    {
    }
    #[Route(path:'/api/_action/stpi-bazaraki/state', name:'api.action.stpi_bazaraki.state', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.viewer']])]
    public function state(Context $context): JsonResponse
    {
        $contracts = [];
        $feeds = array_map(static function (array $row) use (&$contracts): array {
            $contract = \StPiBazarakiIntegration\Feed\FeedContract::fromSettings($row['settings'] ?? []);
            $contracts[$row['id']] = $contract->describe();
            return [...array_intersect_key($row, array_flip(['id','name','enabled','salesChannelId'])), 'contractComplete' => $contract->isComplete()];
        }, $this->config->list('feed', $context));
        return new JsonResponse(['feeds' => $feeds,'contracts' => $contracts,'contractComplete' => false,'remoteInterfaces' => ['xml' => 'business_access_required','status' => 'not_verified','leads' => 'not_verified','analytics' => 'local_only'],'taxonomyVersion' => $this->taxonomy->all()['version']]);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/taxonomy', name:'api.action.stpi_bazaraki.taxonomy', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.viewer']])]
    public function taxonomy(): JsonResponse
    {
        return new JsonResponse($this->taxonomy->all());
    }
    #[Route(path:'/api/_action/stpi-bazaraki/configuration/{resource}', name:'api.action.stpi_bazaraki.configuration.list', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.configure']], requirements:['resource' => 'account|location|feed|mapping|override|build'])]
    public function configurations(string $resource, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse(['items' => $this->config->list($resource, $context, $request->query->get('feedId'), $request->query->getInt('limit', 25), $request->query->getInt('page', 1))]);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/account', name:'api.action.stpi_bazaraki.account.save', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.accounts']])]
    public function account(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->config->save('account', $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/location', name:'api.action.stpi_bazaraki.location.save', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.locations']])]
    public function location(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->config->save('location', $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed', name:'api.action.stpi_bazaraki.feed.save', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.feeds']])]
    public function feed(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->config->save('feed', $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/mapping', name:'api.action.stpi_bazaraki.mapping.save', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.mapping']])]
    public function mapping(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->config->save('mapping', $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/override', name:'api.action.stpi_bazaraki.override.save', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.listings']])]
    public function override(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->config->save('override', $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/selection', name:'api.action.stpi_bazaraki.feed.selection', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.listings']], requirements:['id' => '[a-f0-9]{32}'])]
    public function selection(string $id, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->selectionService->update($id, $this->body($request), $context));
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/token', name:'api.action.stpi_bazaraki.feed.token', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.secrets']], requirements:['id' => '[a-f0-9]{32}'])]
    public function token(string $id, Context $context): JsonResponse
    {
        $response = new JsonResponse($this->config->rotateToken($id, $context));
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/products', name:'api.action.stpi_bazaraki.feed.products', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.viewer']], requirements:['id' => '[a-f0-9]{32}'])]
    public function products(string $id, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->products->page($this->config->feed($id, $context), $context, $request->query->getInt('page', 1), $request->query->getInt('limit', 25), (string)$request->query->get('search', '')));
    }

    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/override/{productId}', name:'api.action.stpi_bazaraki.feed.override', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.configure']], requirements:['id' => '[a-f0-9]{32}','productId' => '[a-f0-9]{32}'])]
    public function productOverride(string $id, string $productId, Context $context): JsonResponse
    {
        $this->config->feed($id, $context);
        $criteria = (new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria())->setLimit(1)->addFilter(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter('feedId', $id), new \Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter('productId', $productId));
        $row = $this->config->repository('override')->search($criteria, $context)->getEntities()->first();
        return new JsonResponse($row instanceof \StPiBazarakiIntegration\Core\Content\ListingOverrideEntity ? ['id' => $row->getId(),'settings' => $row->getSettings()] : ['settings' => []]);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/validate', name:'api.action.stpi_bazaraki.feed.validate', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.generate']], requirements:['id' => '[a-f0-9]{32}'])]
    public function validate(string $id, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobs->enqueue($id, 'validate', $context), 202, ['Cache-Control' => 'no-store']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/generate', name:'api.action.stpi_bazaraki.feed.generate', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.generate']], requirements:['id' => '[a-f0-9]{32}'])]
    public function generate(string $id, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobs->enqueue($id, 'generate', $context), 202, ['Cache-Control' => 'no-store']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/job', name:'api.action.stpi_bazaraki.feed.job.active', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.generate']], requirements:['id' => '[a-f0-9]{32}'])]
    public function activeJob(string $id, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobs->active($id, $context), 200, ['Cache-Control' => 'no-store']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/job/{jobId}', name:'api.action.stpi_bazaraki.feed.job', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.generate']], requirements:['id' => '[a-f0-9]{32}', 'jobId' => '[a-f0-9]{32}'])]
    public function job(string $id, string $jobId, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobs->status($id, $jobId, $context), 200, ['Cache-Control' => 'no-store']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/job/{jobId}/cancel', name:'api.action.stpi_bazaraki.feed.job.cancel', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.generate']], requirements:['id' => '[a-f0-9]{32}', 'jobId' => '[a-f0-9]{32}'])]
    public function cancelJob(string $id, string $jobId, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobs->cancel($id, $jobId, $context), 202, ['Cache-Control' => 'no-store']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/plans', name:'api.action.stpi_bazaraki.plans', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.plans']])]
    public function plans(): JsonResponse
    {
        return new JsonResponse($this->subscriptions->status());
    }
    #[Route(path:'/api/_action/stpi-bazaraki/price-preview', name:'api.action.stpi_bazaraki.price.preview', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.prices']])]
    public function pricePreview(Request $request): JsonResponse
    {
        $body = $this->body($request);
        if (!is_string($body['base'] ?? null) || !is_array($body['rule'] ?? null)) {
            throw new IntegrationException('invalid_price_rule');
        }
        return new JsonResponse(['price' => $this->prices->calculate($body['base'], $body['rule']),'currency' => 'EUR','source' => 'merchant_rule']);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/template-preview', name:'api.action.stpi_bazaraki.template.preview', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.templates']])]
    public function templatePreview(Request $request): JsonResponse
    {
        $body = $this->body($request);
        if (!is_string($body['template'] ?? null) || !is_array($body['variables'] ?? null)) {
            throw new IntegrationException('invalid_template');
        }
        foreach ($body['variables'] as $value) {
            if (!is_string($value)) {
                throw new IntegrationException('invalid_template');
            }
        }
        return new JsonResponse(['text' => $this->templates->render($body['template'], $body['variables'])]);
    }
    #[Route(path:'/api/_action/stpi-bazaraki/feed/{id}/report', name:'api.action.stpi_bazaraki.feed.report', methods:['GET'], defaults:['_acl' => ['stpi_bazaraki.export']], requirements:['id' => '[a-f0-9]{32}'])]
    public function report(string $id, Context $context): StreamedResponse
    {
        $feed = $this->config->feed($id, $context);
        $selectedIds = $feed->getProductStreamId() === null ? $this->config->selectedProductIds($id) : null;
        return new StreamedResponse(function () use ($feed, $context, $selectedIds): void {
            echo "product_number,local_state,errors\r\n";
            for ($page = 1;;++$page) {
                $batch = $this->products->page($feed, $context, $page, 100, '', $selectedIds);
                foreach ($batch['items'] as $item) {
                    echo SafeCsv::line([$item['productNumber'],$item['localState'],implode(';', $item['errors'])]);
                }if ($page * 100 >= $batch['total']) {
                    break;
                }
            }
        }, 200, ['Content-Type' => 'text/csv; charset=UTF-8','Content-Disposition' => 'attachment; filename="bazaraki-local-report.csv"','Cache-Control' => 'no-store','X-Content-Type-Options' => 'nosniff']);
    }

    #[Route(path:'/api/_action/stpi-bazaraki/profitability', name:'api.action.stpi_bazaraki.profitability', methods:['POST'], defaults:['_acl' => ['stpi_bazaraki.analytics']])]
    public function profitability(Request $request): JsonResponse
    {
        $body = $this->body($request);
        foreach (['gross','taxRate','cost','listingFee','promotionFee'] as $key) {
            if (!is_string($body[$key] ?? null)) {
                throw new IntegrationException('invalid_cost_scenario');
            }
        }
        return new JsonResponse($this->profitability->calculate($body['gross'], $body['taxRate'], $body['cost'], $body['listingFee'], $body['promotionFee']));
    }
    /**
     * @return array<string,mixed> */
    private function body(Request $request): array
    {
        if (strlen($request->getContent()) > 131072) {
            throw new IntegrationException('request_too_large', 413);
        }
        try {
            $body = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new IntegrationException('invalid_json');
        }
        if (!is_array($body) || array_is_list($body)) {
            throw new IntegrationException('invalid_json');
        }return $body;
    }
}
