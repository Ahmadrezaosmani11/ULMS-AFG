<?php

declare(strict_types=1);

namespace Ulms\Core;

/** CSV for downloads (FR-R07): UTF-8 with a BOM, commas, RFC 4180 quoting, CRLF line ends, and a guard against spreadsheet formulas. */
final class Csv
{
    public const BOM = "\xEF\xBB\xBF";

    /** One cell. A text that starts with = + - @ tab or CR gets a leading apostrophe so a spreadsheet does not run it as a formula. */
    public static function cell(string|int|float|null $v): string
    {
        $s = (string) ($v ?? '');
        if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) {
            $s = "'" . $s;
        }
        if ($s !== '' && strpbrk($s, ",\"\r\n") !== false) {
            $s = '"' . str_replace('"', '""', $s) . '"';
        }
        return $s;
    }

    /** One line, closed with CRLF. @param list<string|int|float|null> $cells */
    public static function line(array $cells): string
    {
        return implode(',', array_map([self::class, 'cell'], $cells)) . "\r\n";
    }
}
