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
 * Audited since Phase 26: save() records a settings.update entry
 * with the list of keys that actually changed.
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
    private AuditService $audit;

    public function __construct(
        ?SettingsRepository $repo = null,
        ?Database $db = null,
        ?AuditService $audit = null
    ) {
        $this->db    = $db ?? Database::instance();
        $this->repo  = $repo ?? new SettingsRepository($this->db);
        $this->audit = $audit ?? new AuditService(null, $this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * @return array<string,array<string,mixed>>
     */
    public function all(): array
    {
        return $this->repo->allTyped();
    }

    /**
     * @return array<int,array<string,mixed>>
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
     * @param array<string,mixed> $input
     * @param int                 $actorId
     * @return array{ok:bool, changed:int}
     * @throws SettingsException
     */
    public function save(array $input, int $actorId): array
    {
        $known = $this->repo->allTyped();

        $fieldErrors = [];
        $pairs       = [];
        $changedKeys = [];

        foreach ($known as $key => $row) {
            if (!array_key_exists($key, $input)) {
                continue;
            }

            $type  = (string) $row['type'];
            $raw   = $input[$key];

            $result = $this->validateAndNormalize($key, $raw, $type);
            if ($result['error'] !== null) {
                $fieldErrors[$key] = $result['error'];
                continue;
            }

            $newValue = $result['value'];
            $pairs[$key] = $newValue;

            if ((string) $row['raw'] !== $newValue) {
                $changedKeys[] = $key;
            }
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

        if ($changed > 0) {
            $list = $changedKeys !== [] ? implode(', ', $changedKeys) : '(unchanged)';
            $this->audit->log(
                $actorId,
                'settings',
                'settings.update',
                null,
                "Updated settings: {$list}"
            );
        }

        return ['ok' => true, 'changed' => $changed];
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    /**
     * @return array{error:?string, value:string}
     */
    private function validateAndNormalize(string $key, mixed $raw, string $type): array
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        switch ($key) {
            case 'hotel.name':
                if ($value === '' || mb_strlen($value) > 60) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'hotel.email':
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return $this->err($key);
                }
                if (mb_strlen($value) > 120) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'hotel.phone':
                if (mb_strlen($value) > 20) {
                    return $this->err($key);
                }
                return $this->ok($value);

            case 'currency.code':
                if (!preg_match('/^[A-Z]{3}$/', strtoupper($value))) {
                    return $this->err('settings.err_currency_code');
                }
                return $this->ok(strtoupper($value));

            case 'currency.symbol':
                if ($value === '' || mb_strlen($value) > 5) {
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

        return $this->validateGeneric($key, $value, $type);
    }

    /**
     * @return array{error:?string, value:string}
     */
    private function validateGeneric(string $key, string $value, string $type): array
    {
        switch ($type) {
            case 'int':
                if ($value !== '' && !preg_match('/^-?\d+$/', $value)) {
                    return $this->err('settings.err_invalid_input');
                }
                return $this->ok($value === '' ? '0' : $value);

            case 'decimal':
                if ($value !== '' && !is_numeric($value)) {
                    return $this->err('settings.err_invalid_input');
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
                        return $this->err('settings.err_invalid_input');
                    }
                }
                return $this->ok($value);

            default:
                if (mb_strlen($value) > 500) {
                    return $this->err('settings.err_invalid_input');
                }
                return $this->ok($value);
        }
    }

    /**
     * @return array{error:string, value:string}
     */
    private function err(string $key): array
    {
        if (str_starts_with($key, 'settings.')) {
            return ['error' => $key, 'value' => ''];
        }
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
