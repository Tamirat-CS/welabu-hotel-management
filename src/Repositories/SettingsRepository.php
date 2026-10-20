<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * SettingsRepository
 * =========================================================
 * Data access for the `settings` table.
 *
 * Storage shape:
 *   id, setting_key (unique, varchar 60), setting_value (text),
 *   setting_type (string|int|decimal|bool|json),
 *   updated_by (users.id, nullable), updated_at (timestamp)
 *
 * Reads mirror the `setting()` helper in includes/helpers.php:
 *   - string   → raw text
 *   - int      → int
 *   - decimal  → float
 *   - bool     → bool
 *   - json     → decoded array
 *
 * Writes always set updated_by + updated_at via $setMany().
 * =========================================================
 */
final class SettingsRepository extends Repository
{
    protected string $table = 'settings';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'setting_key',
        'setting_value',
        'setting_type',
        'updated_by',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'setting_key ASC';

    /**
     * Settings grouped by their first prefix segment.
     * `hotel.*` → 'hotel', `tax.*` → 'tax', etc.
     *
     * @var array<string,string>
     */
    public const GROUPS = [
        'hotel'       => 'settings.hotel_section',
        'currency'    => 'settings.currency_section',
        'tax'         => 'settings.tax_section',
        'checkin'     => 'settings.booking_section',
        'checkout'    => 'settings.booking_section',
        'reservation' => 'settings.prefixes_section',
        'invoice'     => 'settings.prefixes_section',
        'payment'     => 'settings.prefixes_section',
        'guest'       => 'settings.prefixes_section',
    ];

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * All settings as raw rows (typed by `setting_type` already cast).
     *
     * @return array<string,array<string,mixed>>   keyed by setting_key
     */
    public function allTyped(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, setting_key, setting_value, setting_type, updated_by, updated_at
               FROM settings
              ORDER BY setting_key ASC'
        );

        $out = [];
        foreach ($rows as $r) {
            $key  = (string) $r['setting_key'];
            $raw  = $r['setting_value'];
            $type = (string) ($r['setting_type'] ?? 'string');

            $out[$key] = [
                'id'            => (int) $r['id'],
                'key'           => $key,
                'value'         => $this->castValue($raw, $type),
                'raw'           => (string) ($raw ?? ''),
                'type'          => $type,
                'updated_by'    => $r['updated_by'] !== null ? (int) $r['updated_by'] : null,
                'updated_at'    => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /**
     * Settings grouped by their section (hotel, tax, prefixes, …).
     * Each entry retains the typed shape from allTyped().
     *
     * @return array<int,array{
     *   group_key:string,
     *   label_key:string,
     *   items:array<string,array<string,mixed>>
     * }>
     */
    public function allGrouped(): array
    {
        $flat = $this->allTyped();

        $bucket = [];
        foreach ($flat as $key => $row) {
            $prefix = explode('.', $key, 2)[0];
            $groupLabel = self::GROUPS[$prefix] ?? 'settings.group_other';
            $bucket[$groupLabel][] = $row;
        }

        // Deterministic order: hotel → currency → tax → booking → prefixes
        $order = [
            'settings.hotel_section',
            'settings.currency_section',
            'settings.tax_section',
            'settings.booking_section',
            'settings.prefixes_section',
            'settings.group_other',
        ];

        $out = [];
        foreach ($order as $labelKey) {
            if (!isset($bucket[$labelKey])) {
                continue;
            }
            // Deterministic order inside a group (by key asc — already sorted)
            $items = [];
            foreach ($bucket[$labelKey] as $row) {
                $items[(string) $row['key']] = $row;
            }
            $out[] = [
                'group_key' => $this->groupKeyFromLabel($labelKey),
                'label_key' => $labelKey,
                'items'     => $items,
            ];
        }
        return $out;
    }

    /**
     * Fetch a single setting by key (typed).
     *
     * @return array<string,mixed>|null
     */
    public function findByKey(string $key): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT id, setting_key, setting_value, setting_type, updated_by, updated_at
               FROM settings
              WHERE setting_key = ?
              LIMIT 1',
            [$key]
        );
        if ($row === null) {
            return null;
        }
        $raw  = $row['setting_value'];
        $type = (string) ($row['setting_type'] ?? 'string');

        return [
            'id'         => (int) $row['id'],
            'key'        => (string) $row['setting_key'],
            'value'      => $this->castValue($raw, $type),
            'raw'        => (string) ($raw ?? ''),
            'type'       => $type,
            'updated_by' => $row['updated_by'] !== null ? (int) $row['updated_by'] : null,
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Update multiple settings atomically.
     *
     * Each entry in $pairs must be keyed by an EXISTING setting_key.
     * Unknown keys cause a failure BEFORE any write happens.
     *
     * @param array<string,string> $pairs     setting_key => new raw value (as string)
     * @param int                  $actorId
     * @return int number of rows that actually changed
     * @throws \RuntimeException if any key is unknown
     */
    public function setMany(array $pairs, int $actorId): int
    {
        if ($pairs === []) {
            return 0;
        }

        // Validate all keys exist first — all-or-nothing.
        $knownKeys = array_flip(array_column(
            $this->db->fetchAll('SELECT setting_key FROM settings'),
            'setting_key'
        ));

        $unknown = [];
        foreach (array_keys($pairs) as $k) {
            if (!isset($knownKeys[$k])) {
                $unknown[] = $k;
            }
        }
        if ($unknown !== []) {
            throw new \RuntimeException(
                'Unknown setting keys: ' . implode(', ', $unknown)
            );
        }

        $changed = 0;

        $this->db->transaction(function () use ($pairs, $actorId, &$changed): void {
            foreach ($pairs as $key => $newValue) {
                $before = $this->db->fetchOne(
                    'SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1',
                    [$key]
                );
                $oldValue = $before !== null ? (string) ($before['setting_value'] ?? '') : '';

                if ($oldValue === $newValue) {
                    continue; // no change → don't touch updated_by / updated_at
                }

                $this->db->execute(
                    'UPDATE settings
                        SET setting_value = ?,
                            updated_by    = ?,
                            updated_at    = NOW()
                      WHERE setting_key = ?',
                    [$newValue, $actorId, $key]
                );
                $changed++;
            }
        });

        return $changed;
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    /**
     * Cast a raw DB value according to setting_type.
     * Mirrors `setting()` in includes/helpers.php exactly.
     */
    private function castValue(mixed $raw, string $type): mixed
    {
        return match ($type) {
            'int'     => (int) $raw,
            'decimal' => (float) $raw,
            'bool'    => (bool) $raw,
            'json'    => is_string($raw) ? (json_decode($raw, true) ?? null) : null,
            default   => $raw,
        };
    }

    /**
     * Reverse of GROUPS lookup — used to give each group a stable identifier
     * in the view (e.g. 'hotel', 'tax') without the label.
     */
    private function groupKeyFromLabel(string $labelKey): string
    {
        return match ($labelKey) {
            'settings.hotel_section'    => 'hotel',
            'settings.currency_section' => 'currency',
            'settings.tax_section'      => 'tax',
            'settings.booking_section'  => 'booking',
            'settings.prefixes_section' => 'prefixes',
            default                     => 'other',
        };
    }
}
