<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * HousekeepingTaskRepository
 * =========================================================
 * Data access for the `housekeeping_tasks` table.
 *
 * Records every HK status change and optional room assignment.
 * Used by the HK board for auditing and (later) reporting.
 *
 * Task types:   cleaning | inspection | turndown
 * Task status:  pending | in_progress | done | verified
 *
 * Result shape note: uses $timestamps=false because the table
 * has its own created_at / completed_at columns.
 * =========================================================
 */
final class HousekeepingTaskRepository extends Repository
{
    protected string $table = 'housekeeping_tasks';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'room_id',
        'task_type',
        'status',
        'assigned_to',
        'notes',
        'created_by',
        'completed_at',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'created_at DESC';

    /** Task types we recognize. */
    public const TYPES = ['cleaning', 'inspection', 'turndown'];

    /** Task statuses. */
    public const STATUSES = ['pending', 'in_progress', 'done', 'verified'];

    // -----------------------------------------------------------------
    // Logging
    // -----------------------------------------------------------------

    /**
     * Record a new HK task (usually triggered by a room status change).
     *
     * @return int New task id
     */
    public function logTask(
        int $roomId,
        string $taskType,
        string $status,
        int $createdBy,
        ?int $assignedTo = null,
        ?string $notes = null,
        ?string $completedAt = null
    ): int {
        return $this->insert([
            'room_id'      => $roomId,
            'task_type'    => $taskType,
            'status'       => $status,
            'assigned_to'  => $assignedTo,
            'notes'        => $notes,
            'created_by'   => $createdBy,
            'completed_at' => $completedAt,
        ]);
    }

    /**
     * Mark a task as completed now.
     */
    public function markDone(int $taskId): void
    {
        $this->db->execute(
            'UPDATE housekeeping_tasks
                SET status = ?, completed_at = ?
              WHERE id = ?',
            ['done', date('Y-m-d H:i:s'), $taskId]
        );
    }

    /**
     * Assign a task to a user (or clear it with null).
     */
    public function assign(int $taskId, ?int $userId): void
    {
        $this->db->execute(
            'UPDATE housekeeping_tasks SET assigned_to = ? WHERE id = ?',
            [$userId, $taskId]
        );
    }

    // -----------------------------------------------------------------
    // Queries
    // -----------------------------------------------------------------

    /**
     * Tasks for a specific room, most recent first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentForRoom(int $roomId, int $limit = 10): array
    {
        return $this->db->fetchAll(
            'SELECT t.*,
                    u.full_name AS assigned_to_name,
                    c.full_name AS created_by_name
               FROM housekeeping_tasks t
               LEFT JOIN users u ON u.id = t.assigned_to
               LEFT JOIN users c ON c.id = t.created_by
              WHERE t.room_id = ?
              ORDER BY t.created_at DESC
              LIMIT ' . (int) $limit,
            [$roomId]
        );
    }

    /**
     * The currently-active (not done/verified) task for a room, if any.
     *
     * @return array<string,mixed>|null
     */
    public function activeForRoom(int $roomId): ?array
    {
        return $this->db->fetchOne(
            "SELECT t.*,
                    u.full_name AS assigned_to_name
               FROM housekeeping_tasks t
               LEFT JOIN users u ON u.id = t.assigned_to
              WHERE t.room_id = ?
                AND t.status IN ('pending', 'in_progress')
              ORDER BY t.created_at DESC
              LIMIT 1",
            [$roomId]
        );
    }

    /**
     * All pending / in-progress tasks in the system.
     *
     * @return array<int,array<string,mixed>>
     */
    public function openTasks(int $limit = 50): array
    {
        return $this->db->fetchAll(
            "SELECT t.*,
                    r.room_number,
                    r.housekeeping_status,
                    u.full_name AS assigned_to_name
               FROM housekeeping_tasks t
               JOIN rooms r     ON r.id = t.room_id
               LEFT JOIN users u ON u.id = t.assigned_to
              WHERE t.status IN ('pending', 'in_progress')
              ORDER BY
                FIELD(t.status, 'in_progress', 'pending'),
                t.created_at ASC
              LIMIT " . (int) $limit
        );
    }

