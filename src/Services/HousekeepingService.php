<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\HousekeepingTaskRepository;
use App\Repositories\MaintenanceRepository;
use App\Repositories\RoomRepository;

/**
 * HousekeepingService
 * =========================================================
 * Business logic for the housekeeping module.
 *
 * Bridges the HK board UI with:
 *   - RoomRepository               (rooms.housekeeping_status)
 *   - HousekeepingTaskRepository   (audit trail)
 *   - MaintenanceRepository        (open maintenance flags)
 *
 * Result shape:
 *   ['ok' => bool, 'errors' => array<string,string>, ...extra]
 * =========================================================
 */
final class HousekeepingService
{
    private RoomRepository $rooms;
    private HousekeepingTaskRepository $tasks;
    private MaintenanceRepository $maintenance;
    private Database $db;

    public function __construct(
        ?RoomRepository $rooms = null,
        ?HousekeepingTaskRepository $tasks = null,
        ?MaintenanceRepository $maintenance = null
    ) {
        $this->db          = Database::instance();
        $this->rooms       = $rooms       ?? new RoomRepository($this->db);
        $this->tasks       = $tasks       ?? new HousekeepingTaskRepository($this->db);
        $this->maintenance = $maintenance ?? new MaintenanceRepository($this->db);
    }

    // =================================================================
    // Reads
    // =================================================================

    /**
     * Full HK board: rooms grouped by housekeeping_status,
     * each decorated with:
     *   - active_task (from housekeeping_tasks, or null)
     *   - has_open_maintenance (bool)
     *
     * @return array{
     *   dirty: array<int,array<string,mixed>>,
     *   cleaning: array<int,array<string,mixed>>,
     *   clean: array<int,array<string,mixed>>,
     *   inspected: array<int,array<string,mixed>>,
     *   totals: array<string,int>
     * }
     */
    public function getBoard(): array
    {
        // Fetch all active rooms with joined room-type/floor
        $rooms = $this->rooms->findAllWithRelations(['is_active' => 1]);

        // Rooms that currently have open maintenance reports
        $openMaint = array_flip($this->maintenance->roomsWithOpenReports());

        // Pre-fetch all currently-active tasks for these rooms in one query
        // (simple N+1 mitigation: one query, group in PHP)
        $activeTasks = [];
        if ($rooms !== []) {
            $rows = $this->db->fetchAll(
                "SELECT t.*, u.full_name AS assigned_to_name
                   FROM housekeeping_tasks t
                   LEFT JOIN users u ON u.id = t.assigned_to
                  WHERE t.status IN ('pending', 'in_progress')"
            );
            foreach ($rows as $row) {
                $rid = (int) $row['room_id'];
                // Keep the most recent per room (query returns all)
                if (!isset($activeTasks[$rid])) {
                    $activeTasks[$rid] = $row;
                }
            }
        }

        $grouped = [
            'dirty'     => [],
            'cleaning'  => [],
            'clean'     => [],
            'inspected' => [],
        ];

        foreach ($rooms as $room) {
            $rid  = (int) $room['id'];
            $hk   = (string) $room['housekeeping_status'];

            $room['active_task']         = $activeTasks[$rid] ?? null;
            $room['has_open_maintenance'] = isset($openMaint[$rid]);

            if (!isset($grouped[$hk])) {
                $grouped[$hk] = [];
            }
            $grouped[$hk][] = $room;
        }

        $totals = [];
        foreach ($grouped as $k => $list) {
            $totals[$k] = count($list);
        }

        return array_merge($grouped, ['totals' => $totals]);
    }

    /**
     * Recent activity: last N HK tasks system-wide.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentActivity(int $limit = 15): array
    {
        return $this->db->fetchAll(
            "SELECT t.*,
                    r.room_number,
                    u.full_name AS assigned_to_name,
                    c.full_name AS created_by_name
               FROM housekeeping_tasks t
               JOIN rooms r      ON r.id = t.room_id
               LEFT JOIN users u ON u.id = t.assigned_to
               LEFT JOIN users c ON c.id = t.created_by
              ORDER BY t.created_at DESC
              LIMIT " . (int) $limit
        );
    }

    /**
     * KPI metrics for the HK dashboard.
     *
     * @return array{
     *   total:int, dirty:int, cleaning:int, clean:int, inspected:int,
     *   open_tasks:int, completed_today:int
     * }
     */
    public function stats(): array
    {
        $counts = $this->rooms->statusCounts();
        $hkCounts = $this->db->fetchAll(
            "SELECT housekeeping_status, COUNT(*) AS cnt
               FROM rooms
              WHERE is_active = 1
              GROUP BY housekeeping_status"
        );

        $hk = ['dirty' => 0, 'cleaning' => 0, 'clean' => 0, 'inspected' => 0];
        $total = 0;
        foreach ($hkCounts as $row) {
            $s = (string) $row['housekeeping_status'];
            $hk[$s] = (int) $row['cnt'];
            $total += (int) $row['cnt'];
        }

        $taskCounts = $this->tasks->statusCounts();

        return [
            'total'           => $total,
            'dirty'           => $hk['dirty'],
            'cleaning'        => $hk['cleaning'],
            'clean'           => $hk['clean'],
            'inspected'       => $hk['inspected'],
            'open_tasks'      => $taskCounts['pending'] + $taskCounts['in_progress'],
            'completed_today' => $this->tasks->completedToday(),
        ];
    }

