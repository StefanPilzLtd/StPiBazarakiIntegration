<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Security;

final class SafeCsv
{
    public static function cell(string $value): string
    {
        return preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) ? "'" . $value : $value;
    }

    /** @param list<string> $values */
    public static function line(array $values): string
    {
        return implode(',', array_map(static fn (string $value): string => '"'.str_replace('"', '""', self::cell($value)).'"', $values))."\r\n";
    }
}
