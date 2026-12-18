<?php

declare(strict_types=1);

use Ulms\Core\App;
use Ulms\Core\Config;
use Ulms\Core\View;

/** Global template/controller helpers. Keep this file small: logic belongs in classes. */

function app(): App
{
    return App::get();
}

/** HTML-escape any scalar for output (SEC-08). The only way text reaches a page. */
function e(mixed $value): string
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        $value = $value ? '1' : '0';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Message catalogue (UI-02, NFR-19). Keys are either message codes (LOAN_LIMIT) or the English
 * text itself; a key that is missing from config/messages/*.php is returned as is.
 * Placeholders look like {max} and are replaced with the given values.
 *
 * @param array<string,scalar|null> $params
 */
function t(string $key, array $params = []): string
{
    static $catalogue = null;
    if ($catalogue === null) {
        // en.php is the core catalogue; every module may add its own config/messages/<module>.php
        $catalogue = [];
        $files = glob(ULMS_ROOT . '/config/messages/*.php') ?: [];
        sort($files, SORT_STRING);
        foreach ($files as $file) {
            $catalogue = array_replace($catalogue, (array) require $file);
        }
    }
    $text = $catalogue[$key] ?? $key;
    if ($params !== []) {
        $map = [];
        foreach ($params as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        $text = strtr($text, $map);
    }
    return $text;
}

/** Site-relative URL with an optional query string. Null and empty values are dropped. @param array<string,mixed> $query */
function url(string $path = '/', array $query = []): string
{
    $clean = [];
    foreach ($query as $k => $v) {
        if ($v === null || $v === '' || $v === false) {
            continue;
        }
        $clean[$k] = $v;
    }
    return $path . ($clean === [] ? '' : '?' . http_build_query($clean, '', '&', PHP_QUERY_RFC3986));
}

/** Versioned URL of a static file under public/ (SEC-12: cacheable because the name carries a version). */
function asset(string $path): string
{
    $file = ULMS_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '0';
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

/** Hidden CSRF input for every POST form (HT-02). */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(app()->session->csrfToken()) . '">';
}

/** Does the signed-in user hold this permission code? Hiding a button is never the only check (SRS 3.2). */
function can(string $permission): bool
{
    return app()->actor->can($permission);
}

/** Value to put back into a form field after a failed submit (UI-09). */
function old(string $name, mixed $default = ''): string
{
    $old = View::shared('old', []);
    return isset($old[$name]) ? (string) $old[$name] : (string) $default;
}

/** Error message for a field, or ''. */
function field_err(string $name): string
{
    $errors = View::shared('errors', []);
    return isset($errors[$name]) ? (string) $errors[$name] : '';
}

/** aria attributes that connect a field to its error message (UI-09). */
function aria_err(string $name, string $hintId = ''): string
{
    $ids = [];
    if (field_err($name) !== '') {
        $ids[] = 'err-' . $name;
    }
    if ($hintId !== '') {
        $ids[] = $hintId;
    }
    $out = field_err($name) !== '' ? ' aria-invalid="true"' : '';
    return $out . ($ids !== [] ? ' aria-describedby="' . e(implode(' ', $ids)) . '"' : '');
}

/** The red message under a field. */
function field_error_html(string $name): string
{
    $m = field_err($name);
    return $m === '' ? '' : '<div class="err" id="err-' . e($name) . '">' . e($m) . '</div>';
}

/** Date YYYY-MM-DD from a DB date or timestamp, in Kabul time for timestamps (UI-13). */
function fmt_date(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return strlen($value) === 10 ? $value : app()->clock->kabulDate($value);
}

/** Time YYYY-MM-DD HH:mm in Kabul time (UI-13). */
function fmt_dt(?string $value): string
{
    return $value === null || $value === '' ? '' : app()->clock->kabul($value);
}

/** Status badge: kind is ok | warn | bad | gray | blue (never colour alone, UI-08). */
function badge(string $text, string $kind = 'gray'): string
{
    return '<span class="bd ' . e($kind) . '">' . e($text) . '</span>';
}

/** Attribute helpers for selects/checkboxes. */
function selected(bool $on): string
{
    return $on ? ' selected' : '';
}

function checked(bool $on): string
{
    return $on ? ' checked' : '';
}

/** Pluralise a count with an English noun: plural(3, 'day') => "3 days". */
function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

/** Render a partial (a template without a layout) and return it as a string. @param array<string,mixed> $data */
function partial(string $name, array $data = []): string
{
    return View::partial($name, $data);
}

/** Library name shown in headers, cards, labels and reports (FR-S03). */
function library_name(): string
{
    return app()->make(\Ulms\Service\SettingsService::class)->libraryName();
}