    /**
     * Housekeeping staff (role code = 'housekeeping') for dropdowns.
     *
     * @return array<int,array<string,mixed>>
     */
    public function staffOptions(): array
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.full_name, u.username
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE r.code = 'housekeeping'
                AND u.is_active = 1
                AND u.deleted_at IS NULL
              ORDER BY u.full_name ASC"
        );
    }

    // =================================================================
    // Writes
    // =================================================================

    /**
     * Change a room's housekeeping status.
     *
     * Side effects:
     *   - If new status is 'clean' or 'inspected', completes any active task.
     *   - If new status is 'dirty' or 'cleaning', opens a new 'cleaning' task.
     *
     * @return array{ok:bool,errors:array<string,string>,room:?array}
     */
    public function changeStatus(int $roomId, string $newStatus, int $actorId, ?string $notes = null): array
    {
        if (!in_array($newStatus, RoomService::HK_STATUSES, true)) {
            return [
                'ok'     => false,
                'errors' => ['housekeeping_status' => t('validation.in')],
                'room'   => null,
            ];
        }

        $room = $this->rooms->findById($roomId);
        if ($room === null) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('rooms.not_found')],
                'room'   => null,
            ];
        }

        $oldStatus = (string) $room['housekeeping_status'];

        // Update the room's HK status
        $this->rooms->update($roomId, ['housekeeping_status' => $newStatus]);

        // Log the transition
        if ($newStatus === 'clean' || $newStatus === 'inspected') {
            // Complete active task if any, else log a done task
            $active = $this->tasks->activeForRoom($roomId);
            if ($active !== null) {
                $this->tasks->markDone((int) $active['id']);
            } else {
                $this->tasks->logTask(
                    $roomId,
                    'cleaning',
                    'done',
                    $actorId,
                    null,
                    $notes,
                    date('Y-m-d H:i:s')
                );
            }
        } elseif ($newStatus === 'dirty' || $newStatus === 'cleaning') {
            // Only create a new task if none is active
            $active = $this->tasks->activeForRoom($roomId);
            if ($active === null) {
                $this->tasks->logTask(
                    $roomId,
                    'cleaning',
                    $newStatus === 'cleaning' ? 'in_progress' : 'pending',
                    $actorId,
                    null,
                    $notes
                );
            } else {
                // Update the existing active task's status accordingly
                $this->db->execute(
                    'UPDATE housekeeping_tasks SET status = ? WHERE id = ?',
                    [$newStatus === 'cleaning' ? 'in_progress' : 'pending', (int) $active['id']]
                );
            }
        }

        return [
            'ok'     => true,
            'errors' => [],
            'room'   => $this->rooms->findByIdWithRelations($roomId),
        ];
    }

    /**
     * Assign one or more rooms to a housekeeping staff member.
     * Creates or updates the active task per room.
     *
     * @param array<int,int> $roomIds
     * @return array{ok:bool,errors:array<string,string>,assigned:int}
     */
    public function assignBatch(array $roomIds, int $assignedTo, int $actorId): array
    {
        if ($roomIds === []) {
            return [
                'ok'       => false,
                'errors'   => ['_global' => t('validation.required')],
                'assigned' => 0,
            ];
        }

        // Validate the target staff member
        $staff = $this->db->fetchOne(
            "SELECT u.id
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?
                AND r.code = 'housekeeping'
                AND u.is_active = 1
                AND u.deleted_at IS NULL",
            [$assignedTo]
        );
        if ($staff === null) {
            return [
                'ok'       => false,
                'errors'   => ['assigned_to' => t('validation.exists')],
                'assigned' => 0,
            ];
        }

        $assigned = 0;
        foreach ($roomIds as $rid) {
            $rid = (int) $rid;
            if ($rid <= 0) { continue; }

            $room = $this->rooms->findById($rid);
            if ($room === null) { continue; }

            $active = $this->tasks->activeForRoom($rid);
            if ($active !== null) {
                $this->tasks->assign((int) $active['id'], $assignedTo);
            } else {
                // Open a new task with the assignment
                $this->tasks->logTask(
                    $rid,
                    'cleaning',
                    'pending',
                    $actorId,
                    $assignedTo,
                    null
                );
            }
            $assigned++;
        }

        return ['ok' => true, 'errors' => [], 'assigned' => $assigned];
    }

    /**
     * Unassign a room's active task.
     */
    public function unassign(int $roomId): array
    {
        $active = $this->tasks->activeForRoom($roomId);
        if ($active === null) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('common.no_results')],
            ];
        }

        $this->tasks->assign((int) $active['id'], null);
        return ['ok' => true, 'errors' => []];
    }
}
