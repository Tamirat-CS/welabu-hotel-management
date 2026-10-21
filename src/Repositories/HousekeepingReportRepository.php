<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * HousekeepingReportRepository
 * =========================================================
 * Date-range aggregates for the housekeeping report page.
 *
 * Every method takes ($from, $to) as 'YYYY-MM-DD' strings and
 * returns plain arrays ready for HousekeepingReportService to
 * assemble.
 *
 * Extends nothing — pure aggregate queries across
 * housekeeping_tasks, rooms, users.
 *
 * All date filtering uses housekeeping_tasks.created_at, so the
 * report answers "tasks requested in the period", not "tasks
 * completed in the period". Completed-task metrics additionally
 * require completed_at IS NOT NULL.
 * =========================================================
 */
final class HousekeepingReportRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // =================================================================
    // KPI aggregates
    // =================================================================

    /**
     * Headline metrics for the range.
     *
     * @return array{
     *   total_cleaning_tasks:int,
     *   completed_cleanings:int,
     *   avg_cleaning_minutes:?float,
     *   total_inspections:int,
     *   inspections_approved:int,
     *   inspections_rejected:int,
     *   pass_rate:?float
     * }
     */
    public function summary(string $from, string $to): array
    {
        $cleaning = $this->db->fetchOne(
            "SELECT
                COUNT(*) AS total,
                COUNT(CASE WHEN status IN ('done','verified') AND completed_at IS NOT NULL THEN 1 END) AS completed,
                AVG(CASE WHEN status IN ('done','verified') AND completed_at IS NOT NULL
                         THEN TIMESTAMPDIFF(MINUTE, created_at, completed_at)
                    END) AS avg_minutes
               FROM housekeeping_tasks
              WHERE task_type = 'cleaning'
                AND DATE(created_at) BETWEEN ? AND ?",
            [$from, $to]
        );

        $inspections = $this->db->fetchOne(
            "SELECT
                COUNT(*) AS total,
                COUNT(CASE WHEN status IN ('done','verified') AND (notes IS NULL OR notes NOT LIKE 'REJECTED:%') THEN 1 END) AS approved,
                COUNT(CASE WHEN status IN ('done','verified') AND notes LIKE 'REJECTED:%' THEN 1 END) AS rejected
               FROM housekeeping_tasks
              WHERE task_type = 'inspection'
                AND DATE(created_at) BETWEEN ? AND ?",
            [$from, $to]
        );

        $totalTasks     = (int) ($cleaning['total']     ?? 0);
        $completedTasks = (int) ($cleaning['completed'] ?? 0);
        $avgMinutes     = $cleaning['avg_minutes'] !== null
            ? round((float) $cleaning['avg_minutes'], 1)
            : null;

        $totalInsp     = (int) ($inspections['total']    ?? 0);
        $approved      = (int) ($inspections['approved'] ?? 0);
        $rejected      = (int) ($inspections['rejected'] ?? 0);
        $passRate      = ($approved + $rejected) > 0
            ? round(($approved / ($approved + $rejected)) * 100, 1)
            : null;

        return [
            'total_cleaning_tasks'  => $totalTasks,
            'completed_cleanings'   => $completedTasks,
            'avg_cleaning_minutes'  => $avgMinutes,
            'total_inspections'     => $totalInsp,
            'inspections_approved'  => $approved,
            'inspections_rejected'  => $rejected,
            'pass_rate'             => $passRate,
        ];
    }

    // =================================================================
    // Per-housekeeper throughput
    // =================================================================

    /**
     * Task counts per housekeeper (assigned_to) in the range.
     *
     * @return array<int,array{
     *   user_id:int,
     *   full_name:string,
     *   cleanings_done:int,
     *   inspections_done:int,
     *   rejections_given:int
     * }>
     */
    public function byHousekeeper(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT u.id AS user_id,
                    u.full_name,
                    COUNT(CASE WHEN t.task_type = 'cleaning' AND t.status IN ('done','verified') THEN 1 END) AS cleanings_done,
                    COUNT(CASE WHEN t.task_type = 'inspection' AND t.status IN ('done','verified') THEN 1 END) AS inspections_done,
                    COUNT(CASE WHEN t.task_type = 'inspection' AND t.notes LIKE 'REJECTED:%' THEN 1 END) AS rejections_given
               FROM housekeeping_tasks t
               JOIN users u ON u.id = t.assigned_to
              WHERE DATE(t.created_at) BETWEEN ? AND ?
              GROUP BY u.id, u.full_name
              HAVING cleanings_done + inspections_done + rejections_given > 0
              ORDER BY cleanings_done DESC, inspections_done DESC, u.full_name ASC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'user_id'           => (int) $r['user_id'],
                'full_name'         => (string) $r['full_name'],
                'cleanings_done'    => (int) $r['cleanings_done'],
                'inspections_done'  => (int) $r['inspections_done'],
                'rejections_given'  => (int) $r['rejections_given'],
            ];
        }, $rows);
    }

    // =================================================================
    // Cleaning time distribution (by room)
    // =================================================================

    /**
     * Per-room cleaning-time statistics (min/avg/max minutes).
     * Only counts completed cleaning tasks (completed_at IS NOT NULL).
     *
     * @return array<int,array{
     *   room_id:int,
     *   room_number:string,
     *   task_count:int,
     *   avg_minutes:int,
     *   min_minutes:int,
     *   max_minutes:int
     * }>
     */
    public function cleaningTimeByRoom(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT r.id AS room_id,
                    r.room_number,
                    COUNT(t.id) AS task_count,
                    ROUND(AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.completed_at))) AS avg_minutes,
                    MIN(TIMESTAMPDIFF(MINUTE, t.created_at, t.completed_at))         AS min_minutes,
                    MAX(TIMESTAMPDIFF(MINUTE, t.created_at, t.completed_at))         AS max_minutes
               FROM housekeeping_tasks t
               JOIN rooms r ON r.id = t.room_id
              WHERE t.task_type = 'cleaning'
                AND t.status IN ('done','verified')
                AND t.completed_at IS NOT NULL
                AND DATE(t.created_at) BETWEEN ? AND ?
              GROUP BY r.id, r.room_number
              ORDER BY avg_minutes DESC, r.room_number ASC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'room_id'     => (int) $r['room_id'],
                'room_number' => (string) $r['room_number'],
                'task_count'  => (int) $r['task_count'],
                'avg_minutes' => (int) $r['avg_minutes'],
                'min_minutes' => (int) $r['min_minutes'],
                'max_minutes' => (int) $r['max_minutes'],
            ];
        }, $rows);
    }

    // =================================================================
    // Aging dirty rooms (live state — NOT date-scoped)
    // =================================================================

    /**
     * Rooms currently in 'dirty' or 'cleaning' HK status, sorted by
     * how long the active task has been open. Rooms with no active
     * task are still listed (age = null) so ops can see them.
     *
     * @return array<int,array{
     *   room_id:int,
     *   room_number:string,
     *   housekeeping_status:string,
     *   task_id:?int,
     *   task_created_at:?string,
     *   assigned_to_name:?string,
     *   age_hours:?int
     * }>
     */
    public function agingDirtyRooms(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT r.id AS room_id,
                    r.room_number,
                    r.housekeeping_status,
                    t.id           AS task_id,
                    t.created_at   AS task_created_at,
                    u.full_name    AS assigned_to_name,
                    TIMESTAMPDIFF(HOUR, t.created_at, NOW()) AS age_hours
               FROM rooms r
               LEFT JOIN housekeeping_tasks t
                      ON t.room_id = r.id
                     AND t.status IN ('pending','in_progress')
               LEFT JOIN users u ON u.id = t.assigned_to
              WHERE r.housekeeping_status IN ('dirty','cleaning')
              ORDER BY
                CASE WHEN t.created_at IS NULL THEN 1 ELSE 0 END ASC,
                age_hours DESC,
                r.room_number ASC"
        );

        return array_map(static function (array $r): array {
            return [
                'room_id'              => (int) $r['room_id'],
                'room_number'          => (string) $r['room_number'],
                'housekeeping_status'  => (string) $r['housekeeping_status'],
                'task_id'              => $r['task_id'] !== null ? (int) $r['task_id'] : null,
                'task_created_at'      => $r['task_created_at'] !== null ? (string) $r['task_created_at'] : null,
                'assigned_to_name'     => $r['assigned_to_name'] !== null ? (string) $r['assigned_to_name'] : null,
                'age_hours'            => $r['age_hours'] !== null ? (int) $r['age_hours'] : null,
            ];
        }, $rows);
    }

    // =================================================================
    // Top rejection reasons
    // =================================================================

    /**
     * Grouped rejection reasons in the range.
     * Strips the leading "REJECTED:" prefix and any trailing " | ..." suffix
     * that was appended when a task was reopened.
     *
     * IMPORTANT: TRIM() wraps the WHOLE expression, not just the inner
     * substring. Otherwise the space before the "|" survives the split,
     * producing reasons like "Bed not made properly " (trailing space).
     *
     * @return array<int,array{reason:string,count:int}>
     */
    public function topRejectionReasons(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT TRIM(
                        SUBSTRING_INDEX(
                            SUBSTRING(notes, LOCATE('REJECTED:', notes) + 9),
                            '|',
                            1
                        )
                    ) AS reason,
                    COUNT(*) AS cnt
               FROM housekeeping_tasks
              WHERE task_type = 'inspection'
                AND notes LIKE 'REJECTED:%'
                AND DATE(created_at) BETWEEN ? AND ?
              GROUP BY reason
              HAVING reason <> ''
              ORDER BY cnt DESC, reason ASC
              LIMIT 10",
            [$from, $to]
        );

                return array_map(static function (array $r): array {
            return [
                'reason' => (string) $r['reason'],
                'count'  => (int) ($r['cnt'] ?? 0),
            ];
        }, $rows);
    }
}
