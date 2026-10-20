<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\SettingsException;
use App\Repositories\SettingsRepository;

/**
 * SettingsService
 * =========================================================
 * Business logic for the settings page.
 *
 * Responsibilities:
 *   - Load + group settings for the form
 *   - Validate POST input against per-key rules
 *   - Convert form strings to DB raw values
 *   - Call repository to write atomically
 *   - Surface field-level errors via SettingsException::fieldErrors
 *
 * Cache note: setting() caches per-request. This service writes
 * to the DB and returns; the caller MUST redirect (flash + 302)
 * so the next request reads fresh values. The service does NOT
 * call setting() after a write.
 * =========================================================
 */
final class SettingsService
{
    private SettingsRepository $repo;
    private Database $db;

    public function __construct(?SettingsRepository $repo = null, ?Database $db = null)
    {
        $this->db   = $db ?? Database::instance();
        $this->repo = $repo ?? new SettingsRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * Flat list of settings keyed by setting_key, typed.
     *
     * @return array<string,array<string,mixed>>
     */
    public function all(): array
    {
        return $this->repo->allTyped();
    }

    /**
     * Settings grouped by section for the form view.
     *
     * @return array<int,array{
     *   group_key:string,
     *   label_key:string,
     *   items:array<string,array<string,mixed>>
     * }>
     */
    public function grouped(): array
    {
        return $this->repo->allGrouped();
    }

    // -----------------------------------------------------------------
    // Write
    // -----------------------------------------------------------------

    /**
     * Validate + persist settings from a POST payload.
     *
     * Only keys present in $input AND in the DB will be written.
     * Unknown keys in $input are silently ignored — the DB is the
     * source of truth for what settings exist. Callers can't inject
     * new keys via the form.
     *
     * @param array<string,mixed> $input    raw $_POST
     * @param int                 $actorId  user performing the save
     * @return array{ok:bool, changed:int}
     * @throws SettingsException on validation failure
     */
    public function save(array $input, int $actorId): array
    {
        // Known keys from the DB
        $known = $this->repo->allTyped();

        $fieldErrors = [];
        $pairs       = [];

        foreach ($known as $key => $row) {
            // Only accept keys actually sent by the form
            if (!array_key_exists($key, $input)) {
                continue;
            }

            $type  = (string) $row['type'];
            $raw   = $input[$key];

            // Validate + normalize; on error, collect and continue
            $result = $this->validateAndNormalize($key, $raw, $type);
            if ($result['error'] !== null) {
                $fieldErrors[$key] = $result['error'];
                continue;
            }
            $pairs[$key] = $result['value'];
        }

        if ($fieldErrors !== []) {
            throw new SettingsException(
                'invalid_input',
                $fieldErrors,
                'Settings validation failed on ' . count($fieldErrors) . ' field(s).'
            );
        }

        if ($pairs === []) {
            return ['ok' => true, 'changed' => 0];
        }

        $changed = $this->repo->setMany($pairs, $actorId);
        return ['ok' => true, 'changed' => $changed];
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    /**
     * Validate one field and return its normalized DB-string value.
     *
     * @return array{error:?string, value:string}
     */
    private function validateAndNormalize(string $key, mixed $raw, string $type): array
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        // Per-key rules (a superset of the generic type rules)
        switch ($key) {
            case 'hotel.name':
                if ($value === '' || strlen($value) > 60) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'hotel.email':
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return $this->err($key);
                }
                if (strlen($value) > 120) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'hotel.phone':
                if (strlen($value) > 20) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'currency.code':
                if (!preg_match('/^[A-Z]{3}$/', strtoupper($value))) {
                    return $this->err('settings.err_currency_code');
                }
                return $this->ok(strtoupper($value));

            case 'currency.symbol':
                if ($value === '' || strlen($value) > 5) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'tax.vat_percent':
            case 'tax.service_percent':
                if (!is_numeric($value)) {
                    return $this->err('settings.err_percent_range');
                }
                $n = (float) $value;
                if ($n < 0.0 || $n > 100.0) {
                    return $this->err('settings.err_percent_range');
                }
                // Preserve 2 decimals as DB expects decimal(5,2)-ish
                return $this->ok(number_format($n, 2, '.', ''));

            case 'checkin.time':
            case 'checkout.time':
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                    return $this->err('settings.err_time_format');
                }
                return $this->ok($value);

            case 'reservation.prefix':
            case 'invoice.prefix':
            case 'payment.prefix':
            case 'guest.prefix':
                if (!preg_match('/^[A-Z][A-Z0-9\-]{0,9}$/', $value)) {
                    return $this->err('settings.err_prefix');
                }
                return $this->ok($value);
        }

        // Generic per-type validation for any other keys
        return $this->validateGeneric($key, $value, $type);
    }

    /**
     * Fallback validation for keys we haven't explicitly handled.
     * Ensures the raw string can round-trip through the stored type.
     *
     * @return array{error:?string, value:string}
     */
    private function validateGeneric(string $key, string $value, string $type): array
    {
        switch ($type) {
            case 'int':
                if ($value !== '' && !preg_match('/^-?\d+$/', $value)) {
                    return $this->err($key);
                }
                return $this->ok($value === '' ? '0' : $value);

            case 'decimal':
                if ($value !== '' && !is_numeric($value)) {
                    return $this->err($key);
                }
                return $this->ok($value === '' ? '0' : $value);

            case 'bool':
                $v = strtolower($value);
                return $this->ok(in_array($v, ['1', '0', 'true', 'false', 'on', 'off', 'yes', 'no'], true)
                    ? (in_array($v, ['1', 'true', 'on', 'yes'], true) ? '1' : '0')
                    : '0');

            case 'json':
                if ($value !== '') {
                    json_decode($value);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        return $this->err($key);
                    }
                }
                return $this->ok($value);

            default: // string
                if (strlen($value) > 500) {
                    return $this->err($key);
                }
                return $this->ok($value);
        }
    }

    /**
     * @return array{error:string, value:string}
     */
    private function err(string $key): array
    {
        // If the "key" is already a translation key, use it as-is.
        // Otherwise map to the generic invalid-input label.
        $msg = str_contains($key, '.')
            ? ('settings.err_' . str_replace('.', '_', $key))
            : $key;
        return ['error' => $msg, 'value' => ''];
    }

    /**
     * @return array{error:null, value:string}
     */
    private function ok(string $value): array
    {
        return ['error' => null, 'value' => $value];
    }
}
