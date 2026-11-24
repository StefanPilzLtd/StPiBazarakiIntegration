<?php

declare(strict_types=1);
$root = dirname(__DIR__);
$shop = getenv('SHOPWARE_ROOT') ?: dirname(__DIR__, 4) . '/scratch/bazaraki-shop';
if (is_file($shop . '/vendor/autoload.php')) {
    $loader = require $shop . '/vendor/autoload.php';
    $loader->addPsr4('StPiBazarakiIntegration\\', $root . '/src/');
    $loader->addPsr4('StPiBazarakiIntegration\\Tests\\', __DIR__ . '/');
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'StPiBazarakiIntegration\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $base = str_starts_with($relative, 'Tests\\') ? $root . '/tests/' : $root . '/src/';
        if (str_starts_with($relative, 'Tests\\')) {
            $class = $prefix . substr($relative, 6);
        }
        $path = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require $path;
        }
    });
}
