<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * Server-side input handling (SEC-09): trim, NFC, drop control characters, lower-case email,
 * then validate length and shape. Collect errors per field; the controller re-renders the form
 * with status 422 (HT-04) and old() keeps what was typed (UI-09, never passwords).
 */
final class Form
{
    /** @var array<string,string> */
    private array $errors = [];
    /** @var array<string,string> */
    private array $values = [];

    /** @param array<string,mixed> $input */
    public function __construct(private array $input)
    {
    }

    public static function from(Request $r): self
    {
        return new self($r->post);
    }

    /** Trim, NFC-normalise and strip control characters (newlines and tabs only when $multiline). */
    public static function clean(string $s, bool $multiline = false): string
    {
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        }
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_C);
            if (is_string($n)) {
                $s = $n;
            }
        }
        $s = $multiline
            ? (string) preg_replace('/[^\P{C}\n\t]+/u', '', str_replace("\r\n", "\n", $s))
            : (string) preg_replace('/\p{C}+/u', '', $s);
        return trim($s);
    }

    private function rawString(string $name): string
    {
        $v = $this->input[$name] ?? '';
        return is_string($v) ? $v : '';
    }

    public function error(string $name, string $message): void
    {
        $this->errors[$name] ??= $message;
    }

    public function text(string $name, string $label, int $min = 1, int $max = 100, bool $multiline = false): string
    {
        $v = self::clean($this->rawString($name), $multiline);
        $this->values[$name] = $v;
        $len = mb_strlen($v);
        if ($len === 0 && $min > 0) {
            $this->error($name, t('This field is required.'));
        } elseif ($len > 0 && ($len < $min || $len > $max)) {
            $this->error($name, $min <= 1
                ? t('{label} must be at most {max} characters.', ['label' => $label, 'max' => $max])
                : t('{label} must be {min} to {max} characters.', ['label' => $label, 'min' => $min, 'max' => $max]));
        }
        return $v;
    }

    /** Optional text: empty is allowed and becomes null. */
    public function optional(string $name, string $label, int $max = 100, bool $multiline = false): ?string
    {
        $v = self::clean($this->rawString($name), $multiline);
        $this->values[$name] = $v;
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v) > $max) {
            $this->error($name, t('{label} must be at most {max} characters.', ['label' => $label, 'max' => $max]));
        }
        return $v;
    }

    public function email(string $name = 'email', string $label = 'Email'): string
    {
        $v = mb_strtolower(self::clean($this->rawString($name)));
        $this->values[$name] = $v;
        if ($v === '') {
            $this->error($name, t('This field is required.'));
        } elseif (mb_strlen($v) > 254 || filter_var($v, FILTER_VALIDATE_EMAIL) === false || !preg_match('/^[\x21-\x7E]+$/', $v)) {
            $this->error($name, t('Enter a valid email address.'));
        }
        return $v;
    }

    /** @param list<string> $allowed */
    public function enum(string $name, array $allowed, bool $required = true): ?string
    {
        $v = self::clean($this->rawString($name));
        $this->values[$name] = $v;
        if ($v === '') {
            if ($required) {
                $this->error($name, t('This field is required.'));
            }
            return null;
        }
        if (!in_array($v, $allowed, true)) {
            $this->error($name, t('Choose one of the listed values.'));
            return null;
        }
        return $v;
    }

    public function int(string $name, string $label, int $min, int $max, bool $required = true): ?int
    {
        $v = self::clean($this->rawString($name));
        $this->values[$name] = $v;
        if ($v === '') {
            if ($required) {
                $this->error($name, t('This field is required.'));
            }
            return null;
        }
        if (preg_match('/^-?\d{1,9}$/', $v) !== 1 || (int) $v < $min || (int) $v > $max) {
            $this->error($name, t('{label} must be a whole number from {min} to {max}.', ['label' => $label, 'min' => $min, 'max' => $max]));
            return null;
        }
        return (int) $v;
    }

    /** A real calendar date in YYYY-MM-DD. */
    public function date(string $name, bool $required = true): ?string
    {
        $v = self::clean($this->rawString($name));
        $this->values[$name] = $v;
        if ($v === '') {
            if ($required) {
                $this->error($name, t('This field is required.'));
            }
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 1900 || (int) $d->format('Y') > 2200) {
            $this->error($name, t('Enter a date as YYYY-MM-DD.'));
            return null;
        }
        return $v;
    }

    /** Reason for a sensitive action: 10 to 1000 characters (FR-A15). */
    public function reason(string $name = 'reason'): string
    {
        $v = self::clean($this->rawString($name), true);
        $this->values[$name] = $v;
        $len = mb_strlen($v);
        if ($len < 10 || $len > 1000) {
            $this->error($name, t('Enter a reason of 10 to 1000 characters.'));
        }
        return $v;
    }

    /** Password fields are not trimmed or normalised and are never put back into the form. */
    public function password(string $name): string
    {
        return $this->rawString($name);
    }

    /** Raw string for fields that need no validation (e.g. a search box already handled elsewhere). */
    public function raw(string $name): string
    {
        return self::clean($this->rawString($name));
    }

    /** @return list<string> values of a list field such as roles[] */
    public function list(string $name): array
    {
        $v = $this->input[$name] ?? [];
        return is_array($v) ? array_values(array_filter(array_map(static fn ($x) => is_string($x) ? self::clean($x) : '', $v), static fn ($x) => $x !== '')) : [];
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** What to show again in the form (no passwords). @return array<string,string> */
    public function old(): array
    {
        $o = $this->values;
        foreach (array_keys($o) as $k) {
            if (stripos($k, 'password') !== false) {
                unset($o[$k]);
            }
        }
        return $o;
    }

    /** @throws ValidationException when any field failed. */
    public function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}
