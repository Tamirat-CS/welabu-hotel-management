<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\HousekeepingException;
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
 *
 * Phase 22 adds an explicit task lifecycle:
 *   requestCleaning → startTask → completeCleaning → inspect / rejectInspection
 *
 * Mutating methods wrap their DB writes in $this->db->transaction(...)
 * so room + task state stays consistent.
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
        $rooms = $this->rooms->findAllWithRelations(['is_active' => 1]);

        $openMaint = array_flip($this->maintenance->roomsWithOpenReports());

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

            $room['active_task']          = $activeTasks[$rid] ?? null;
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
    // Writes (existing — unchanged)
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

        $this->rooms->update($roomId, ['housekeeping_status' => $newStatus]);

        if ($newStatus === 'clean' || $newStatus === 'inspected') {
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

    // =================================================================
    // Phase 22 — explicit task lifecycle
    // =================================================================

    /**
     * Idempotent: ensure a pending cleaning task exists for the room.
     *
     * Called by CheckOutService / RoomTransferService after they set
     * rooms.housekeeping_status = 'dirty'.
     *
     * If an active cleaning task already exists, returns it unchanged.
     *
     * @param string $source  'checkout' | 'transfer' | 'manual' (for notes)
     * @return array{ok:bool, task_id:int, created:bool}
     * @throws HousekeepingException
     */
    public function requestCleaning(int $roomId, int $actorId, ?string $reason = null, string $source = 'manual'): array
    {
        $room = $this->rooms->findById($roomId);
        if ($room === null) {
            throw new HousekeepingException('room_not_found', null, $roomId);
        }

        $active = $this->tasks->activeForRoom($roomId);
        if ($active !== null && (string) $active['task_type'] === 'cleaning') {
            return ['ok' => true, 'task_id' => (int) $active['id'], 'created' => false];
        }

        $note = trim((string) $reason);
        if ($note === '') {
            $note = match ($source) {
                'checkout' => 'Auto-created on checkout',
                'transfer' => 'Auto-created on room transfer',
                default    => 'Manual cleaning request',
            };
        }

        $taskId = $this->tasks->logTask(
            $roomId,
            'cleaning',
            'pending',
            $actorId,
            null,
            $note
        );

        return ['ok' => true, 'task_id' => (int) $taskId, 'created' => true];
    }

    /**
     * Start a cleaning task: pending → in_progress.
     *
     * Also sets the room's housekeeping_status to 'cleaning'.
     *
     * @throws HousekeepingException
     */
    public function startTask(int $taskId, int $actorId): array
    {
        $task = $this->tasks->findByIdWithMeta($taskId);
        if ($task === null) {
            throw new HousekeepingException('not_found', $taskId);
        }

        if ((string) $task['task_type'] !== 'cleaning') {
            throw new HousekeepingException('invalid_type', $taskId, (int) $task['room_id']);
        }

        if ((string) $task['status'] !== 'pending') {
            throw new HousekeepingException('invalid_status', $taskId, (int) $task['room_id']);
        }

        // Assignment check: actor must be assigned, OR have inspect permission (manager override).
        $isAssigned = ((int) ($task['assigned_to'] ?? 0) === $actorId);
        $isManager  = $this->actorCanInspect($actorId);
        if (!$isAssigned && !$isManager) {
            throw new HousekeepingException('not_assigned', $taskId, (int) $task['room_id']);
        }

        $roomId = (int) $task['room_id'];

        $this->db->transaction(function () use ($taskId, $roomId): void {
            $this->db->execute(
                "UPDATE housekeeping_tasks SET status = 'in_progress' WHERE id = ?",
                [$taskId]
            );
            $this->rooms->update($roomId, ['housekeeping_status' => 'cleaning']);
        });

        return ['ok' => true, 'task_id' => $taskId, 'room_id' => $roomId];
    }

    /**
     * Complete a cleaning task: in_progress → done.
     *
     * Sets room housekeeping_status = 'clean' and AUTO-CREATES a
     * pending inspection task for the room.
     *
     * @throws HousekeepingException
     */
    public function completeCleaning(int $taskId, int $actorId, ?string $notes = null): array
    {
        $task = $this->tasks->findByIdWithMeta($taskId);
        if ($task === null) {
            throw new HousekeepingException('not_found', $taskId);
        }

        if ((string) $task['task_type'] !== 'cleaning') {
            throw new HousekeepingException('invalid_type', $taskId, (int) $task['room_id']);
        }

        if ((string) $task['status'] !== 'in_progress') {
            throw new HousekeepingException('invalid_status', $taskId, (int) $task['room_id']);
        }

        $isAssigned = ((int) ($task['assigned_to'] ?? 0) === $actorId);
        $isManager  = $this->actorCanInspect($actorId);
        if (!$isAssigned && !$isManager) {
            throw new HousekeepingException('not_assigned', $taskId, (int) $task['room_id']);
        }

        $roomId = (int) $task['room_id'];

        // Room must be in 'cleaning' state to allow completion.
        if ((string) $task['housekeeping_status'] !== 'cleaning') {
            throw new HousekeepingException('invalid_room_state', $taskId, $roomId);
        }

        $inspectionId = 0;

        $this->db->transaction(function () use ($taskId, $roomId, $actorId, $notes, &$inspectionId): void {
            // 1. Close the cleaning task
            $this->tasks->markDone($taskId);

            // 2. Set room to clean
            $this->rooms->update($roomId, ['housekeeping_status' => 'clean']);

            // 3. Create the inspection task
            $inspectionId = $this->tasks->logTask(
                $roomId,
                'inspection',
                'pending',
                $actorId,
                null,
                $notes
            );
        });

        return [
            'ok'            => true,
            'task_id'       => $taskId,
            'room_id'       => $roomId,
            'inspection_id' => $inspectionId,
        ];
    }

    /**
     * Approve an inspection task: → done. Room becomes 'inspected'.
     *
     * @throws HousekeepingException
     */
    public function inspect(int $taskId, int $actorId, ?string $notes = null): array
    {
        $task = $this->tasks->findByIdWithMeta($taskId);
        if ($task === null) {
            throw new HousekeepingException('not_found', $taskId);
        }

        if ((string) $task['task_type'] !== 'inspection') {
            throw new HousekeepingException('invalid_type', $taskId, (int) $task['room_id']);
        }

        if (!in_array((string) $task['status'], ['pending', 'in_progress'], true)) {
            throw new HousekeepingException('invalid_status', $taskId, (int) $task['room_id']);
        }

        if (!$this->actorCanInspect($actorId)) {
            throw new HousekeepingException('not_assigned', $taskId, (int) $task['room_id']);
        }

        $roomId = (int) $task['room_id'];

        if ((string) $task['housekeeping_status'] !== 'clean') {
            throw new HousekeepingException('invalid_room_state', $taskId, $roomId);
        }

        $this->db->transaction(function () use ($taskId, $roomId, $notes): void {
            $this->tasks->completeInspection($taskId, $notes);
            $this->rooms->update($roomId, ['housekeeping_status' => 'inspected']);
        });

        return ['ok' => true, 'task_id' => $taskId, 'room_id' => $roomId];
    }

    /**
     * Reject an inspection: closes the inspection task, reopens a
     * cleaning task, and sends the room back to 'dirty'.
     *
     * @throws HousekeepingException
     */
    public function rejectInspection(int $taskId, int $actorId, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new HousekeepingException('reason_required', $taskId);
        }

        $task = $this->tasks->findByIdWithMeta($taskId);
        if ($task === null) {
            throw new HousekeepingException('not_found', $taskId);
        }

        if ((string) $task['task_type'] !== 'inspection') {
            throw new HousekeepingException('invalid_type', $taskId, (int) $task['room_id']);
        }

        if (!in_array((string) $task['status'], ['pending', 'in_progress'], true)) {
            throw new HousekeepingException('invalid_status', $taskId, (int) $task['room_id']);
        }

        if (!$this->actorCanInspect($actorId)) {
            throw new HousekeepingException('not_assigned', $taskId, (int) $task['room_id']);
        }

        $roomId = (int) $task['room_id'];

        if (!in_array((string) $task['housekeeping_status'], ['clean', 'inspected'], true)) {
            throw new HousekeepingException('invalid_room_state', $taskId, $roomId);
        }

        $cleaningId = 0;

        $this->db->transaction(function () use ($taskId, $roomId, $actorId, $reason, &$cleaningId): void {
            // 1. Close inspection task with rejection note
            $this->tasks->completeInspection($taskId, 'REJECTED: ' . $reason);

            // 2. Reopen (or create) a cleaning task
            $existing = $this->tasks->activeForRoom($roomId);
            if ($existing !== null && (string) $existing['task_type'] === 'cleaning') {
                $this->tasks->reopen((int) $existing['id'], 'Re-clean: ' . $reason);
                $cleaningId = (int) $existing['id'];
            } else {
                $cleaningId = $this->tasks->logTask(
                    $roomId,
                    'cleaning',
                    'pending',
                    $actorId,
                    null,
                    'Re-clean after reject: ' . $reason
                );
            }

            // 3. Room back to dirty
            $this->rooms->update($roomId, ['housekeeping_status' => 'dirty']);
        });

        return [
            'ok'          => true,
            'task_id'     => $taskId,
            'room_id'     => $roomId,
            'cleaning_id' => $cleaningId,
        ];
    }

    /**
     * Open tasks assigned to a specific user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function myTasks(int $userId): array
    {
        return $this->tasks->myOpenTasks($userId);
    }

    /**
     * Full task history for one room.
     *
     * @return array<int,array<string,mixed>>
     */
    public function roomHistory(int $roomId): array
    {
        return $this->tasks->recentForRoom($roomId, 50);
    }

    // =================================================================
    // Internal
    // =================================================================

    /**
     * Is the actor allowed to approve/reject inspections?
     * Uses Rbac::userCan with the housekeeping.inspect permission.
     */
    private function actorCanInspect(int $actorId): bool
    {
        return \App\Core\Rbac::userCan($actorId, 'housekeeping.inspect');
    }
}
