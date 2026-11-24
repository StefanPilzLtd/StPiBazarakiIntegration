<?php

declare(strict_types=1);

try {
    $root = getenv('BAZARAKI_ARCHIVE_ROOT');
    if (getenv('BAZARAKI_TEST_INSTALLATION') !== '1' || !is_string($root) || @file_get_contents($root.'/.bazaraki-disposable') !== 'bazaraki_archive') {
        throw new RuntimeException('Dedicated disposable archive installation required');
    }
    $zip = new ZipArchive();
    if ($zip->open($argv[1] ?? '') !== true) {
        throw new RuntimeException('Cannot read archive');
    }
    $directory = $root.'/custom/plugins/StPiBazarakiIntegration/';
    $prefix = 'StPiBazarakiIntegration/';
    $expected = [];
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $name = $zip->getNameIndex($i);
        if (!is_string($name) || !str_starts_with($name, $prefix) || str_contains($name, '..') || str_contains($name, '\\')) {
            throw new RuntimeException('Unexpected archive path');
        }
        if (str_ends_with($name, '/')) {
            continue;
        }
        $relative = substr($name, strlen($prefix));
        $contents = $zip->getFromIndex($i);
        if (!is_string($contents) || !is_file($directory.$relative) || hash('sha256', $contents) !== hash_file('sha256', $directory.$relative)) {
            throw new RuntimeException('Installed archive mismatch: '.$relative);
        }
        $expected[] = $relative;
    }
    $actual = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) {
            $actual[] = substr($file->getPathname(), strlen($directory));
        }
    }
    if (array_diff($actual, $expected) !== []) {
        throw new RuntimeException('Unexpected installed files');
    }
    echo json_encode(['passed' => true, 'verifiedFiles' => count($expected), 'exactSourceFromFinalZip' => true, 'sha256' => hash_file('sha256', $argv[1])], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
