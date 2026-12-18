<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Form;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\ValidationException;
use Ulms\Repository\UserQuery;
use Ulms\Service\SettingsService;

/** Library policy (Policy board) and system settings (SystemSettings board). */
final class SettingsController extends Controller
{
    private const STYLES = ['m-accounts.css'];
    private const SCRIPTS = ['m-accounts.js'];

    private function settings(): SettingsService
    {
        return $this->app->make(SettingsService::class);
    }

    /** Library policy: editable for the Library Manager, view only for the System Admin. */
    public function policy(Request $r): Response
    {
        return $this->policyPage();
    }

    /** @param array<string,mixed> $extra */
    private function policyPage(?Form $f = null, ?ValidationException $e = null): Response
    {
        $s = $this->settings();
        $editable = can('policy.update');
        $data = [
            'title' => $editable ? 'Library policy' : 'Settings', 'page' => 'settings', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS,
            'policy' => $s->policy(), 'meta' => $s->policyMeta(), 'editable' => $editable,
            'changes' => $this->policyChanges(), 'has_system' => can('settings.system'),
        ];
        if ($f !== null) {
            return $this->invalid('settings/policy', $data, $f);
        }
        return $this->view('settings/policy', $data);
    }

    public function policyUpdate(Request $r): Response
    {
        $this->actor->require('policy.update');
        $f = Form::from($r);
        $new = [];
        foreach (SettingsService::POLICY_BOUNDS as $key => [$min, $max]) {
            $label = ['loan_period_days' => 'Loan period', 'max_active_loans' => 'Books at once', 'max_renewals' => 'Renewals per loan', 'hold_shelf_days' => 'Hold shelf'][$key];
            $new[$key] = $f->int($key, t($label), $min, $max);
        }
        if (!$f->ok()) {
            return $this->policyPage($f);
        }
        $this->settings()->updatePolicy($this->actor, $new);
        return $this->done('/settings/policy', t('Policy saved. New values apply from the next check-out or renewal.'));
    }

    public function system(Request $r): Response
    {
        return $this->view('settings/system', $this->systemData());
    }

    /** @return array<string,mixed> */
    private function systemData(): array
    {
        $s = $this->settings();
        return [
            'title' => 'Settings', 'page' => 'settings', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS,
            'values' => $s->all(), 'policy' => $s->policy(),
        ];
    }

    public function systemUpdate(Request $r): Response
    {
        $this->actor->require('settings.system');
        $f = Form::from($r);
        $name = $f->text('library_name', 'Library name', 1, 100);
        $contact = (string) $f->optional('contact_email', 'Contact email', 254);
        if ($contact !== '' && (filter_var($contact, FILTER_VALIDATE_EMAIL) === false || !preg_match('/^[\x21-\x7E]+$/', $contact))) {
            $f->error('contact_email', t('Enter a valid email address.'));
        }
        $footer = $f->text('card_footer', 'Library card footer text', 1, 80);
        $idle = $f->int('session_idle_minutes', t('Sign out after'), 5, 120);
        if (!$f->ok()) {
            return $this->invalid('settings/system', $this->systemData(), $f);
        }
        $this->settings()->updateSystem($this->actor, [
            'library_name' => $name, 'contact_email' => $contact, 'card_footer' => $footer, 'session_idle_minutes' => (string) $idle,
        ]);
        return $this->done('/settings/system', t('Settings saved.'));
    }

    /** @return list<array{when:string,who:string,text:string}> */
    private function policyChanges(): array
    {
        $labels = ['loan_period_days' => 'the loan period', 'max_active_loans' => 'books at once', 'max_renewals' => 'renewals per loan', 'hold_shelf_days' => 'the hold shelf'];
        $out = [];
        foreach ($this->app->make(UserQuery::class)->recentPolicyChanges(5) as $row) {
            $d = json_decode((string) $row['details'], true);
            $parts = [];
            foreach ($labels as $k => $label) {
                $o = $d['old'][$k] ?? null;
                $n = $d['new'][$k] ?? null;
                if ($o !== null && $n !== null && (int) $o !== (int) $n) {
                    $parts[] = t('changed {what} from {old} to {new}', ['what' => t($label), 'old' => $o, 'new' => $n]);
                } elseif ($o === null && $n !== null) {
                    $parts[] = t('set {what} to {new}', ['what' => t($label), 'new' => $n]);
                }
            }
            $out[] = ['when' => fmt_date((string) $row['occurred_at']), 'who' => (string) ($row['full_name'] ?? t('System')), 'text' => $parts === [] ? t('saved the policy without changes') : implode(', ', $parts)];
        }
        return $out;
    }
}
