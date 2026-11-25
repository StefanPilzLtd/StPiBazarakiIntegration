<?php

declare(strict_types=1);

if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !extension_loaded('xdebug') || !function_exists('xdebug_start_code_coverage')) {
    fwrite(STDERR, "Dedicated synthetic installation and Xdebug coverage required.\n");
    exit(2);
}
$mode = $argv[1] ?? 'smoke';
if (!in_array($mode, ['smoke', 'storage', 'queue-reliability'], true) || count($argv) > 2) {
    fwrite(STDERR, "Usage: coverage.php [smoke|storage|queue-reliability]\n");
    exit(2);
}
$pluginRoot = dirname(__DIR__, 2);
$source = realpath($pluginRoot.'/src');
if ($source === false) {
    throw new RuntimeException('Source path missing');
}
if (in_array($mode, ['storage', 'queue-reliability'], true)) {
    // Test collector scope only; production code never checks this constant.
    define('BAZARAKI_COVERAGE_IN_PROCESS', true);
}
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$source.'/']);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
$failure = null;
try {
    // Isolate each script's variables from the collector, including its failure state.
    $result = (static function (string $script): mixed {
        return require $script;
    })(__DIR__.'/'.$mode.'.php');
    if (in_array($mode, ['storage', 'queue-reliability'], true) && $result !== 0) {
        throw new RuntimeException('Native integration failed; coverage is not eligible for release evidence');
    }
} catch (Throwable $error) {
    $failure = $error;
} finally {
    $coverage = xdebug_get_code_coverage();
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
$name = match ($mode) {
    'storage' => 'storage-line-coverage.json',
    'queue-reliability' => 'queue-line-coverage.json',
    default => 'integration-line-coverage.json',
};
$scope = match ($mode) {
    'storage' => 'actual native private storage and two database connections; synthetic transport only; no official Bazaraki import',
    'queue-reliability' => 'actual three native DBAL sessions and atomic pointer/job recovery; in-process hits only, no child-worker coverage or official import',
    default => 'actual synthetic Shopware DAL integration; no official IAP or Bazaraki import',
};
file_put_contents($directory.'/'.$name, json_encode(['status' => $failure === null ? 'passed' : 'failed', 'scope' => $scope, 'php' => PHP_VERSION, 'files' => $files], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);
if ($failure !== null) {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL);
    exit(1);
}
