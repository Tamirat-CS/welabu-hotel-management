<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * MaintenanceRepository
 * =========================================================
 * Data access for the `maintenance_reports` table.
 *
 * Lifecycle:
 *   open → in_progress → resolved
 *                    ↘ cancelled
 *
 * Priority: low | normal | high | urgent
 * =========================================================
 */
final class MaintenanceRepository extends Repository
{
    protected string $table = 'maintenance_reports';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'room_id',
        'description',
        'priority',
        'status',
        'reported_by',
        'resolved_by',
        'resolved_at',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'created_at DESC';

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const STATUSES   = ['open', 'in_progress', 'resolved', 'cancelled'];

    // -----------------------------------------------------------------
    // Lifecycle
    // -----------------------------------------------------------------

    /**
     * File a new maintenance report.
     *
     * @return int New report id
     */
    public function file(
        int $roomId,
        string $description,
        string $priority,
        int $reportedBy
    ): int {
        return $this->insert([
            'room_id'     => $roomId,
            'description' => $description,
            'priority'    => $priority,
            'status'      => 'open',
            'reported_by' => $reportedBy,
        ]);
    }

    /**
     * Transition a report to 'in_progress'.
     */
    public function startProgress(int $id): void
    {
        $this->db->execute(
            "UPDATE maintenance_reports
                SET status = 'in_progress'
              WHERE id = ?
                AND status = 'open'",
            [$id]
        );
    }

    /**
     * Mark a report resolved.
     */
    public function resolve(int $id, int $resolvedBy): void
    {
        $this->db->execute(
            "UPDATE maintenance_reports
                SET status      = 'resolved',
                    resolved_by = ?,
                    resolved_at = ?
              WHERE id = ?
                AND status IN ('open', 'in_progress')",
            [$resolvedBy, date('Y-m-d H:i:s'), $id]
        );
    }

    /**
     * Cancel a report (rarely used; requires reason in notes).
     */
    public function cancel(int $id, int $cancelledBy): void
    {
        $this->db->execute(
            "UPDATE maintenance_reports
                SET status      = 'cancelled',
                    resolved_by = ?,
                    resolved_at = ?
              WHERE id = ?
                AND status IN ('open', 'in_progress')",
            [$cancelledBy, date('Y-m-d H:i:s'), $id]
        );
    }

    // -----------------------------------------------------------------
    // Queries
    // -----------------------------------------------------------------

    /**
     * One report with room + user context.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithRelations(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT m.*,
                    r.room_number,
                    r.status AS room_status,
                    reporter.full_name AS reported_by_name,
                    resolver.full_name AS resolved_by_name
               FROM maintenance_reports m
               JOIN rooms r        ON r.id  = m.room_id
               LEFT JOIN users reporter ON reporter.id = m.reported_by
               LEFT JOIN users resolver ON resolver.id = m.resolved_by
              WHERE m.id = ?
              LIMIT 1',
            [$id]
        );
    }

    /**
     * Paginated list with optional filters.
     *
     * @param array<string,mixed> $filters  status, priority, room_id, q
     * @return array<int,array<string,mixed>>
     */
    public function listWithFilters(array $filters = [], int $limit = 100): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $sql = 'SELECT m.*,
                       r.room_number,
                       reporter.full_name AS reported_by_name,
                       resolver.full_name AS resolved_by_name
                  FROM maintenance_reports m
                  JOIN rooms r        ON r.id  = m.room_id
                  LEFT JOIN users reporter ON reporter.id = m.reported_by
                  LEFT JOIN users resolver ON resolver.id = m.resolved_by
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY
                   CASE m.status
                     WHEN \'open\'        THEN 1
                     WHEN \'in_progress\' THEN 2
                     WHEN \'resolved\'    THEN 3
                     WHEN \'cancelled\'   THEN 4
                     ELSE 5
                   END,
                   CASE m.priority
                     WHEN \'urgent\' THEN 1
                     WHEN \'high\'   THEN 2
                     WHEN \'normal\' THEN 3
                     WHEN \'low\'    THEN 4
                     ELSE 5
                   END,
                   m.created_at DESC
                 LIMIT ' . (int) $limit;

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Currently open or in-progress report for a room, if any.
     *
     * @return array<string,mixed>|null
     */
    public function openForRoom(int $roomId): ?array
    {
        return $this->db->fetchOne(
            "SELECT *
               FROM maintenance_reports
              WHERE room_id = ?
                AND status IN ('open', 'in_progress')
              ORDER BY created_at DESC
              LIMIT 1",
            [$roomId]
        );
    }

    /**
     * Room ids that currently have an open/in-progress report.
     * Handy to decorate the HK board.
     *
     * @return array<int,int>
     */
    public function roomsWithOpenReports(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT room_id
               FROM maintenance_reports
              WHERE status IN ('open', 'in_progress')"
        );

        return array_map(static fn (array $r): int => (int) $r['room_id'], $rows);
    }

    /**
     * Counts by status (for KPI display).
     *
     * @return array<string,int>
     */
    public function statusCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS cnt
               FROM maintenance_reports
              GROUP BY status'
        );

        $out = ['open' => 0, 'in_progress' => 0, 'resolved' => 0, 'cancelled' => 0];
        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['cnt'];
        }
        return $out;
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $filters
     * @return array{0:array<int,string>,1:array<int,mixed>}
     */
    private function buildWhere(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[]  = 'm.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['priority']) && in_array($filters['priority'], self::PRIORITIES, true)) {
            $where[]  = 'm.priority = ?';
            $params[] = (string) $filters['priority'];
        }
        if (!empty($filters['room_id'])) {
            $where[]  = 'm.room_id = ?';
            $params[] = (int) $filters['room_id'];
        }
        if (!empty($filters['q'])) {
            $where[]  = '(m.description LIKE ? OR r.room_number LIKE ?)';
            $like     = '%' . $filters['q'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        return [$where, $params];
    }
}
