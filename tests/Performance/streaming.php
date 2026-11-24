<?php

declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use StPiBazarakiIntegration\Feed\{FeedContract,StreamingXmlWriter};
use StPiBazarakiIntegration\Listings\ListingValidator;
use StPiBazarakiIntegration\Taxonomy\Taxonomy;

$contract = new FeedContract('synthetic-benchmark-only', 'urn:stpi:benchmark', 'test_items', 'test_item', ['externalId' => 'test_id','category' => 'test_category','title' => 'test_title','description' => 'test_description','price' => 'test_price','district' => 'district'], 'test_images', 'test_image');
$taxonomy = Taxonomy::bundled();
$validator = new ListingValidator($taxonomy);
$results = [];
foreach ([100,1000,10000,50000,100000] as $count) {
    memory_reset_peak_usage();
    $path = tempnam(sys_get_temp_dir(), 'bz-perf-');
    $started = hrtime(true);
    $rows = (static function () use ($count, $taxonomy, $validator): Generator {
        for ($i = 0;$i < $count;++$i) {
            $listing = ['externalId' => 'benchmark-'.$i,'category' => '263','title' => 'Synthetic laptop '.$i,'description' => 'Synthetic product used only for local performance measurement.','price' => '100.00','currency' => 'EUR','district' => (string)array_key_first($taxonomy->all()['districts']),'attributes' => ['condition' => '2','cpu' => '30'],'images' => ['https://cdn.example.com/benchmark.jpg']];
            $errors = $validator->validate($listing);
            if ($errors !== []) {
                throw new RuntimeException(implode(',', $errors));
            }yield $listing;
        }
    })();
    try {
        $written = (new StreamingXmlWriter())->write($path, $rows, $contract);
        $results[] = ['products' => $written,'seconds' => (hrtime(true) - $started) / 1e9,'bytes' => filesize($path),'peakBytes' => memory_get_peak_usage(true),'scope' => 'local_policy_validation_and_streaming_synthetic_transport','databaseQueries' => null,'officialImport' => false];
    } finally {
        unlink($path);
    }
}
echo json_encode(['php' => PHP_VERSION,'results' => $results], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),PHP_EOL;
