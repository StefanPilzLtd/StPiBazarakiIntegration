<?php

declare(strict_types=1);
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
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
    throw new RuntimeException('Only synthetic bazaraki database allowed');
}
// Disposable test fixture only: skip the unrelated Core setup wizard. This does not connect a Store account or grant any IAP entitlement.
$c->get(Shopware\Core\System\SystemConfig\SystemConfigService::class)->set('core.frw.completedAt', (new DateTimeImmutable())->format(DateTimeInterface::ATOM));
$context = Context::createDefaultContext();
$locale = $db->fetchOne("SELECT LOWER(HEX(id)) FROM locale WHERE code='en-GB'");
// Native Admin locales come from configured shop languages. Add Greek only to this disposable test installation.
$greekLocale = $db->fetchOne("SELECT LOWER(HEX(id)) FROM locale WHERE code='el-GR'");
if (!is_string($greekLocale)) {
    throw new RuntimeException('Greek locale metadata missing');
}
if (!$db->fetchOne('SELECT id FROM language WHERE locale_id=UNHEX(:locale)', ['locale' => $greekLocale])) {
    $c->get('language.repository')->create([['id' => Uuid::randomHex(), 'name' => 'Greek — synthetic test', 'localeId' => $greekLocale, 'translationCodeId' => $greekLocale, 'parentId' => Shopware\Core\Defaults::LANGUAGE_SYSTEM]], $context);
}

$role = Uuid::randomHex();
$c->get('acl_role.repository')->create([['id' => $role,'name' => 'Bazaraki synthetic viewer','privileges' => ['stpi_bazaraki.viewer']]], $context);
$domainUrl = getenv('BAZARAKI_BASE_URL') ?: 'http://app:8000';
$fixture = json_decode((string) file_get_contents($shop.'/var/bazaraki-test-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
$domain = $db->fetchAssociative('SELECT LOWER(HEX(sales_channel_id)) salesChannelId, LOWER(HEX(language_id)) languageId, LOWER(HEX(currency_id)) currencyId, LOWER(HEX(snippet_set_id)) snippetSetId FROM sales_channel_domain WHERE sales_channel_id=UNHEX(:id) LIMIT 1', ['id' => $fixture['salesChannelId']]);
if (!is_array($domain)) {
    throw new RuntimeException('Synthetic storefront domain is missing');
}
$domainId = $db->fetchOne('SELECT LOWER(HEX(id)) FROM sales_channel_domain WHERE url=:url', ['url' => $domainUrl]);
$c->get('sales_channel_domain.repository')->upsert([['id' => $domainId ?: Uuid::randomHex(), 'url' => $domainUrl, ...$domain]], $context);

$credentials = [];
foreach (['admin' => true,'viewer' => false] as $name => $admin) {
    $username = 'bz-test-'.$name.'-'.substr(Uuid::randomHex(), -12);
    $password = bin2hex(random_bytes(20));
    $id = Uuid::randomHex();
    $user = ['id' => $id,'username' => $username,'password' => $password,'firstName' => 'Bazaraki','lastName' => 'Synthetic test','email' => $username.'@example.invalid','localeId' => $locale,'active' => true,'admin' => $admin];
    if (!$admin) {
        $user['aclRoles'] = [['id' => $role]];
    }$c->get('user.repository')->create([$user], $context);
    $credentials[$name] = ['username' => $username,'password' => $password,'id' => $id];
}
$path = $shop.'/var/bazaraki-test-credentials.json';
file_put_contents($path, json_encode($credentials, JSON_THROW_ON_ERROR));
chmod($path, 0600);
echo "Synthetic browser users created; credentials stored only in private runtime file.\n";
$kernel->shutdown();
