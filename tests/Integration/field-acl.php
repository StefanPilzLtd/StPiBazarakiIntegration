<?php

declare(strict_types=1);

use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1') {
    exit(2);
}
$shop = getenv('SHOPWARE_ROOT') ?: '/var/www/html';
chdir($shop);
$loader = require $shop.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($shop.'/.env');
$kernel = KernelFactory::create('dev', true, $loader);
$kernel->boot();
$c = $kernel->getContainer();
$db = $c->get(Doctrine\DBAL\Connection::class);
if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
    throw new RuntimeException('Synthetic database required');
}
$context = Context::createDefaultContext();
$fixture = json_decode((string)file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
$feed = $c->get('stpi_bz_feed.repository')->search(new Criteria([$fixture['feedId']]), $context)->first();
$override = $c->get('stpi_bz_listing_override.repository')->search(new Criteria([$fixture['overrideId']]), $context)->first();
$originalSettings = $feed->getSettings();
$originalName = $feed->getName();
$originalOverride = $override->getSettings();
$payload = ['id' => $feed->getId(), 'accountId' => $feed->getAccountId(), 'name' => $originalName, 'salesChannelId' => $feed->getSalesChannelId(), 'languageId' => $feed->getLanguageId(), 'productStreamId' => $feed->getProductStreamId(), 'enabled' => false, 'settings' => $originalSettings];
$user = Uuid::randomHex();
$role = Uuid::randomHex();
$username = 'bz-field-acl-'.substr($user, -12);
$password = bin2hex(random_bytes(20));
$results = [];
$check = static function (bool $value, string $name) use (&$results): void {
    $results[] = ['name' => $name, 'passed' => $value];
    if (!$value) {
        throw new RuntimeException($name);
    }
};
$base = getenv('BAZARAKI_NATIVE_HTTP_URL') ?: 'http://127.0.0.1:8000';
if (!in_array($base, ['http://127.0.0.1:8000', 'http://app:8000'], true)) {
    throw new RuntimeException('Only isolated native HTTP server permitted');
}
$http = Symfony\Component\HttpClient\HttpClient::create(['timeout' => 30, 'max_duration' => 60, 'max_redirects' => 0]);
$token = null;
$login = static function () use ($http, $base, $username, $password, $check): string {
    $response = $http->request('POST', $base.'/api/oauth/token', ['json' => ['grant_type' => 'password', 'client_id' => 'administration', 'scope' => 'write', 'username' => $username, 'password' => $password]]);
    $check($response->getStatusCode() === 200, 'actual native OAuth authenticates the restricted test user');
    return $response->toArray()['access_token'];
};
$call = static function (string $resource, array $data) use ($http, $base, &$token): array {
    $response = $http->request('POST', $base.'/api/_action/stpi-bazaraki/'.$resource, ['auth_bearer' => $token, 'json' => $data]);
    return [$response->getStatusCode(), $response->toArray(false)];
};
$denied = static function (string $resource, array $data, string $code) use ($call, $check): void {
    [$status, $body] = $call($resource, $data);
    $check($status === 403 && ($body['errors'][0]['code'] ?? '') === 'STPI_BAZARAKI.'.$code, 'HTTP '.$resource.' rejects '.$code);
};
$failure = null;
try {
    $c->get('acl_role.repository')->create([['id' => $role, 'name' => 'Bazaraki synthetic field ACL '.$role, 'privileges' => ['stpi_bazaraki.feeds', 'stpi_bazaraki.listings', 'stpi_bazaraki.configure', 'stpi_bazaraki.viewer']]], $context);
    $locale = $db->fetchOne("SELECT LOWER(HEX(id)) FROM locale WHERE code='en-GB'");
    $c->get('user.repository')->create([['id' => $user, 'username' => $username, 'password' => $password, 'firstName' => 'Bazaraki', 'lastName' => 'Synthetic field ACL test', 'email' => $username.'@example.invalid', 'localeId' => $locale, 'active' => true, 'admin' => false, 'aclRoles' => [['id' => $role]]]], $context);
    $token = $login();
    [$status] = $call('feed', [...$payload, 'name' => $originalName.' field ACL']);
    $check($status === 200, 'feed editor may change an ordinary feed name without price or template permissions');
    $check($db->fetchOne('SELECT name FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $feed->getId()]) === $originalName.' field ACL', 'allowed HTTP edit is persisted in the actual native database');
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'priceRule' => ['fixed' => '1.00']]], 'action_permission_required:prices');
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'titleTemplate' => '{{ name }}']], 'action_permission_required:templates');
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'rules' => [['id' => str_repeat('1', 32), 'priority' => 0, 'locationId' => $fixture['locationId'], 'priceRule' => ['fixed' => '1.00']]]]], 'action_permission_required:prices');
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'rules' => [['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => $fixture['categoryId'], 'descriptionTemplate' => '{{ description }}']]]], 'action_permission_required:templates');
    $overridePayload = ['id' => $override->getId(), 'feedId' => $feed->getId(), 'productId' => $fixture['productId']];
    $denied('override', [...$overridePayload, 'settings' => [...$originalOverride, 'price' => '90.00']], 'action_permission_required:prices');
    $denied('override', [...$overridePayload, 'settings' => [...$originalOverride, 'description' => 'Synthetic description']], 'action_permission_required:templates');
    // A previously purchased setting may remain after a downgrade. A listing
    // editor must not silently remove a price or template they cannot manage.
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'settings' => [...$originalSettings, 'priceRule' => ['fixed' => '1.00']]]], $context);
    $denied('feed', $payload, 'action_permission_required:prices');
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'settings' => $originalSettings]], $context);
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'settings' => [...$originalSettings, 'titleTemplate' => '01']]], $context);
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'titleTemplate' => '1']], 'action_permission_required:templates');
    $check($db->fetchOne('SELECT JSON_UNQUOTE(JSON_EXTRACT(settings, \'$.titleTemplate\')) FROM stpi_bz_feed WHERE id=UNHEX(:id)', ['id' => $feed->getId()]) === '01', 'numeric-looking literal feed template remains unchanged after forbidden HTTP edit');
    $scoped = ['id' => str_repeat('1', 32), 'priority' => 0, 'categoryId' => $fixture['categoryId'], 'titleTemplate' => '0e123'];
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'settings' => [...$originalSettings, 'rules' => [$scoped]]]], $context);
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'rules' => [array_replace($scoped, ['titleTemplate' => '0e456'])]]], 'action_permission_required:templates');
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'settings' => $originalSettings]], $context);
    $c->get('stpi_bz_listing_override.repository')->update([['id' => $override->getId(), 'settings' => [...$originalOverride, 'title' => '01']]], $context);
    $denied('override', [...$overridePayload, 'settings' => [...$originalOverride, 'title' => '1']], 'action_permission_required:templates');
    $check($db->fetchOne('SELECT JSON_UNQUOTE(JSON_EXTRACT(settings, \'$.title\')) FROM stpi_bz_listing_override WHERE id=UNHEX(:id)', ['id' => $override->getId()]) === '01', 'numeric-looking literal product override remains unchanged after forbidden HTTP edit');
    $c->get('stpi_bz_listing_override.repository')->update([['id' => $override->getId(), 'settings' => $originalOverride]], $context);
    $c->get('acl_role.repository')->update([['id' => $role, 'privileges' => ['stpi_bazaraki.feeds', 'stpi_bazaraki.listings', 'stpi_bazaraki.configure', 'stpi_bazaraki.viewer', 'stpi_bazaraki.prices', 'stpi_bazaraki.templates']]], $context);
    $token = $login();
    $denied('feed', [...$payload, 'settings' => [...$originalSettings, 'priceRule' => ['fixed' => '1.00']]], 'entitlement_required');
    $denied('override', [...$overridePayload, 'settings' => [...$originalOverride, 'title' => 'Synthetic title']], 'entitlement_required');
    $check($db->fetchOne('SELECT JSON_EXTRACT(settings, \'$.price\') FROM stpi_bz_listing_override WHERE id=UNHEX(:id)', ['id' => $override->getId()]) === null, 'ACL authorization alone never creates a paid override without a real entitlement');
} catch (Throwable $error) {
    $failure = $error;
} finally {
    $c->get('stpi_bz_feed.repository')->update([['id' => $feed->getId(), 'name' => $originalName, 'enabled' => $feed->getEnabled(), 'settings' => $originalSettings]], $context);
    $c->get('stpi_bz_listing_override.repository')->update([['id' => $override->getId(), 'settings' => $originalOverride]], $context);
    $c->get('user.repository')->delete([['id' => $user]], $context);
    $c->get('acl_role.repository')->delete([['id' => $role]], $context);
}
$check((int)$db->fetchOne('SELECT COUNT(*) FROM `user` WHERE id=UNHEX(:id)', ['id' => $user]) === 0 && (int)$db->fetchOne('SELECT COUNT(*) FROM acl_role WHERE id=UNHEX(:id)', ['id' => $role]) === 0, 'temporary native test user and role removed');
$report = ['status' => $failure === null ? 'passed' : 'failed', 'assertions' => count($results), 'results' => $results, 'scope' => 'real native HTTP, OAuth and granular field permissions; no IAP simulation or purchase', 'officialIapTests' => false, 'remoteImportTests' => false, 'php' => PHP_VERSION];
$directory = dirname(__DIR__, 2).'/artifacts';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/field-acl.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);
$kernel->shutdown();
if ($failure !== null) {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL);
    exit(1);
}
echo json_encode(['status' => 'passed', 'assertions' => count($results)], JSON_THROW_ON_ERROR).PHP_EOL;
