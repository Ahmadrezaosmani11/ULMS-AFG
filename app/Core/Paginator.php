<?php

declare(strict_types=1);

namespace Ulms\Core;

/** Page/size handling for every list (UI-11, HT-09): sizes 10, 25, 50, 100; default 25. */
final class Paginator
{
    public const SIZES = [10, 25, 50, 100];
    public const DEFAULT_SIZE = 25;

    public int $pages;

    public function __construct(public readonly int $page, public readonly int $perPage, public readonly int $total)
    {
        $this->pages = max(1, (int) ceil($total / $perPage));
    }

    /** Reads page and per_page from the query string; $total is the number of matching rows. */
    public static function fromRequest(Request $r, int $total): self
    {
        $per = (int) $r->q('per_page', (string) self::DEFAULT_SIZE);
        if (!in_array($per, self::SIZES, true)) {
            $per = self::DEFAULT_SIZE;
        }
        $page = (int) $r->q('page', '1');
        $pages = max(1, (int) ceil($total / $per));
        return new self(min(max(1, $page), $pages), $per, $total);
    }

    /** Page and size to use BEFORE the total is known (to compute offset first). */
    public static function window(Request $r): array
    {
        $per = (int) $r->q('per_page', (string) self::DEFAULT_SIZE);
        if (!in_array($per, self::SIZES, true)) {
            $per = self::DEFAULT_SIZE;
        }
        return [max(1, (int) $r->q('page', '1')), $per];
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }

    /** Whitelist a sort key: returns the SQL fragment mapped to it, or the default (SEC-07). @param array<string,string> $allowed */
    public static function sort(Request $r, array $allowed, string $default): string
    {
        $key = $r->q('sort', $default);
        return $allowed[$key] ?? $allowed[$default];
    }
}
