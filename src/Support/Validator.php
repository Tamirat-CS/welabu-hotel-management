<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Validator
 * =========================================================
 * Minimal, dependency-free form validator.
 *
 * Usage:
 *   $result = Validator::validate($_POST, [
 *       'room_number' => ['required', 'max:10', 'unique:rooms,room_number'],
 *       'floor_id'    => ['required', 'integer', 'exists:floors,id'],
 *       'status'      => ['required', 'in:available,reserved,occupied'],
 *   ]);
 *
 *   if (!$result['valid']) {
 *       // $result['errors'] = ['room_number' => '...', 'floor_id' => '...']
 *   }
 *
 * Supported rules:
 *   required                 — non-empty after trim
 *   string                   — is a string
 *   integer                  — is an integer (or integer string)
 *   numeric                  — is numeric (int or float)
 *   min:N                    — numeric: value >= N; string: length >= N
 *   max:N                    — numeric: value <= N; string: length <= N
 *   email                    — filter_var FILTER_VALIDATE_EMAIL
 *   date                     — strtotime() parses successfully
 *   after:FIELD              — date is strictly after another field
 *   before:FIELD             — date is strictly before another field
 *   in:a,b,c                 — value in list
 *   regex:/pattern/          — value matches regex
 *   unique:table,column[,ignore_id]  — no other row has this value
 *   exists:table,column      — some row has this value
 *   same:FIELD               — value equals another field's value
 *   boolean                  — value is '1', '0', 1, 0, true, false
 *
 * Errors use translation keys via t() so they appear in the user's language.
 * =========================================================
 */
final class Validator
{
    /**
     * Validate $data against $rules.
     *
     * @param array<string,mixed>              $data
     * @param array<string,array<int,string>>  $rules
     * @return array{valid:bool, errors:array<string,string>}
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;

            foreach ($fieldRules as $rule) {
                $error = self::applyRule($field, $value, $rule, $data);
                if ($error !== null) {
                    // Keep the first error per field so the message is clear.
                    $errors[$field] = $error;
                    break;
                }
            }
        }

        return [
            'valid'  => $errors === [],
            'errors' => $errors,
        ];
    }

    // -----------------------------------------------------------------
    // Rule dispatch
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $data
     */
    private static function applyRule(
        string $field,
        mixed $value,
        string $rule,
        array $data
    ): ?string {
        // Split 'name:param1,param2' into name and params
        $parts  = explode(':', $rule, 2);
        $name   = $parts[0];
        $params = isset($parts[1]) ? explode(',', $parts[1]) : [];

        return match ($name) {
            'required' => self::ruleRequired($value),
            'string'   => self::ruleString($value),
            'integer'  => self::ruleInteger($value),
            'numeric'  => self::ruleNumeric($value),
            'boolean'  => self::ruleBoolean($value),
            'min'      => self::ruleMin($value, $params[0] ?? '0', $field),
            'max'      => self::ruleMax($value, $params[0] ?? '0', $field),
            'email'    => self::ruleEmail($value),
            'date'     => self::ruleDate($value),
            'after'    => self::ruleAfter($value, $params[0] ?? '', $data),
            'before'   => self::ruleBefore($value, $params[0] ?? '', $data),
            'in'       => self::ruleIn($value, $params),
            'regex'    => self::ruleRegex($value, $params[0] ?? ''),
            'unique'   => self::ruleUnique($value, $params[0] ?? '', $params[1] ?? '', $params[2] ?? null),
            'exists'   => self::ruleExists($value, $params[0] ?? '', $params[1] ?? ''),
            'same'     => self::ruleSame($value, $params[0] ?? '', $data),
            default    => null, // unknown rules silently ignored (log in dev if needed)
        };
    }

    // -----------------------------------------------------------------
    // Individual rules — return null on success, translated message on failure
    // -----------------------------------------------------------------

    private static function ruleRequired(mixed $value): ?string
    {
        if ($value === null) {
            return t('validation.required');
        }
        if (is_string($value) && trim($value) === '') {
            return t('validation.required');
        }
        if (is_array($value) && $value === []) {
            return t('validation.required');
        }
        return null;
    }

