<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;

/**
 * Generated identifiers (SRS 6.2). Sequences may leave holes after a rollback; the yearly counters
 * (accession and lost-case numbers) lock their row inside the caller's transaction, so they never skip.
 * Call these only inside the transaction that stores the new row.
 */
final class NumberService
{
    public function __construct(private App $app)
    {
    }

    public function memberNumber(): string
    {
        return sprintf('ULMS-%06d', (int) $this->app->db->scalar("SELECT nextval('member_number_seq')"));
    }

    public function cardNumber(): string
    {
        return sprintf('ULMS-CARD-%06d', (int) $this->app->db->scalar("SELECT nextval('card_number_seq')"));
    }

    public function copyBarcode(): string
    {
        return sprintf('ULMS-COPY-%08d', (int) $this->app->db->scalar("SELECT nextval('copy_barcode_seq')"));
    }

    /** ACC-2026-000043 */
    public function accession(): string
    {
        $year = $this->year();
        return sprintf('ACC-%d-%06d', $year, $this->counter('ACC', $year));
    }

    /** LB-2026-000005 */
    public function lostCase(): string
    {
        $year = $this->year();
        return sprintf('LB-%d-%06d', $year, $this->counter('LB', $year));
    }

    private function year(): int
    {
        return (int) substr($this->app->clock->today(), 0, 4);
    }

    private function counter(string $name, int $year): int
    {
        return (int) $this->app->db->scalar(
            'INSERT INTO number_counters (name, year, last_value) VALUES (:n, :y, 1)
             ON CONFLICT (name, year) DO UPDATE SET last_value = number_counters.last_value + 1
             RETURNING last_value',
            ['n' => $name, 'y' => $year]
        );
    }
}
