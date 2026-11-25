<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Feed;

use StPiBazarakiIntegration\Core\IntegrationException;

final class StreamingXmlWriter
{
    /**
     * @param iterable<array<string,mixed>> $listings */
    public function write(string $path, iterable $listings, FeedContract $contract): int
    {
        $contract->requireComplete();
        $writer = new \XMLWriter();
        if (!$writer->openUri($path)) {
            throw new IntegrationException('feed_write_failed', 500);
        }
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement((string) $contract->root);
        $count = 0;
        foreach ($listings as $listing) {
            $writer->startElement((string) $contract->item);
            foreach ($contract->fields as $key => $tag) {
                if (isset($listing[$key])) {
                    $writer->writeElement($tag, (string) $listing[$key]);
                }
            }
            $writer->startElement($contract->attributesContainer);
            foreach ($listing['attributes'] ?? [] as $key => $value) {
                if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string) $key)) {
                    throw new IntegrationException('invalid_attribute_key');
                }
                $writer->writeElement((string) $key, (string) $value);
            }
            $writer->endElement();
            $writer->startElement((string) $contract->imagesContainer);
            foreach ($listing['images'] ?? [] as $url) {
                $writer->writeElement((string) $contract->image, (string) $url);
            }
            $writer->endElement();
            $writer->endElement();
            ++$count;
            if ($count % 100 === 0) {
                $writer->flush();
            }
        }
        $writer->endElement();
        $writer->endDocument();
        $writer->flush();
        if ($count === 0) {
            throw new IntegrationException('empty_or_duplicate_feed');
        }
        return $count;
    }
}