    private static function ruleString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null; // 'required' handles emptiness
        }
        if (!is_string($value)) {
            return t('validation.invalid');
        }
        return null;
    }

    private static function ruleInteger(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
            return t('validation.numeric');
        }
        return null;
    }

    private static function ruleNumeric(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return t('validation.numeric');
        }
        return null;
    }

    private static function ruleBoolean(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (in_array($value, [true, false, 1, 0, '1', '0', 'true', 'false'], true)) {
            return null;
        }
        return t('validation.invalid');
    }

    private static function ruleMin(mixed $value, string $min, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            if ((float) $value < (float) $min) {
                return t('validation.min_value', ['min' => $min]);
            }
        } elseif (is_string($value)) {
            if (mb_strlen($value) < (int) $min) {
                return t('validation.min_length', ['min' => $min]);
            }
        }
        return null;
    }

    private static function ruleMax(mixed $value, string $max, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            if ((float) $value > (float) $max) {
                return t('validation.max_value', ['max' => $max]);
            }
        } elseif (is_string($value)) {
            if (mb_strlen($value) > (int) $max) {
                return t('validation.max_length', ['max' => $max]);
            }
        }
        return null;
    }

    private static function ruleEmail(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return t('validation.email');
        }
        return null;
    }

    private static function ruleDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || strtotime($value) === false) {
            return t('validation.date');
        }
        return null;
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function ruleAfter(mixed $value, string $otherField, array $data): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $other = $data[$otherField] ?? null;
        if (!is_string($other) || strtotime($other) === false) {
            return null;
        }
        if (!is_string($value) || strtotime($value) === false) {
            return t('validation.date');
        }
        if (strtotime($value) <= strtotime($other)) {
            return t('validation.date_after');
        }
        return null;
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function ruleBefore(mixed $value, string $otherField, array $data): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $other = $data[$otherField] ?? null;
        if (!is_string($other) || strtotime($other) === false) {
            return null;
        }
        if (!is_string($value) || strtotime($value) === false) {
            return t('validation.date');
        }
        if (strtotime($value) >= strtotime($other)) {
            return t('validation.date_before');
        }
        return null;
    }

    /**
     * @param array<int,string> $allowed
     */
    private static function ruleIn(mixed $value, array $allowed): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!in_array((string) $value, $allowed, true)) {
            return t('validation.in');
        }
        return null;
    }

    private static function ruleRegex(mixed $value, string $pattern): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return t('validation.invalid');
        }
        // The pattern is expected to be a full regex like '/^\+?[0-9]+$/'
        if (@preg_match($pattern, '') === false) {
            return null; // invalid pattern — don't fail the user
        }
        if (!preg_match($pattern, $value)) {
            return t('validation.invalid');
        }
        return null;
    }

    private static function ruleUnique(
        mixed $value,
        string $table,
        string $column,
        ?string $ignoreId
    ): ?string {
        if ($value === null || $value === '') {
            return null;
        }
        if ($table === '' || $column === '') {
            return null;
        }

        self::assertSafeIdentifier($table);
        self::assertSafeIdentifier($column);

        $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?";
        $params = [$value];

        if ($ignoreId !== null && $ignoreId !== '') {
            $sql .= ' AND id <> ?';
            $params[] = (int) $ignoreId;
        }

        $count = (int) Database::instance()->fetchValue($sql, $params, 0);

        return $count > 0 ? t('validation.unique') : null;
    }

    private static function ruleExists(mixed $value, string $table, string $column): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($table === '' || $column === '') {
            return null;
        }

        self::assertSafeIdentifier($table);
        self::assertSafeIdentifier($column);

        $count = (int) Database::instance()->fetchValue(
            "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?",
            [$value],
            0
        );

        return $count > 0 ? null : t('validation.exists');
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function ruleSame(mixed $value, string $otherField, array $data): ?string
    {
        $other = $data[$otherField] ?? null;
        if ($value !== $other) {
            return t('validation.password_mismatch');
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Safety
    // -----------------------------------------------------------------

    /**
     * Prevent SQL injection via table/column names in `unique`/`exists` rules.
     * Rule parameters come from the rules array we write ourselves, but
     * defense in depth costs nothing.
     */
    private static function assertSafeIdentifier(string $identifier): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new \InvalidArgumentException(
                "Unsafe SQL identifier in Validator rule: {$identifier}"
            );
        }
    }
}
