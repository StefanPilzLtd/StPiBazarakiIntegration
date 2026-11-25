<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use StPiBazarakiIntegration\Administration\AdminController;
use StPiBazarakiIntegration\Configuration\ConfigurationService;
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
    $active = (bool) $db->fetchOne("SELECT active FROM plugin WHERE name='StPiBazarakiIntegration'");
    $filesystem = $container->get('shopware.filesystem.private');
    $marker = 'stpi-bazaraki/archive-lifecycle-marker';
    $unrelated = 'stpi-bazaraki-unrelated-archive-marker';
    if ($phase === 'installed') {
        $check($active && $tables === 7, 'Exact archive installs and activates six DAL tables and private artifact pointer');
        $reflection = new ReflectionClass(ConfigurationService::class);
        $check(str_starts_with((string) $reflection->getFileName(), $root.'/custom/plugins/'), 'Services execute extracted ZIP source, not development checkout');
        $request = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['name' => 'Synthetic archive retain-data fixture', 'settings' => []], JSON_THROW_ON_ERROR));
        $container->get(AdminController::class)->account($request, Context::createDefaultContext());
        $filesystem->write($marker, 'Synthetic private lifecycle fixture', ['visibility' => 'private']);
        $filesystem->write($unrelated, 'Synthetic unrelated private fixture', ['visibility' => 'private']);
    } elseif ($phase === 'inactive') {
        $check(!$active && $tables === 7, 'Deactivation preserves schema and data');
    } elseif ($phase === 'retained') {
        $check(!$active && $tables === 7, 'Keep-user-data uninstall preserves all own tables');
        $check((int) $db->fetchOne('SELECT COUNT(*) FROM stpi_bz_account') === 1 && $filesystem->fileExists($marker), 'Keep-user-data preserves configuration and private files');
    } elseif ($phase === 'reinstalled') {
        $check($active && $tables === 7, 'Reinstallation and activation succeeds with retained schema');
        $check((int) $db->fetchOne('SELECT COUNT(*) FROM stpi_bz_account') === 1, 'Retained merchant configuration survives reinstall');
    } elseif ($phase === 'removed') {
        $check(!$active && $tables === 0, 'Full uninstall removes all own tables');
        $check(!$filesystem->directoryExists('stpi-bazaraki'), 'Full uninstall removes only own private feed directory');
        $check($filesystem->read($unrelated) === 'Synthetic unrelated private fixture', 'Full uninstall preserves private files outside the plugin directory');
    } elseif ($phase === 'fresh') {
        $check($active && $tables === 7, 'Fresh reinstall after full uninstall recreates schema');
        $check((int) $db->fetchOne('SELECT COUNT(*) FROM stpi_bz_account') === 0, 'Fresh reinstall contains no retained fixture');
        $filesystem->delete($unrelated);
    } else {
        throw new RuntimeException('Unknown lifecycle phase');
    }
    echo json_encode(['phase' => $phase, 'passed' => true, 'checks' => $checks, 'shopware' => Composer\InstalledVersions::getPrettyVersion('shopware/core'), 'php' => PHP_VERSION], JSON_THROW_ON_ERROR), PHP_EOL;
    $kernel->shutdown();
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
