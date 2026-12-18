<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

/**
 * ISBN handling (FR-C02): spaces and hyphens are removed, the check digit is verified, and the other format is calculated.
 * An ISBN-13 starting with 979 has no ISBN-10 form, so only the ISBN-13 is kept.
 */
final class Isbn
{
    /**
     * @return array{isbn_10:?string,isbn_13:?string}|null null when the value is not a valid ISBN-10 or ISBN-13
     */
    public static function parse(string $raw): ?array
    {
        $s = strtoupper((string) preg_replace('/[\s-]+/', '', $raw));
        if (preg_match('/^\d{9}[\dX]$/', $s) === 1 && self::check10($s)) {
            return ['isbn_10' => $s, 'isbn_13' => self::to13($s)];
        }
        if (preg_match('/^97[89]\d{10}$/', $s) === 1 && self::check13($s)) {
            return ['isbn_10' => str_starts_with($s, '978') ? self::to10($s) : null, 'isbn_13' => $s];
        }
        return null;
    }

    private static function check10(string $s): bool
    {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $d = $s[$i] === 'X' ? 10 : (int) $s[$i];
            if ($s[$i] === 'X' && $i !== 9) {
                return false;
            }
            $sum += $d * (10 - $i);
        }
        return $sum % 11 === 0;
    }

    private static function check13(string $s): bool
    {
        $sum = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum += (int) $s[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return $sum % 10 === 0;
    }

    private static function to13(string $isbn10): string
    {
        $base = '978' . substr($isbn10, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $base[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return $base . ((10 - $sum % 10) % 10);
    }

    private static function to10(string $isbn13): string
    {
        $base = substr($isbn13, 3, 9);
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $base[$i] * (10 - $i);
        }
        $c = (11 - $sum % 11) % 11;
        return $base . ($c === 10 ? 'X' : (string) $c);
    }
}
