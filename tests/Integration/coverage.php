<?php

declare(strict_types=1);

if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !extension_loaded('xdebug') || !function_exists('xdebug_start_code_coverage')) {
    fwrite(STDERR, "Dedicated synthetic installation and Xdebug coverage required.\n");
    exit(2);
}
$pluginRoot = dirname(__DIR__, 2);
$source = realpath($pluginRoot.'/src');
if ($source === false) {
    throw new RuntimeException('Source path missing');
}
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$source.'/']);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
try {
    require __DIR__.'/smoke.php';
    $coverage = xdebug_get_code_coverage();
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
} finally {
    xdebug_stop_code_coverage();
}
$files = [];
foreach ($coverage as $file => $lines) {
    if (!str_starts_with($file, $source.'/')) {
        continue;
    }
    $relative = 'src/'.substr($file, strlen($source) + 1);
    $files[$relative] = ['sha256' => hash_file('sha256', $file), 'lines' => $lines];
}
if ($files === []) {
    throw new RuntimeException('No plugin coverage collected');
}
$directory = $pluginRoot.'/artifacts';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/integration-line-coverage.json', json_encode(['scope' => 'actual synthetic Shopware DAL integration; no official IAP or Bazaraki import', 'php' => PHP_VERSION, 'files' => $files], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
