<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * AuditRepository
 * =========================================================
 * Data access for the `audit_logs` table.
 *
 * Columns:
 *   id, user_id, action, module, record_id, description,
 *   ip_address, user_agent, created_at
 *
 * The write side (`insert()`) is inherited from the base
 * Repository. This subclass adds:
 *   - insertLog() with description truncation + auto IP/UA
 *   - listFiltered() for the /audit page
 *   - countFiltered() for pagination
 *   - distinctModules() for the module dropdown
 * =========================================================
 */
final class AuditRepository extends Repository
{
    protected string $table = 'audit_logs';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'user_id',
        'action',
        'module',
        'record_id',
        'description',
        'ip_address',
        'user_agent',
    ];

    protected bool $timestamps  = false;
    protected bool $softDelete  = false;
    protected string $defaultOrder = 'id DESC';

    /** Max length of `description` column. */
    private const DESCRIPTION_MAX = 255;

    /** Max length of `user_agent` column. */
    private const USER_AGENT_MAX = 255;

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Insert one audit row. Callers are expected to pre-fill IP/UA if
     * they want them — otherwise they're read from $_SERVER.
     *
     * Description is truncated to 255 chars automatically.
     * A null user_id is allowed (system-initiated mutations).
     *
     * @return int new row id
     */
    public function insertLog(
        ?int $userId,
        string $module,
        string $action,
        ?int $recordId,
        ?string $description = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): int {
        $desc = $description !== null
            ? mb_substr($description, 0, self::DESCRIPTION_MAX)
            : null;

        $ipFinal = $ip ?? $this->clientIp();
        $uaFinal = $userAgent !== null
            ? mb_substr($userAgent, 0, self::USER_AGENT_MAX)
            : $this->clientUserAgent();

        return $this->insert([
            'user_id'     => $userId !== null && $userId > 0 ? $userId : null,
            'action'      => mb_substr($action, 0, 40),
            'module'      => mb_substr($module, 0, 40),
            'record_id'   => $recordId !== null && $recordId > 0 ? $recordId : null,
            'description' => $desc,
            'ip_address'  => $ipFinal !== '' ? mb_substr($ipFinal, 0, 45) : null,
            'user_agent'  => $uaFinal,
        ]);
    }

    // -----------------------------------------------------------------
    // Reads (for /audit list page)
    // -----------------------------------------------------------------

    /**
     * Filtered, paginated list for the /audit page.
     *
     * @param array{
     *   user_id?:?int,
     *   module?:string,
     *   action?:string,
     *   q?:string,
     *   date_from?:string,
     *   date_to?:string
     * } $filters
     * @return array<int,array<string,mixed>>
     */
    public function listFiltered(array $filters, int $page = 1, int $limit = 50): array
    {
        [$sql, $params] = $this->buildFilteredQuery($filters, selectList: true);

        $offset = max(0, ($page - 1) * $limit);
        $sql .= ' ORDER BY a.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Total row count for the same filters — used for pagination.
     *
     * @param array<string,mixed> $filters
     */
    public function countFiltered(array $filters): int
    {
        [$sql, $params] = $this->buildFilteredQuery($filters, selectList: false);
        return (int) $this->db->fetchValue($sql, $params, 0);
    }

    /**
     * Distinct module names present in audit_logs.
     * Used to build the module filter dropdown.
     *
     * @return array<int,string>
     */
    public function distinctModules(bool $includeAuth = true): array
    {
        $sql = $includeAuth
            ? 'SELECT DISTINCT module FROM audit_logs ORDER BY module ASC'
            : "SELECT DISTINCT module FROM audit_logs WHERE module <> 'auth' ORDER BY module ASC";
        $rows = $this->db->fetchAll($sql);
        return array_map(static fn (array $r): string => (string) $r['module'], $rows);
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string, 1:array<int,mixed>}
     */
    private function buildFilteredQuery(array $filters, bool $selectList): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['user_id']) && (int) $filters['user_id'] > 0) {
            $where[]  = 'a.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }

        if (!empty($filters['module']) && is_string($filters['module'])) {
            $where[]  = 'a.module = ?';
            $params[] = (string) $filters['module'];
        }

        if (!empty($filters['action']) && is_string($filters['action'])) {
            // Exact match on action (e.g. 'user.create')
            $where[]  = 'a.action = ?';
            $params[] = (string) $filters['action'];
        }

        if (!empty($filters['q']) && is_string($filters['q'])) {
            $where[]  = 'a.description LIKE ?';
            $params[] = '%' . $filters['q'] . '%';
        }

        if (!empty($filters['date_from']) && is_string($filters['date_from'])) {
            $where[]  = 'DATE(a.created_at) >= ?';
            $params[] = (string) $filters['date_from'];
        }

        if (!empty($filters['date_to']) && is_string($filters['date_to'])) {
            $where[]  = 'DATE(a.created_at) <= ?';
            $params[] = (string) $filters['date_to'];
        }

        if (array_key_exists('include_auth', $filters) && $filters['include_auth'] === false) {
            $where[] = "a.module <> 'auth'";
            $where[] = "a.action NOT IN ('login', 'logout', 'customer.login', 'customer.logout', 'user.password_change')";
        }

        $whereSql = $where !== [] ? (' WHERE ' . implode(' AND ', $where)) : '';

        if ($selectList) {
            $sql = 'SELECT a.id, a.user_id, a.action, a.module, a.record_id,'
                 . ' a.description, a.ip_address, a.user_agent, a.created_at,'
                 . ' u.full_name AS user_name'
                 . ' FROM audit_logs a'
                 . ' LEFT JOIN users u ON u.id = a.user_id'
                 . $whereSql;
        } else {
            $sql = 'SELECT COUNT(*) FROM audit_logs a' . $whereSql;
        }

        return [$sql, $params];
    }

    /**
     * Best-effort client IP from $_SERVER.
     */
    private function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    /**
     * Best-effort user agent from $_SERVER.
     */
    private function clientUserAgent(): ?string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
        if ($ua === null || $ua === '') {
            return null;
        }
        return mb_substr((string) $ua, 0, self::USER_AGENT_MAX);
    }
}
