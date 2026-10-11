<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Validator
 * =========================================================
 * Minimal, dependency-free form validator.
 *
 * Rule naming:
 *   max:N    — NUMERIC maximum (value must be <= N)
 *   min:N    — NUMERIC minimum (value must be >= N)
 *   maxlen:N — STRING length maximum (mb_strlen <= N)
 *   minlen:N — STRING length minimum (mb_strlen >= N)
 *
 * Rule parameter parsing:
 *   Most rules take a single param after ':'. The only rule
 *   that takes a comma-separated list is `in:a,b,c`. Regex
 *   rules DO NOT split on commas — the pattern may contain
 *   commas inside {} quantifiers like {4,19}.
 *
 * Other rules:
 *   required, string, integer, numeric, boolean, email, date,
 *   after:FIELD, before:FIELD, in:a,b,c, regex:/pattern/,
 *   unique:table,column[,ignore_id], exists:table,column, same:FIELD
 * =========================================================
 */
final class Validator
{
    /**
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
                $error = self::applyRule((string) $field, $value, $rule, $data);
                if ($error !== null) {
                    $errors[(string) $field] = $error;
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
        // Split the rule name from its argument (only the first ':')
        $colonPos = strpos($rule, ':');
        if ($colonPos === false) {
            $name = $rule;
            $raw  = '';
        } else {
            $name = substr($rule, 0, $colonPos);
            $raw  = substr($rule, $colonPos + 1);
        }

        // Only these rules accept a comma-separated list of params.
        // Everything else treats the whole arg as a single value.
        $listRules = ['in', 'not_in'];
        $params = ($raw === '')
            ? []
            : (in_array($name, $listRules, true)
                ? explode(',', $raw)
                : [$raw]);

        return match ($name) {
            'required' => self::ruleRequired($value),
            'string'   => self::ruleString($value),
            'integer'  => self::ruleInteger($value),
            'numeric'  => self::ruleNumeric($value),
            'boolean'  => self::ruleBoolean($value),
            'min'      => self::ruleMinNumeric($value, $params[0] ?? '0'),
            'max'      => self::ruleMaxNumeric($value, $params[0] ?? '0'),
            'minlen'   => self::ruleMinLength($value, $params[0] ?? '0'),
            'maxlen'   => self::ruleMaxLength($value, $params[0] ?? '0'),
            'email'    => self::ruleEmail($value),
            'date'     => self::ruleDate($value),
            'after'    => self::ruleAfter($value, $params[0] ?? '', $data),
            'before'   => self::ruleBefore($value, $params[0] ?? '', $data),
            'in'       => self::ruleIn($value, $params),
            'regex'    => self::ruleRegex($value, $params[0] ?? ''),
            'unique'   => self::ruleUniqueList($value, $raw),
            'exists'   => self::ruleExistsList($value, $raw),
            'same'     => self::ruleSame($value, $params[0] ?? '', $data),
            default    => null,
        };
    }

    // -----------------------------------------------------------------
    // Base rules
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
            return null;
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

    // -----------------------------------------------------------------
    // Numeric min / max
    // -----------------------------------------------------------------

    private static function ruleMinNumeric(mixed $value, string $min): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        if ((float) $value < (float) $min) {
            return t('validation.min_value', ['min' => $min]);
        }
        return null;
    }

    private static function ruleMaxNumeric(mixed $value, string $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        if ((float) $value > (float) $max) {
            return t('validation.max_value', ['max' => $max]);
        }
        return null;
    }

    // -----------------------------------------------------------------
    // String length min / max
    // -----------------------------------------------------------------

    private static function ruleMinLength(mixed $value, string $min): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return t('validation.invalid');
        }
        if (mb_strlen($value) < (int) $min) {
            return t('validation.min_length', ['min' => $min]);
        }
        return null;
    }

    private static function ruleMaxLength(mixed $value, string $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return t('validation.invalid');
        }
        if (mb_strlen($value) > (int) $max) {
            return t('validation.max_length', ['max' => $max]);
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Format rules
    // -----------------------------------------------------------------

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

    /**
     * Run a regex. The pattern is expected to include its delimiters
     * (e.g. "/^...$/"). Commas inside the pattern are preserved.
     */
    private static function ruleRegex(mixed $value, string $pattern): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return t('validation.invalid');
        }
        if ($pattern === '') {
            return null;
        }

        // First, test the pattern against an empty string.
        // If it's syntactically bad, preg_match returns false.
        $test = @preg_match($pattern, '');
        if ($test === false) {
            // Bad pattern — silently skip so it doesn't block the user
            return null;
        }

        if (!preg_match($pattern, $value)) {
            return t('validation.invalid');
        }
        return null;
    }

    /**
     * unique:table,column[,ignore_id]
     * This rule DOES split on commas — the syntax is intentionally
     * comma-separated.
     */
    private static function ruleUniqueList(mixed $value, string $raw): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($raw === '') {
            return null;
        }

        $parts = explode(',', $raw);
        $table = $parts[0] ?? '';
        $column = $parts[1] ?? '';
        $ignoreId = $parts[2] ?? null;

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

    /**
     * exists:table,column
     */
    private static function ruleExistsList(mixed $value, string $raw): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($raw === '') {
            return null;
        }

        $parts = explode(',', $raw);
        $table = $parts[0] ?? '';
        $column = $parts[1] ?? '';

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

    private static function assertSafeIdentifier(string $identifier): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new \InvalidArgumentException(
                "Unsafe SQL identifier in Validator rule: {$identifier}"
            );
        }
    }
}
