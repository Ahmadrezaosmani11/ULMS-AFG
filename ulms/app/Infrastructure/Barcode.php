<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

/**
 * Code 128 subset B as inline SVG (SRS appendix F, ISO/IEC 15417). No font, no library, no image.
 * Data uses ASCII 32..126. Check digit = (104 + sum(position * value)) mod 103.
 */
final class Barcode
{
    /** Bar/space widths of the 106 symbols 0..105, then Stop (index 106). Verified against the standard. */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;
    private const STOP = 106;
    private const QUIET = 10;       // modules of white on each side
    private const MODULE = 2;       // SVG units per module
    private const HEIGHT = 60;

    /**
     * Symbol values of the whole code: start, data, check digit, stop.
     * @return array{values:list<int>,check:int,modules:int}
     */
    public static function encode(string $data): array
    {
        if ($data === '' || preg_match('/^[\x20-\x7E]+$/', $data) !== 1) {
            throw new \InvalidArgumentException('Code 128-B accepts ASCII 32..126 only.');
        }
        $values = [self::START_B];
        $sum = self::START_B;
        foreach (str_split($data) as $i => $ch) {
            $v = ord($ch) - 32;
            $values[] = $v;
            $sum += ($i + 1) * $v;
        }
        $check = $sum % 103;
        $values[] = $check;
        $values[] = self::STOP;
        return ['values' => $values, 'check' => $check, 'modules' => 11 * strlen($data) + 35];
    }

    /** Alternating bar/space widths for the whole code, starting with a bar. @return list<int> */
    public static function widths(string $data): array
    {
        $w = [];
        foreach (self::encode($data)['values'] as $v) {
            foreach (str_split(self::PATTERNS[$v]) as $d) {
                $w[] = (int) $d;
            }
        }
        return $w;
    }

    /** Black bars as [x, width] in modules, quiet zone not included. @return list<array{0:int,1:int}> */
    public static function bars(string $data): array
    {
        $bars = [];
        $x = 0;
        foreach (self::widths($data) as $i => $w) {
            if ($i % 2 === 0) {
                $bars[] = [$x, $w];
            }
            $x += $w;
        }
        return $bars;
    }

    /**
     * Inline SVG: one black <rect> per bar on a white background, quiet zone included in the viewBox.
     * Size it with CSS (width in mm for print); the height follows the aspect ratio.
     */
    public static function svg(string $data, string $class = 'barcode'): string
    {
        $enc = self::encode($data);
        $totalModules = $enc['modules'] + 2 * self::QUIET;
        $w = $totalModules * self::MODULE;
        $out = '<svg class="' . htmlspecialchars($class, ENT_QUOTES) . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . self::HEIGHT
            . '" role="img" aria-label="' . htmlspecialchars('Barcode ' . $data, ENT_QUOTES) . '" preserveAspectRatio="xMidYMid meet" shape-rendering="crispEdges">'
            . '<rect width="' . $w . '" height="' . self::HEIGHT . '" fill="#fff"/>';
        foreach (self::bars($data) as [$x, $bw]) {
            $out .= '<rect x="' . (($x + self::QUIET) * self::MODULE) . '" y="0" width="' . ($bw * self::MODULE) . '" height="' . self::HEIGHT . '" fill="#000"/>';
        }
        return $out . '</svg>';
    }
}