    /**
     * Count tasks of each status.
     *
     * @return array<string,int>
     */
    public function statusCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS cnt
               FROM housekeeping_tasks
              GROUP BY status'
        );

        $out = ['pending' => 0, 'in_progress' => 0, 'done' => 0, 'verified' => 0];
        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['cnt'];
        }
        return $out;
    }

    /**
     * Count tasks completed today (uses completed_at).
     */
    public function completedToday(): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*)
               FROM housekeeping_tasks
              WHERE status IN (\'done\', \'verified\')
                AND DATE(completed_at) = CURDATE()',
            [],
            0
        );
    }

    // -----------------------------------------------------------------
    // Phase 22 — workflow helpers
    // -----------------------------------------------------------------

    /**
     * Find a task by id, joined with room + assignee + creator.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $taskId): ?array
    {
        return $this->db->fetchOne(
            'SELECT t.*,
                    r.room_number,
                    r.housekeeping_status,
                    r.status AS room_status,
                    u.full_name  AS assigned_to_name,
                    c.full_name  AS created_by_name
               FROM housekeeping_tasks t
               JOIN rooms r       ON r.id = t.room_id
               LEFT JOIN users u  ON u.id = t.assigned_to
               LEFT JOIN users c  ON c.id = t.created_by
              WHERE t.id = ?
              LIMIT 1',
            [$taskId]
        );
    }

    /**
     * The most recent inspection task for a room, if any.
     *
     * @return array<string,mixed>|null
     */
    public function pendingInspectionForRoom(int $roomId): ?array
    {
        return $this->db->fetchOne(
            "SELECT t.*,
                    u.full_name AS assigned_to_name
               FROM housekeeping_tasks t
               LEFT JOIN users u ON u.id = t.assigned_to
              WHERE t.room_id = ?
                AND t.task_type = 'inspection'
              ORDER BY t.created_at DESC, t.id DESC
              LIMIT 1",
            [$roomId]
        );
    }

    /**
     * Mark an inspection task done, optionally appending a note.
     */
    public function completeInspection(int $taskId, ?string $notes = null): void
    {
        if ($notes !== null && $notes !== '') {
            $this->db->execute(
                "UPDATE housekeeping_tasks
                    SET status = 'done',
                        completed_at = ?,
                        notes = CONCAT(COALESCE(notes, ''), IF(notes IS NULL OR notes = '', '', ' | '), ?)
                  WHERE id = ?",
                [date('Y-m-d H:i:s'), $notes, $taskId]
            );
            return;
        }

        $this->db->execute(
            "UPDATE housekeeping_tasks
                SET status = 'done',
                    completed_at = ?
              WHERE id = ?",
            [date('Y-m-d H:i:s'), $taskId]
        );
    }

    /**
     * Reopen a finished task (used when an inspection is rejected).
     * Sets status back to 'pending', clears completed_at, appends note.
     */
    public function reopen(int $taskId, ?string $notes = null): void
    {
        if ($notes !== null && $notes !== '') {
            $this->db->execute(
                "UPDATE housekeeping_tasks
                    SET status = 'pending',
                        completed_at = NULL,
                        notes = CONCAT(COALESCE(notes, ''), IF(notes IS NULL OR notes = '', '', ' | '), ?)
                  WHERE id = ?",
                [$notes, $taskId]
            );
            return;
        }

        $this->db->execute(
            "UPDATE housekeeping_tasks
                SET status = 'pending',
                    completed_at = NULL
              WHERE id = ?",
            [$taskId]
        );
    }

    /**
     * Open tasks (pending/in_progress) assigned to a specific user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function myOpenTasks(int $userId, int $limit = 100): array
    {
        return $this->db->fetchAll(
            "SELECT t.*,
                    r.room_number,
                    r.housekeeping_status,
                    u.full_name AS assigned_to_name
               FROM housekeeping_tasks t
               JOIN rooms r      ON r.id = t.room_id
               LEFT JOIN users u ON u.id = t.assigned_to
              WHERE t.assigned_to = ?
                AND t.status IN ('pending', 'in_progress')
              ORDER BY
                FIELD(t.status, 'in_progress', 'pending'),
                t.created_at ASC
              LIMIT " . (int) $limit,
            [$userId]
        );
    }
}
