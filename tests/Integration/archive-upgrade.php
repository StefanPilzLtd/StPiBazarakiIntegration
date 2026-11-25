<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Administration\AdminController;
use Symfony\Component\HttpFoundation\Request;

try {
    $root = getenv('BAZARAKI_ARCHIVE_ROOT');
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !is_string($root) || @file_get_contents($root.'/.bazaraki-disposable') !== 'bazaraki_archive') {
        throw new RuntimeException('Dedicated disposable archive installation required');
    }
    chdir($root);
    $loader = require $root.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv($root.'/.env');
    $kernel = KernelFactory::create('dev', true, $loader);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get(Connection::class);
    if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki_archive') {
        throw new RuntimeException('Wrong archive database');
    }
    $phase = $argv[1] ?? '';
    $checks = [];
    $check = static function (bool $condition, string $message) use (&$checks): void {
        $checks[] = $message;
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };
    $tables = (int) $db->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE 'stpi\\_bz\\_%'");
    $filesystem = $container->get('shopware.filesystem.private');
    $marker = 'stpi-bazaraki/archive-upgrade-marker';
    $name = 'Synthetic archive upgrade fixture';
    $pluginRoot = $root.'/custom/plugins/StPiBazarakiIntegration/';
    if ($phase === 'previous') {
        $check($tables === 6, 'Previous unpublished 1.0.0 candidate installs its original six tables');
        $check(is_file($pluginRoot.'src/Resources/config/services.xml') && is_file($pluginRoot.'src/Resources/config/routes.xml'), 'Previous candidate contains the original XML container and routes');
        $request = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['name' => $name, 'settings' => []], JSON_THROW_ON_ERROR));
        $container->get(AdminController::class)->account($request, Context::createDefaultContext());
        $filesystem->write($marker, 'Synthetic private upgrade fixture', ['visibility' => 'private']);
    } elseif ($phase === 'updated') {
        $check($tables === 7, 'Native plugin update applies the private artifact pointer migration');
        $check((int) $db->fetchOne('SELECT COUNT(*) FROM stpi_bz_account WHERE name = :name', ['name' => $name]) === 1, 'Merchant configuration survives the native update');
        $check($filesystem->read($marker) === 'Synthetic private upgrade fixture', 'Existing private files survive the native update');
        $check(!is_file($pluginRoot.'src/Resources/config/services.xml') && !is_file($pluginRoot.'src/Resources/config/routes.xml') && is_file($pluginRoot.'src/Resources/config/services.yaml') && is_file($pluginRoot.'src/Resources/config/routes.yaml'), 'Native ZIP replacement removes obsolete XML configuration and loads the YAML candidate');
        $check((bool) $db->fetchOne("SELECT active FROM plugin WHERE name='StPiBazarakiIntegration'"), 'Plugin remains active after update');
        $db->executeStatement('DELETE FROM stpi_bz_account WHERE name = :name', ['name' => $name]);
        $filesystem->delete($marker);
    } else {
        throw new RuntimeException('Unknown upgrade phase');
    }
    echo json_encode(['phase' => $phase, 'passed' => true, 'scope' => 'Native update between two unpublished 1.0.0 evaluation candidates; no public upgrade guarantee', 'checks' => $checks, 'shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'), 'php' => PHP_VERSION], JSON_THROW_ON_ERROR), PHP_EOL;
    $kernel->shutdown();
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
