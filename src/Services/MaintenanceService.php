<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\MaintenanceRepository;
use App\Repositories\RoomRepository;
use App\Support\Validator;

/**
 * MaintenanceService
 * =========================================================
 * Business logic for the maintenance module.
 *
 * Cross-module rule:
 *   - Filing a report on an 'available' room sets it to 'maintenance'
 *   - Occupied / out_of_service rooms keep their operational status
 *   - Resolving the last open report returns the room to 'available'
 *     (only if its status is 'maintenance')
 *
 * Result shape:
 *   ['ok' => bool, 'errors' => [...], ...extra]
 *
 * Audited lifecycle events (Phase 29):
 *   maintenance.create / maintenance.start / maintenance.resolve / maintenance.cancel
 * =========================================================
 */
final class MaintenanceService
{
    private MaintenanceRepository $reports;
    private RoomRepository $rooms;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?MaintenanceRepository $reports = null,
        ?RoomRepository $rooms = null,
        ?AuditService $audit = null
    ) {
        $this->db      = Database::instance();
        $this->reports = $reports ?? new MaintenanceRepository($this->db);
        $this->rooms   = $rooms   ?? new RoomRepository($this->db);
        $this->audit   = $audit   ?? new AuditService(null, $this->db);
    }

    // =================================================================
    // Reads
    // =================================================================

    /**
     * List reports with optional filters (status, priority, room_id, q).
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function listReports(array $filters = [], int $limit = 100): array
    {
        return $this->reports->listWithFilters($filters, $limit);
    }

    /**
     * Fetch one report with relations.
     *
     * @return array<string,mixed>|null
     */
    public function getReport(int $id): ?array
    {
        return $this->reports->findByIdWithRelations($id);
    }

    /**
     * KPI stats for the maintenance page.
     *
     * @return array<string,int|float|null>
     */
    public function stats(): array
    {
        $counts = $this->reports->statusCounts();

        // Average resolution time in hours (only counts resolved reports)
        $avgHours = $this->db->fetchValue(
            "SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, resolved_at))
               FROM maintenance_reports
              WHERE status = 'resolved'
                AND resolved_at IS NOT NULL",
            [],
            null
        );

        return [
            'open'                => $counts['open'] ?? 0,
            'in_progress'         => $counts['in_progress'] ?? 0,
            'resolved'            => $counts['resolved'] ?? 0,
            'cancelled'           => $counts['cancelled'] ?? 0,
            'avg_resolution_hrs'  => $avgHours !== null ? round((float) $avgHours, 1) : null,
        ];
    }

    /**
     * Rooms for the report-a-problem dropdown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function roomOptions(): array
    {
        return $this->rooms->findAllWithRelations(['is_active' => 1]);
    }

    // =================================================================
    // Writes
    // =================================================================

    /**
     * File a new maintenance report.
     *
     * @param array<string,mixed> $input  usually $_POST
     * @return array{ok:bool,errors:array<string,string>,id:?int}
     */
    public function fileReport(array $input, int $reporterId): array
    {
        $data = [
            'room_id'     => (int) ($input['room_id'] ?? 0) ?: null,
            'description' => trim((string) ($input['description'] ?? '')),
            'priority'    => (string) ($input['priority'] ?? 'normal'),
        ];

        // Validate
                $rule = [
            'room_id'     => ['required', 'integer', 'exists:rooms,id'],
            'description' => ['required', 'minlen:5', 'maxlen:1000'],
            'priority'    => ['required', 'in:' . implode(',', MaintenanceRepository::PRIORITIES)],
        ];

        $result = Validator::validate($data, $rule);
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => null];
        }

        $room = $this->rooms->findById((int) $data['room_id']);
        if ($room === null) {
            return [
                'ok'     => false,
                'errors' => ['room_id' => t('validation.exists')],
                'id'     => null,
            ];
        }

        // File the report
        $id = $this->reports->file(
            (int) $data['room_id'],
            (string) $data['description'],
            (string) $data['priority'],
            $reporterId
        );

        // If the room is currently 'available', move it to 'maintenance'
        // so the front desk doesn't accidentally book it.
        $currentStatus = (string) $room['status'];
        if ($currentStatus === 'available') {
            $this->rooms->update((int) $room['id'], ['status' => 'maintenance']);
        }

        $roomNumber = (string) ($room['room_number'] ?? $data['room_id']);
        $this->audit->log(
            $reporterId,
            'maintenance',
            'maintenance.create',
            $id,
            "Filed {$data['priority']} priority maintenance report for room {$roomNumber}"
        );

        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /**
     * Move an open report to 'in_progress'.
     *
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function startProgress(int $id, int $actorId = 0): array
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.not_found')]];
        }
        if ((string) $report['status'] !== 'open') {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.invalid_transition')]];
        }

        $this->reports->startProgress($id);

        $this->audit->log(
            $actorId,
            'maintenance',
            'maintenance.start',
            $id,
            "Started maintenance work on report #{$id}"
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Resolve a report. Returns the room to 'available' if it was
     * set to 'maintenance' and no other open reports remain.
     *
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function resolve(int $id, int $resolverId, ?string $note = null): array
    {
        $report = $this->reports->findById($id);
        if ($report === null) {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.not_found')]];
        }
        $status = (string) $report['status'];
        if (!in_array($status, ['open', 'in_progress'], true)) {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.invalid_transition')]];
        }

        $cleanNote = trim((string) $note);
        if ($cleanNote !== '') {
            $newDescription = (string) $report['description']
                . "\n\n[Resolved by {$resolverId}]: {$cleanNote}";
            $this->db->execute(
                'UPDATE maintenance_reports SET description = ? WHERE id = ?',
                [$newDescription, $id]
            );
        }

        $this->reports->resolve($id, $resolverId);

        $this->reevaluateRoomStatus((int) $report['room_id']);

        $auditDesc = "Resolved maintenance report #{$id}"
            . ($cleanNote !== '' ? ": {$cleanNote}" : '');
        $this->audit->log(
            $resolverId,
            'maintenance',
            'maintenance.resolve',
            $id,
            $auditDesc
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Cancel a report (with a required reason appended to description).
     *
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function cancel(int $id, int $actorId, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.cancel_reason_required')]];
        }

        $report = $this->reports->findById($id);
        if ($report === null) {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.not_found')]];
        }
        $status = (string) $report['status'];
        if (!in_array($status, ['open', 'in_progress'], true)) {
            return ['ok' => false, 'errors' => ['_global' => t('maintenance.invalid_transition')]];
        }

        // Append the cancel reason to the description for the audit trail
        $newDescription = (string) $report['description']
            . "\n\n[Cancelled by " . $actorId . "]: " . $reason;

        $this->db->execute(
            'UPDATE maintenance_reports SET description = ? WHERE id = ?',
            [$newDescription, $id]
        );

        $this->reports->cancel($id, $actorId);

        $this->reevaluateRoomStatus((int) $report['room_id']);

        $this->audit->log(
            $actorId,
            'maintenance',
            'maintenance.cancel',
            $id,
            "Cancelled maintenance report #{$id}: {$reason}"
        );

        return ['ok' => true, 'errors' => []];
    }

    // =================================================================
    // Internals
    // =================================================================

    /**
     * Recalculate a room's operational status based on its open reports.
     * Called after resolve/cancel.
     */
    private function reevaluateRoomStatus(int $roomId): void
    {
        $room = $this->rooms->findById($roomId);
        if ($room === null) {
            return;
        }

        $currentStatus = (string) $room['status'];

        // Only rooms currently marked 'maintenance' are candidates for change.
        // We don't want to move an occupied room back to available.
        if ($currentStatus !== 'maintenance') {
            return;
        }

        $stillOpen = $this->reports->openForRoom($roomId);
        if ($stillOpen === null) {
            $this->rooms->update($roomId, ['status' => 'available']);
        }
    }
}
