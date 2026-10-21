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
 * Phase 26 audits 4 lifecycle transitions:
 *   task.start / task.complete / task.inspect / task.reject
 * (reads, requestCleaning, and legacy board methods are not audited —
 *  requestCleaning is covered by the calling service's own audit row)
 * =========================================================
 */
final class HousekeepingService
{
    private RoomRepository $rooms;
    private HousekeepingTaskRepository $tasks;
    private MaintenanceRepository $maintenance;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?RoomRepository $rooms = null,
        ?HousekeepingTaskRepository $tasks = null,
        ?MaintenanceRepository $maintenance = null,
        ?AuditService $audit = null
    ) {
        $this->db          = Database::instance();
        $this->rooms       = $rooms       ?? new RoomRepository($this->db);
        $this->tasks       = $tasks       ?? new HousekeepingTaskRepository($this->db);
        $this->maintenance = $maintenance ?? new MaintenanceRepository($this->db);
        $this->audit       = $audit       ?? new AuditService(null, $this->db);
    }

    // =================================================================
    // Reads
    // =================================================================

    /**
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
     * @return array{ok:bool,errors:array<string,string>}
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
    // Phase 22 — explicit task lifecycle (audited in Phase 26)
    // =================================================================

    /**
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

        $this->audit->log(
            $actorId,
            'housekeeping',
            'task.start',
            $taskId,
            "Started cleaning task #{$taskId} for room {$roomId}"
        );

        return ['ok' => true, 'task_id' => $taskId, 'room_id' => $roomId];
    }

    /**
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

        if ((string) $task['housekeeping_status'] !== 'cleaning') {
            throw new HousekeepingException('invalid_room_state', $taskId, $roomId);
        }

        $inspectionId = 0;

        $this->db->transaction(function () use ($taskId, $roomId, $actorId, $notes, &$inspectionId): void {
            $this->tasks->markDone($taskId);
            $this->rooms->update($roomId, ['housekeeping_status' => 'clean']);
            $inspectionId = $this->tasks->logTask(
                $roomId,
                'inspection',
                'pending',
                $actorId,
                null,
                $notes
            );
        });

        $this->audit->log(
            $actorId,
            'housekeeping',
            'task.complete',
            $taskId,
            "Completed cleaning task #{$taskId} for room {$roomId} (inspection #{$inspectionId} created)"
        );

        return [
            'ok'            => true,
            'task_id'       => $taskId,
            'room_id'       => $roomId,
            'inspection_id' => $inspectionId,
        ];
    }

    /**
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

        $this->audit->log(
            $actorId,
            'housekeeping',
            'task.inspect',
            $taskId,
            "Approved inspection task #{$taskId} for room {$roomId}"
        );

        return ['ok' => true, 'task_id' => $taskId, 'room_id' => $roomId];
    }

    /**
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
            $this->tasks->completeInspection($taskId, 'REJECTED: ' . $reason);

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

            $this->rooms->update($roomId, ['housekeeping_status' => 'dirty']);
        });

        $this->audit->log(
            $actorId,
            'housekeeping',
            'task.reject',
            $taskId,
            "Rejected inspection task #{$taskId} for room {$roomId}: {$reason}"
        );

        return [
            'ok'          => true,
            'task_id'     => $taskId,
            'room_id'     => $roomId,
            'cleaning_id' => $cleaningId,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function myTasks(int $userId): array
    {
        return $this->tasks->myOpenTasks($userId);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function roomHistory(int $roomId): array
    {
        return $this->tasks->recentForRoom($roomId, 50);
    }

    // =================================================================
    // Internal
    // =================================================================

    private function actorCanInspect(int $actorId): bool
    {
        return \App\Core\Rbac::userCan($actorId, 'housekeeping.inspect');
    }
}
