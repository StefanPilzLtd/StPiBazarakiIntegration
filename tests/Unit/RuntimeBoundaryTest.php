<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepository};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Analytics\ProfitabilityCalculator;
use StPiBazarakiIntegration\Availability\AvailabilityPolicy;
use StPiBazarakiIntegration\Catalog\ProductCatalog;
use StPiBazarakiIntegration\Configuration\{ConfigurationService, ListingSelectionService};
use StPiBazarakiIntegration\Core\Content\{AccountEntity, FeedEntity};
use StPiBazarakiIntegration\Core\IntegrationException;
use StPiBazarakiIntegration\Entitlements\{EntitlementService, FeatureAccessGuard, FeatureDependencyResolver, SubscriptionStatusService};
use StPiBazarakiIntegration\Feed\{FeedBuilder, FeedCommand, FeedContract, FeedController, GenerateFeedHandler, GenerateFeedMessage, RemovalGuard, StreamingXmlWriter};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Optimization\TextTemplate;
use StPiBazarakiIntegration\Pricing\PriceStrategy;
use StPiBazarakiIntegration\Security\{ExceptionSubscriber, FeedToken};
use StPiBazarakiIntegration\Taxonomy\Taxonomy;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/** Real domain services with only persistence/framework boundaries replaced; no remote or purchase claims. */
final class RuntimeBoundaryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/stpi-bz-boundary-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testInactivePluginDoesNotResolveOrExposeFeed(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(0);
        $f['feedRepository']->expects(self::never())->method('search');
        $response = $f['public']->download($f['feed']->getId(), str_repeat('a', 64), Request::create('https://example.test/'), Context::createDefaultContext());
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Not found', $response->getContent());
    }

    /** @return array<string,array{bool,bool,bool,bool,int}> */
    public static function unavailableFeeds(): array
    {
        return [
            'missing_configuration' => [false, true, true, true, 404],
            'revoked_token' => [true, true, false, true, 404],
            'disabled_feed' => [true, false, true, true, 503],
            'insecure_transport' => [true, true, true, false, 426],
            'no_last_good_artifact' => [true, true, true, true, 503],
        ];
    }

    #[DataProvider('unavailableFeeds')]
    public function testUnavailableFeedNeverReturnsEmptySuccessfulXml(bool $exists, bool $enabled, bool $tokenValid, bool $secure, int $expected): void
    {
        $f = $this->fixture($exists);
        $f['db']->method('fetchOne')->willReturn(1);
        $f['feed']->setEnabled($enabled);
        $issued = (new FeedToken())->issue();
        $f['feed']->setTokenHash($issued['hash']);
        $response = $f['public']->download($f['feed']->getId(), $tokenValid ? $issued['token'] : str_repeat('f', 64), Request::create(($secure ? 'https' : 'http').'://example.test/'), Context::createDefaultContext());
        self::assertSame($expected, $response->getStatusCode());
        self::assertSame([404 => 'Not found', 503 => 'Feed unavailable', 426 => 'HTTPS required'][$expected], $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        if ($expected === 503) {
            self::assertSame('3600', $response->headers->get('Retry-After'));
        }
    }

    public function testDownloadServesImmutableExistingBytesAndSupportsConditionalRequest(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(1);
        $f['feed']->setEnabled(true);
        $issued = (new FeedToken())->issue();
        $f['feed']->setTokenHash($issued['hash']);
        $xml = '<synthetic-test-only>previous verified bytes</synthetic-test-only>';
        $f['store']->publish($f['feed']->getId(), static function (string $path) use ($xml): array {
            file_put_contents($path, $xml);
            return ['ids' => ['synthetic']];
        });
        $response = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/'), Context::createDefaultContext());
        self::assertSame(200, $response->getStatusCode());
        ob_start();
        $response->sendContent();
        self::assertSame($xml, ob_get_clean());
        self::assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $request = Request::create('https://example.test/', 'GET', [], [], [], ['HTTP_IF_NONE_MATCH' => $response->getEtag()]);
        $cached = $f['public']->download($f['feed']->getId(), $issued['token'], $request, Context::createDefaultContext());
        self::assertSame(Response::HTTP_NOT_MODIFIED, $cached->getStatusCode());
        $head = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/', 'HEAD'), Context::createDefaultContext());
        self::assertSame(200, $head->getStatusCode());
        ob_start();
        $head->sendContent();
        self::assertSame('', ob_get_clean());
        self::assertSame((string) strlen($xml), $head->headers->get('Content-Length'));
        $manifest = $f['store']->current($f['feed']->getId());
        $f['storage']->filesystem->delete('stpi-bazaraki/'.$f['feed']->getId().'/'.$manifest['file']);
        $missingHead = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/', 'HEAD'), Context::createDefaultContext());
        self::assertSame(503, $missingHead->getStatusCode());
        $missingConditional = $f['public']->download($f['feed']->getId(), $issued['token'], $request, Context::createDefaultContext());
        self::assertSame(503, $missingConditional->getStatusCode());
        $missingBody = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/'), Context::createDefaultContext());
        self::assertSame(503, $missingBody->getStatusCode());
    }

    public function testCorruptStoragePointerBecomesUnavailableWithoutDisclosingItsValue(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(1);
        $f['feed']->setEnabled(true);
        $issued = (new FeedToken())->issue();
        $f['feed']->setTokenHash($issued['hash']);
        $f['storage']->pointers[$f['feed']->getId()] = '../private-manifest-path';
        $response = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/'), Context::createDefaultContext());
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('Feed unavailable', $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testSameSizeCorruptionIsRejectedBeforeAnyResponseBody(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(1);
        $f['feed']->setEnabled(true);
        $issued = (new FeedToken())->issue();
        $f['feed']->setTokenHash($issued['hash']);
        $xml = '<synthetic-test-only>valid bytes</synthetic-test-only>';
        $manifest = $f['store']->publish($f['feed']->getId(), static function (string $path) use ($xml): array {
            file_put_contents($path, $xml);
            return ['ids' => ['synthetic']];
        });
        $f['storage']->filesystem->write('stpi-bazaraki/'.$f['feed']->getId().'/'.$manifest['file'], str_replace('valid', 'wrong', $xml));
        self::assertTrue($f['store']->available($f['feed']->getId(), $manifest));
        $response = $f['public']->download($f['feed']->getId(), $issued['token'], Request::create('https://example.test/'), Context::createDefaultContext());
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('Feed unavailable', $response->getContent());
    }

    public function testConsoleValidationPrintsOnlyLocalReport(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchFirstColumn')->willReturn([]);
        $tester = new CommandTester(new FeedCommand($f['builder']));
        self::assertSame(Command::SUCCESS, $tester->execute(['feed' => $f['feed']->getId()]));
        $report = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['selected' => 0, 'valid' => 0, 'invalid' => 0, 'excluded' => 0, 'errors' => [], 'contractComplete' => false, 'remoteState' => null], $report);
    }

    public function testConsolePublicationOfDisabledFeedFailsWithStableCode(): void
    {
        $f = $this->fixture();
        $tester = new CommandTester(new FeedCommand($f['builder']));
        self::assertSame(Command::FAILURE, $tester->execute(['feed' => $f['feed']->getId(), '--publish' => true]));
        self::assertSame('feed_disabled', trim($tester->getDisplay()));
    }

    public function testWorkerSkipsInactivePluginWithoutLoadingFeed(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(0);
        $f['feedRepository']->expects(self::never())->method('search');
        (new GenerateFeedHandler($f['builder'], $f['db']))(new GenerateFeedMessage($f['feed']->getId()));
    }

    public function testWorkerDoesNotRetryPermanentlyDisabledFeed(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(1);
        try {
            (new GenerateFeedHandler($f['builder'], $f['db']))(new GenerateFeedMessage($f['feed']->getId()));
            self::fail('Permanent configuration error must terminate this message');
        } catch (UnrecoverableMessageHandlingException $error) {
            self::assertSame('feed_disabled', $error->getMessage());
            self::assertInstanceOf(IntegrationException::class, $error->getPrevious());
        }
    }

    public function testUnknownContractCannotBePublishedByConsoleOrWorker(): void
    {
        $f = $this->fixture();
        $f['db']->method('fetchOne')->willReturn(1);
        $f['db']->method('fetchFirstColumn')->willReturn([]);
        $f['feed']->setEnabled(true);
        $tester = new CommandTester(new FeedCommand($f['builder']));
        self::assertSame(Command::FAILURE, $tester->execute(['feed' => $f['feed']->getId(), '--publish' => true]));
        self::assertSame('official_xml_contract_missing', trim($tester->getDisplay()));
        self::assertNull($f['store']->current($f['feed']->getId()));
        $this->expectException(UnrecoverableMessageHandlingException::class);
        $this->expectExceptionMessage('official_xml_contract_missing');
        (new GenerateFeedHandler($f['builder'], $f['db']))(new GenerateFeedMessage($f['feed']->getId()));
    }

    public function testDomainErrorsBecomeSafeNonCacheableApiErrors(): void
    {
        $subscriber = new ExceptionSubscriber();
        self::assertSame(['kernel.exception' => ['onException', 50]], $subscriber::getSubscribedEvents());
        $event = new ExceptionEvent($this->createMock(HttpKernelInterface::class), Request::create('/api/_action/stpi-bazaraki/feed'), HttpKernelInterface::MAIN_REQUEST, new IntegrationException('entitlement_required', 403));
        $subscriber->onException($event);
        $response = $event->getResponse();
        self::assertSame(403, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(['errors' => [['code' => 'STPI_BAZARAKI.entitlement_required', 'status' => '403']]], json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testUnrelatedExceptionIsLeftToNativeErrorHandling(): void
    {
        $event = new ExceptionEvent($this->createMock(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('private internal diagnostics'));
        (new ExceptionSubscriber())->onException($event);
        self::assertNull($event->getResponse());
    }

    /** @return array<string,array{string,string,int}> */
    public static function invalidBodies(): array
    {
        return [
            'malformed_json' => ['{', 'invalid_json', 422],
            'scalar_json' => ['true', 'invalid_json', 422],
            'list_json' => ['[{"base":"100"}]', 'invalid_json', 422],
            'empty_object' => ['{}', 'invalid_json', 422],
            'too_large' => [str_repeat(' ', 131073), 'request_too_large', 413],
            'excessive_depth' => ['{"a":'.str_repeat('[', 33).'0'.str_repeat(']', 33).'}', 'invalid_json', 422],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function testAdminRejectsMalformedOrOversizedBodiesBeforeCalculating(string $content, string $code, int $status): void
    {
        $admin = $this->fixture()['admin'];
        $this->assertDomainError($code, $status, static fn () => $admin->pricePreview(Request::create('/', 'POST', [], [], [], [], $content)));
    }

    public function testAdminPreviewRejectsWrongValueTypes(): void
    {
        $admin = $this->fixture()['admin'];
        $request = static fn (array $data): Request => Request::create('/', 'POST', [], [], [], [], json_encode($data, JSON_THROW_ON_ERROR));
        $this->assertDomainError('invalid_price_rule', 422, fn () => $admin->pricePreview($request(['base' => 100, 'rule' => []])));
        $this->assertDomainError('invalid_template', 422, fn () => $admin->templatePreview($request(['template' => '{{ name }}', 'variables' => ['name' => 1]])));
        $this->assertDomainError('invalid_cost_scenario', 422, fn () => $admin->profitability($request(['gross' => 100])));
    }

    public function testAdminPreviewsUseCurrentEntitlementAndUserSuppliedInputs(): void
    {
        $purchases = new MutablePurchases(['professional']);
        $admin = $this->fixture(true, $purchases)['admin'];
        $request = static fn (array $data): Request => Request::create('/', 'POST', [], [], [], [], json_encode($data, JSON_THROW_ON_ERROR));
        $priceRequest = $request(['base' => '100.00', 'rule' => ['fixed' => '2.50']]);
        self::assertSame(['price' => '102.50', 'currency' => 'EUR', 'source' => 'merchant_rule'], json_decode($admin->pricePreview($priceRequest)->getContent(), true, 512, JSON_THROW_ON_ERROR));
        self::assertSame(['text' => 'Laptop α'], json_decode($admin->templatePreview($request(['template' => '{{ name }} α', 'variables' => ['name' => 'Laptop']]))->getContent(), true, 512, JSON_THROW_ON_ERROR));
        $purchases->purchases = [];
        $this->assertDomainError('entitlement_required', 403, fn () => $admin->pricePreview($priceRequest));
    }

    private function assertDomainError(string $code, int $status, callable $run): void
    {
        try {
            $run();
            self::fail('Expected domain error '.$code);
        } catch (IntegrationException $error) {
            self::assertSame($code, $error->errorCode);
            self::assertSame($status, $error->httpStatus);
        }
    }

    /** @return array<string,mixed> */
    private function fixture(bool $feedExists = true, ?MutablePurchases $purchases = null): array
    {
        $db = $this->createMock(Connection::class);
        $feed = new FeedEntity();
        $feed->setId(str_repeat('a', 32));
        $feed->setAccountId(str_repeat('b', 32));
        $feed->setSalesChannelId(str_repeat('c', 32));
        $feed->setLanguageId(str_repeat('d', 32));
        $account = new AccountEntity();
        $account->setId($feed->getAccountId());
        $feedRepository = $this->createMock(EntityRepository::class);
        $feedRepository->method('search')->willReturn(new EntitySearchResult($feed->getApiAlias(), $feedExists ? 1 : 0, new EntityCollection($feedExists ? [$feed] : []), null, new Criteria(), Context::createDefaultContext()));
        $accountRepository = $this->createMock(EntityRepository::class);
        $accountRepository->method('search')->willReturn(new EntitySearchResult($account->getApiAlias(), 1, new EntityCollection([$account]), null, new Criteria(), Context::createDefaultContext()));
        $entitlements = new EntitlementService($purchases ?? new MutablePurchases([]), new FeatureDependencyResolver());
        $guard = new FeatureAccessGuard($entitlements);
        $taxonomy = Taxonomy::bundled();
        $config = new ConfigurationService(['feed' => $feedRepository, 'account' => $accountRepository, 'build' => $this->createMock(EntityRepository::class)], $db, $guard, $taxonomy, new FeedToken());
        $contexts = $this->createMock(AbstractSalesChannelContextFactory::class);
        $salesContext = $this->createMock(SalesChannelContext::class);
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $salesContext->method('getCurrency')->willReturn($currency);
        $salesContext->method('getTaxState')->willReturn('gross');
        $contexts->method('create')->willReturn($salesContext);
        $prices = new PriceStrategy($guard);
        $templates = new TextTemplate($guard);
        $products = new ProductCatalog($this->createMock(SalesChannelRepository::class), $contexts, $this->createMock(AbstractProductStreamBuilder::class), $config, new AvailabilityPolicy(), new ListingValidator($taxonomy), $prices, $templates, $guard);
        $storage = new UnitStorageFixture($this->directory, $this->createMock(Connection::class));
        $store = $storage->store;
        $builder = new FeedBuilder($config, $products, $store, new StreamingXmlWriter(), new RemovalGuard(), FeedContract::bundled());
        $selection = new ListingSelectionService($config, $db, $guard, $this->createMock(EntityRepository::class));
        $admin = new AdminController($config, $products, $builder, $taxonomy, new SubscriptionStatusService($entitlements), $prices, $templates, new ProfitabilityCalculator($guard), $selection);
        return ['db' => $db, 'feed' => $feed, 'feedRepository' => $feedRepository, 'store' => $store, 'storage' => $storage, 'builder' => $builder, 'public' => new FeedController($config, $store, new FeedToken(), $db), 'admin' => $admin];
    }
}
