<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Ulms\Core\Config;

/**
 * The only place that reads the current time (NFR-16). Times are UTC in the database;
 * the "working date" is the Asia/Kabul calendar date (BR-21).
 * Tests and demos can freeze time with the env var ULMS_FAKE_NOW (ignored in production).
 */
final class Clock
{
    public const TZ = 'Asia/Kabul';

    private static ?string $fixed = null;

    public static function freeze(?string $isoUtc): void
    {
        self::$fixed = $isoUtc;
    }

    public function now(): DateTimeImmutable
    {
        $fixed = self::$fixed;
        if ($fixed === null && !Config::isProduction()) {
            $fixed = Config::get('ULMS_FAKE_NOW');
        }
        return $fixed !== null && $fixed !== ''
            ? new DateTimeImmutable($fixed, new DateTimeZone('UTC'))
            : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** Timestamp string for TIMESTAMPTZ columns. */
    public function stamp(): string
    {
        return $this->now()->format('Y-m-d H:i:s.uP');
    }

    /** Working date (Asia/Kabul) as YYYY-MM-DD. */
    public function today(): string
    {
        return $this->now()->setTimezone(new DateTimeZone(self::TZ))->format('Y-m-d');
    }

    public function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('UTC')))
            ->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    /** Whole days from $a to $b (positive when $b is later). */
    public function daysBetween(string $a, string $b): int
    {
        $x = new DateTimeImmutable($a . ' 00:00:00', new DateTimeZone('UTC'));
        $y = new DateTimeImmutable($b . ' 00:00:00', new DateTimeZone('UTC'));
        return (int) $x->diff($y)->format('%r%a');
    }

    /** Formats a database timestamp in Kabul time. */
    public function kabul(DateTimeInterface|string|null $ts, string $format = 'Y-m-d H:i'): string
    {
        if ($ts === null || $ts === '') {
            return '';
        }
        $d = $ts instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($ts) : new DateTimeImmutable($ts);
        return $d->setTimezone(new DateTimeZone(self::TZ))->format($format);
    }

    /** Kabul calendar date of a timestamp. */
    public function kabulDate(DateTimeInterface|string|null $ts): string
    {
        return $this->kabul($ts, 'Y-m-d');
    }

    /** UTC instants [from, to) that bound a Kabul calendar day. @return array{0:string,1:string} */
    public function dayBounds(string $date): array
    {
        $tz = new DateTimeZone(self::TZ);
        $from = new DateTimeImmutable($date . ' 00:00:00', $tz);
        $to = $from->modify('+1 day');
        $utc = new DateTimeZone('UTC');
        return [$from->setTimezone($utc)->format('Y-m-d H:i:sP'), $to->setTimezone($utc)->format('Y-m-d H:i:sP')];
    }
}
