<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;

/** Library policy (FR-S01) and system settings (FR-S02, FR-S03). Reads are cached for the request. */
final class SettingsService
{
    public const DEFAULTS = [
        'library_name' => 'Kabul Computer Science Library',
        'contact_email' => '',
        'card_footer' => 'Present this card at the library desk.',
        'session_idle_minutes' => '30',
    ];

    /** Allowed range of each policy field (SRS 5.1). */
    public const POLICY_BOUNDS = [
        'loan_period_days' => [1, 90],
        'max_active_loans' => [1, 20],
        'max_renewals' => [0, 5],
        'hold_shelf_days' => [1, 14],
    ];

    /** @var array<string,string>|null */
    private ?array $settings = null;
    /** @var array{loan_period_days:int,max_active_loans:int,max_renewals:int,hold_shelf_days:int}|null */
    private ?array $policy = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->settings === null) {
            $this->settings = self::DEFAULTS;
            try {
                foreach ($this->app->db->all('SELECT key, value FROM system_settings') as $r) {
                    $this->settings[(string) $r['key']] = (string) $r['value'];
                }
            } catch (\Throwable) {
                // database not ready (e.g. before migrate): keep defaults so error pages still render
            }
        }
        return $this->settings;
    }

    public function get(string $key): string
    {
        return $this->all()[$key] ?? '';
    }

    public function libraryName(): string
    {
        $n = $this->get('library_name');
        return $n !== '' ? $n : self::DEFAULTS['library_name'];
    }

    public function sessionIdleMinutes(): int
    {
        $v = (int) $this->get('session_idle_minutes');
        return $v >= 5 && $v <= 120 ? $v : 30;
    }

    /** @return array{loan_period_days:int,max_active_loans:int,max_renewals:int,hold_shelf_days:int} */
    public function policy(): array
    {
        if ($this->policy === null) {
            $row = $this->app->db->one('SELECT loan_period_days, max_active_loans, max_renewals, hold_shelf_days FROM library_policy WHERE id = 1');
            $this->policy = $row === null
                ? ['loan_period_days' => 14, 'max_active_loans' => 5, 'max_renewals' => 2, 'hold_shelf_days' => 3]
                : [
                    'loan_period_days' => (int) $row['loan_period_days'],
                    'max_active_loans' => (int) $row['max_active_loans'],
                    'max_renewals' => (int) $row['max_renewals'],
                    'hold_shelf_days' => (int) $row['hold_shelf_days'],
                ];
        }
        return $this->policy;
    }

    /** @return array<string,mixed>|null the policy row with updated_at / updated_by name */
    public function policyMeta(): ?array
    {
        return $this->app->db->one(
            'SELECT p.updated_at, u.full_name AS updated_by_name FROM library_policy p LEFT JOIN users u ON u.id = p.updated_by WHERE p.id = 1'
        );
    }

    /**
     * Save the policy (permission policy.update) and write POLICY_UPDATE with old and new values (FR-S01).
     * @param array{loan_period_days:int,max_active_loans:int,max_renewals:int,hold_shelf_days:int} $new
     * @throws ValidationException when a value is outside its range
     */
    public function updatePolicy(Actor $actor, array $new): void
    {
        $actor->require('policy.update');
        $errors = [];
        foreach (self::POLICY_BOUNDS as $k => [$min, $max]) {
            if (!isset($new[$k]) || $new[$k] < $min || $new[$k] > $max) {
                $errors[$k] = t('Enter a whole number from {min} to {max}.', ['min' => $min, 'max' => $max]);
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->app->db->tx(function () use ($actor, $new): void {
            $old = $this->app->db->one('SELECT loan_period_days, max_active_loans, max_renewals, hold_shelf_days FROM library_policy WHERE id = 1 FOR UPDATE');
            $this->app->db->exec(
                'INSERT INTO library_policy (id, loan_period_days, max_active_loans, max_renewals, hold_shelf_days, updated_at, updated_by)
                 VALUES (1, :a, :b, :c, :d, now(), :u)
                 ON CONFLICT (id) DO UPDATE SET loan_period_days = :a, max_active_loans = :b, max_renewals = :c, hold_shelf_days = :d, updated_at = now(), updated_by = :u',
                ['a' => $new['loan_period_days'], 'b' => $new['max_active_loans'], 'c' => $new['max_renewals'], 'd' => $new['hold_shelf_days'], 'u' => $actor->userId]
            );
            $this->app->make(AuditService::class)->record($actor, 'POLICY_UPDATE', 'Library policy changed', [
                'entity' => 'library_policy', 'id' => 1,
                'details' => ['old' => $old, 'new' => $new],
            ]);
        });
        $this->policy = null;
    }

    /**
     * Save system settings (permission settings.system) and write SETTINGS_UPDATE (FR-S02).
     * @param array<string,string> $new keys: library_name, contact_email, card_footer, session_idle_minutes
     */
    public function updateSystem(Actor $actor, array $new): void
    {
        $actor->require('settings.system');
        $this->app->db->tx(function () use ($actor, $new): void {
            $old = $this->all();
            $changed = [];
            foreach (['library_name', 'contact_email', 'card_footer', 'session_idle_minutes'] as $k) {
                if (!array_key_exists($k, $new)) {
                    continue;
                }
                $this->app->db->exec(
                    'INSERT INTO system_settings (key, value, updated_at, updated_by) VALUES (:k, :v, now(), :u)
                     ON CONFLICT (key) DO UPDATE SET value = :v, updated_at = now(), updated_by = :u',
                    ['k' => $k, 'v' => $new[$k], 'u' => $actor->userId]
                );
                if (($old[$k] ?? '') !== $new[$k]) {
                    $changed[$k] = ['old' => $old[$k] ?? '', 'new' => $new[$k]];
                }
            }
            $this->app->make(AuditService::class)->record($actor, 'SETTINGS_UPDATE', 'System settings changed', [
                'entity' => 'system_settings',
                'details' => ['changed' => $changed],
            ]);
        });
        $this->settings = null;
    }
}
