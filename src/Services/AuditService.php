<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\AuditException;
use App\Repositories\AuditRepository;

/**
 * AuditService
 * =========================================================
 * Central audit trail.
 *
 * Write side:  log() — best-effort, NEVER throws. Failures are
 *              written to php-errors.log. This matches the
 *              precedent set by AuthService::recordAttempt()
 *              (login_attempts), so a broken audit table can
 *              never block a real business operation.
 *
 * Read side:   list() + count() + distinctModules() for the
 *              /audit list page. These DO throw AuditException
 *              on bad date filters so the route can flash an
 *              error and redirect.
 *
 * Usage from services:
 *     $this->audit->log($actorId, 'users', 'user.create', $newId,
 *                       "Created user '{$username}'");
 *
 * The null actor (userId = 0) is recorded as a system action
 * (user_id = null). Use sparingly — only for genuinely system-
 * triggered events.
 * =========================================================
 */
final class AuditService
{
    private Database $db;
    private AuditRepository $repo;

    public function __construct(
        ?AuditRepository $repo = null,
        ?Database $db = null
    ) {
        $this->db   = $db ?? Database::instance();
        $this->repo = $repo ?? new AuditRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Write
    // -----------------------------------------------------------------

    /**
     * Record one audit entry. Best-effort — never throws.
     *
     * If the insert fails for any reason (bad column length, DB
     * down, table missing in a test env), the error is logged
     * and the caller proceeds as if the audit was recorded. The
     * business operation that triggered this call is NOT rolled
     * back — audit is a side channel.
     *
     * @param int    $actorUserId  authenticated user; 0 = system
     * @param string $module       'users' | 'roles' | 'settings' | 'payments'
     *                             | 'reservations' | 'housekeeping' | 'auth' | ...
     * @param string $action       'user.create' | 'payment.refund' | 'login' | ...
     * @param ?int   $recordId     the id of the entity this action affected
     *                             (or null for actions with no single entity)
     * @param string $description  human summary, max 255 chars
     */
    public function log(
        int $actorUserId,
        string $module,
        string $action,
        ?int $recordId = null,
        string $description = ''
    ): void {
        try {
            $this->repo->insertLog(
                $actorUserId > 0 ? $actorUserId : null,
                $module,
                $action,
                $recordId,
                $description !== '' ? $description : null
            );
        } catch (\Throwable $e) {
            $this->logFailureToFile($e, $module, $action);
        }
    }

    // -----------------------------------------------------------------
    // Reads (for /audit page)
    // -----------------------------------------------------------------

    /**
     * Filtered list. Validates dates, normalizes filters.
     *
     * @param array<string,mixed> $filters  raw $_GET
     * @param int                 $page     1-based
     * @param int                 $perPage  rows per page (default 50)
     * @return array{items:array<int,array<string,mixed>>, total:int, page:int, per_page:int, pages:int}
     * @throws AuditException on invalid date format / range
     */
    public function list(array $filters, int $page = 1, int $perPage = 50, bool $includeAuth = true): array
    {
        $clean                 = $this->normalizeFilters($filters);
        $clean['include_auth'] = $includeAuth;

        $page    = max(1, $page);
        $perPage = max(1, min(200, $perPage));

        $items = $this->repo->listFiltered($clean, $page, $perPage);
        $total = $this->repo->countFiltered($clean);

        $pages = $total > 0 ? (int) ceil($total / $perPage) : 1;

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => $pages,
        ];
    }

    /**
     * Distinct module names present in the table.
     * Used by the /audit view's module dropdown.
     *
     * @return array<int,string>
     */
    public function distinctModules(bool $includeAuth = true): array
    {
        return $this->repo->distinctModules($includeAuth);
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * Normalize and validate the filter array from $_GET.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     * @throws AuditException
     */
    private function normalizeFilters(array $filters): array
    {
        $user = isset($filters['user_id']) ? (int) $filters['user_id'] : 0;
        $out  = ['user_id' => $user > 0 ? $user : null];

        $module = isset($filters['module']) ? trim((string) $filters['module']) : '';
        if ($module !== '') {
            $out['module'] = $module;
        }

        $action = isset($filters['action']) ? trim((string) $filters['action']) : '';
        if ($action !== '') {
            $out['action'] = $action;
        }

        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $out['q'] = $q;
        }

        $from = isset($filters['date_from']) ? trim((string) $filters['date_from']) : '';
        $to   = isset($filters['date_to'])   ? trim((string) $filters['date_to'])   : '';

        if ($from !== '' && !$this->isValidDate($from)) {
            throw new AuditException('invalid_date');
        }
        if ($to !== '' && !$this->isValidDate($to)) {
            throw new AuditException('invalid_date');
        }
        if ($from !== '' && $to !== '' && strtotime($from) > strtotime($to)) {
            throw new AuditException('invalid_range');
        }

        if ($from !== '') { $out['date_from'] = $from; }
        if ($to   !== '') { $out['date_to']   = $to;   }

        return $out;
    }

    /**
     * Strict Y-m-d check.
     */
    private function isValidDate(string $date): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /**
     * Best-effort file log so a broken audit table doesn't vanish
     * silently. Uses the same path as public/index.php's catch-all.
     */
    private function logFailureToFile(
        \Throwable $e,
        string $module,
        string $action
    ): void {
        try {
            $dir = defined('LOG_PATH') ? LOG_PATH : sys_get_temp_dir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents(
                $dir . '/php-errors.log',
                '[' . date('Y-m-d H:i:s') . '] audit.write_failed'
                    . " module={$module} action={$action} "
                    . get_class($e) . ': ' . $e->getMessage() . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (\Throwable) {
            // Nothing more we can do — audit failure is best-effort.
        }
    }
}
