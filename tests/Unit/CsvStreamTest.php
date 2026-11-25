<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use StPiBazarakiIntegration\Security\SafeCsv;

final class CsvStreamTest extends TestCase
{
    public function testUnicodeQuotesNewlinesAndFormulaProtectionSurviveNativeCsvParsing(): void
    {
        $original = ['Αθήνα, "quoted"', "two\r\nlines", "\t=HYPERLINK(\"https://example.test\")"];
        $stream = tmpfile();
        self::assertIsResource($stream);
        try {
            fwrite($stream, SafeCsv::line($original));
            rewind($stream);
            self::assertSame([$original[0], $original[1], "'".$original[2]], fgetcsv($stream, escape: ''));
            self::assertFalse(fgetcsv($stream, escape: ''));
        } finally {
            fclose($stream);
        }
    }
}
