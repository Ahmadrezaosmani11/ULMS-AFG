<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

use Ulms\Core\Response;

/** CSV download (HT-10): UTF-8 with BOM for Excel, attachment, no-store, formula-safe cells. */
final class Csv
{
    /** A cell that starts with = + - or @ gets a leading apostrophe so spreadsheets do not run it. */
    public static function safe(mixed $v): string
    {
        $s = $v === null ? '' : (string) $v;
        if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) {
            return "'" . $s;
        }
        return $s;
    }

    /**
     * @param list<string> $header
     * @param iterable<list<mixed>> $rows
     */
    public static function response(string $filename, array $header, iterable $rows): Response
    {
        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, array_map([self::class, 'safe'], $header), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($fh, array_map([self::class, 'safe'], $row), ',', '"', '');
        }
        rewind($fh);
        $body = "\xEF\xBB\xBF" . stream_get_contents($fh);
        fclose($fh);
        $r = new Response($body, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"',
        ]);
        return $r->noStore();
    }
}
