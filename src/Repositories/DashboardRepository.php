<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * DashboardRepository
 * =========================================================
 * Read-only analytics queries powering the role dashboards.
 *
 * This class does NOT extend Repository — the base class
 * assumes single-table CRUD, while dashboards aggregate
 * across rooms, guests, reservations, payments, services,
 * and maintenance.
 *
 * All methods accept an optional `$asOf` date (defaults to
 * today) so that a "historical dashboard" is a small change
 * later, not a rewrite.
 *
 * Every method returns plain PHP arrays ready for views.
 * No formatting (currency, dates) is done here — that's the
 * view's job.
 * =========================================================
 */
final class DashboardRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // =================================================================
    // ROOMS
    // =================================================================

    /**
     * Count rooms by status. Returns an array keyed by status.
     *
     * @return array{
     *   total:int,
     *   available:int,
     *   reserved:int,
     *   occupied:int,
     *   maintenance:int,
     *   out_of_service:int
     * }
     */
    public function roomStats(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT status, COUNT(*) AS cnt
               FROM rooms
              WHERE is_active = 1
              GROUP BY status"
        );

        $out = [
            'total'          => 0,
            'available'      => 0,
            'reserved'       => 0,
            'occupied'       => 0,
            'maintenance'    => 0,
            'out_of_service' => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $cnt    = (int) $row['cnt'];
            if (array_key_exists($status, $out)) {
                $out[$status] = $cnt;
            }
            $out['total'] += $cnt;
        }

        return $out;
    }

    /**
     * Per room type: total rooms, occupied count, rate %.
     *
     * @return array<int,array{
     *   code:string, name:string, total:int, occupied:int, rate:float
     * }>
     */
    public function roomTypeBreakdown(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT rt.code, rt.name,
                    COUNT(r.id) AS total,
                    SUM(CASE WHEN r.status = 'occupied' THEN 1 ELSE 0 END) AS occupied
               FROM room_types rt
               LEFT JOIN rooms r ON r.room_type_id = rt.id AND r.is_active = 1
              WHERE rt.is_active = 1
              GROUP BY rt.id, rt.code, rt.name
              ORDER BY rt.id ASC"
        );

        return array_map(static function (array $r): array {
            $total    = (int) $r['total'];
            $occupied = (int) $r['occupied'];
            return [
                'code'     => (string) $r['code'],
                'name'     => (string) $r['name'],
                'total'    => $total,
                'occupied' => $occupied,
                'rate'     => $total > 0 ? round(($occupied / $total) * 100, 1) : 0.0,
            ];
        }, $rows);
    }

    // =================================================================
    // GUESTS
    // =================================================================

    /**
     * Total guests and new guests this calendar month.
     *
     * @return array{total:int, new_this_month:int}
     */
    public function guestStats(): array
    {
        $total = (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM guests WHERE deleted_at IS NULL",
            [],
            0
        );

        $newThisMonth = (int) $this->db->fetchValue(
            "SELECT COUNT(*)
               FROM guests
              WHERE deleted_at IS NULL
                AND YEAR(created_at)  = YEAR(CURDATE())
                AND MONTH(created_at) = MONTH(CURDATE())",
            [],
            0
        );

        return ['total' => $total, 'new_this_month' => $newThisMonth];
    }

    // =================================================================
    // RESERVATIONS
    // =================================================================

    /**
     * Reservation counts by status.
     *
     * @return array{
     *   total:int,
     *   pending:int,
     *   confirmed:int,
     *   checked_in:int,
     *   checked_out:int,
     *   cancelled:int,
     *   no_show:int
     * }
     */
    public function reservationStats(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT status, COUNT(*) AS cnt
               FROM reservations
              GROUP BY status"
        );

        $out = [
            'total'       => 0,
            'pending'     => 0,
            'confirmed'   => 0,
            'checked_in'  => 0,
            'checked_out' => 0,
            'cancelled'   => 0,
            'no_show'     => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $cnt    = (int) $row['cnt'];
            if (array_key_exists($status, $out)) {
                $out[$status] = $cnt;
            }
            $out['total'] += $cnt;
        }

        return $out;
    }

    /**
     * Guests arriving today (check_in_date = CURDATE()).
     * Includes both 'confirmed' and 'pending'.
     *
     * @return array<int,array<string,mixed>>
     */
    public function todayArrivals(?string $asOf = null): array
    {
        $date = $asOf ?? date('Y-m-d');

        return $this->db->fetchAll(
            "SELECT r.id, r.reservation_no, r.check_in_date, r.check_out_date,
                    r.status, r.adults, r.children, r.nights, r.total_amount,
                    g.id            AS guest_id,
                    g.guest_no,
                    g.given_name,
                    g.father_name,
                    g.family_name,
                    g.phone         AS guest_phone,
                    g.nationality,
                    rm.room_number,
                    rt.name         AS room_type_name
               FROM reservations r
               JOIN guests      g  ON g.id  = r.guest_id
               JOIN rooms       rm ON rm.id = r.room_id
               JOIN room_types  rt ON rt.id = r.room_type_id
              WHERE r.check_in_date = ?
                AND r.status IN ('confirmed', 'pending')
              ORDER BY r.reservation_no ASC",
            [$date]
        );
    }

    /**
     * Guests departing today (check_out_date = CURDATE(), status = checked_in).
     *
     * @return array<int,array<string,mixed>>
     */
    public function todayDepartures(?string $asOf = null): array
    {
        $date = $asOf ?? date('Y-m-d');

        return $this->db->fetchAll(
            "SELECT r.id, r.reservation_no, r.check_in_date, r.check_out_date,
                    r.status, r.adults, r.children, r.nights, r.total_amount,
                    r.paid_amount, r.balance_amount,
                    g.id            AS guest_id,
                    g.guest_no,
                    g.given_name,
                    g.father_name,
                    g.family_name,
                    g.phone         AS guest_phone,
                    rm.room_number,
                    rt.name         AS room_type_name
               FROM reservations r
               JOIN guests      g  ON g.id  = r.guest_id
               JOIN rooms       rm ON rm.id = r.room_id
               JOIN room_types  rt ON rt.id = r.room_type_id
              WHERE r.check_out_date = ?
                AND r.status = 'checked_in'
              ORDER BY r.reservation_no ASC",
            [$date]
        );
    }

    /**
     * Pending reservations with check-in today or in the future.
     *
     * @return array<int,array<string,mixed>>
     */
    public function pendingReservations(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT r.id, r.reservation_no, r.check_in_date, r.check_out_date,
                    r.status, r.total_amount, r.booking_source, r.created_at,
                    g.guest_no, g.given_name, g.father_name, g.family_name,
                    rm.room_number
               FROM reservations r
               JOIN guests g  ON g.id  = r.guest_id
               JOIN rooms  rm ON rm.id = r.room_id
              WHERE r.status = 'pending'
                AND r.check_in_date >= CURDATE()
              ORDER BY r.check_in_date ASC
              LIMIT " . (int) $limit
        );
    }

    /**
     * Occupancy rate as of a given date: occupied rooms / total active rooms.
     * A room is "occupied" if a checked_in reservation covers the date.
     *
     * @return array{occupied:int, total:int, rate:float}
     */
    public function occupancyRate(?string $asOf = null): array
    {
        $date = $asOf ?? date('Y-m-d');

        $total = (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM rooms WHERE is_active = 1 AND status <> 'out_of_service'",
            [],
            0
        );

        $occupied = (int) $this->db->fetchValue(
            "SELECT COUNT(DISTINCT room_id)
               FROM reservations
              WHERE status = 'checked_in'
                AND ? >= check_in_date
                AND ? <  check_out_date",
            [$date, $date],
            0
        );

        return [
            'occupied' => $occupied,
            'total'    => $total,
            'rate'     => $total > 0 ? round(($occupied / $total) * 100, 1) : 0.0,
        ];
    }

    // =================================================================
    // REVENUE
    // =================================================================

    /**
     * Net sum of payments (received minus refunded) on a given date.
     */
    public function revenueToday(?string $asOf = null): float
    {
        $date = $asOf ?? date('Y-m-d');
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(
                CASE
                    WHEN status IN ('paid', 'partially_paid') THEN amount
                    WHEN status = 'refunded'                  THEN -amount
                    ELSE 0
                END
             ), 0)
               FROM payments
              WHERE DATE(paid_at) = ?",
            [$date],
            0.0
        );
    }

    /**
     * Net sum of payments (received minus refunded) this calendar month.
     */
    public function revenueThisMonth(): float
    {
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(
                CASE
                    WHEN status IN ('paid', 'partially_paid') THEN amount
                    WHEN status = 'refunded'                  THEN -amount
                    ELSE 0
                END
             ), 0)
               FROM payments
              WHERE YEAR(paid_at)  = YEAR(CURDATE())
                AND MONTH(paid_at) = MONTH(CURDATE())",
            [],
            0.0
        );
    }

    /**
     * Net sum of payments (received minus refunded) this calendar year.
     */
    public function revenueThisYear(): float
    {
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(
                CASE
                    WHEN status IN ('paid', 'partially_paid') THEN amount
                    WHEN status = 'refunded'                  THEN -amount
                    ELSE 0
                END
             ), 0)
               FROM payments
              WHERE YEAR(paid_at) = YEAR(CURDATE())",
            [],
            0.0
        );
    }

    /**
     * Per-day net totals for the last 7 days (including today).
     * Returns array keyed by 'YYYY-MM-DD', values in ETB.
     *
     * @return array<string,float>
     */
    public function revenueLast7Days(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DATE(paid_at) AS day,
                    COALESCE(SUM(
                        CASE
                            WHEN status IN ('paid', 'partially_paid') THEN amount
                            WHEN status = 'refunded'                  THEN -amount
                            ELSE 0
                        END
                    ), 0) AS total
               FROM payments
              WHERE paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
              GROUP BY DATE(paid_at)
              ORDER BY day ASC"
        );

        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row['day']] = (float) $row['total'];
        }

        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $out[$d] = $byDay[$d] ?? 0.0;
        }

        return $out;
    }

    /**
     * Sum of balance_amount across all non-cancelled reservations.
     */
    public function outstandingBalance(): float
    {
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(balance_amount), 0)
               FROM reservations
              WHERE status NOT IN ('cancelled', 'no_show')",
            [],
            0.0
        );
    }

    // =================================================================
    // ACTIVITY LISTS
    // =================================================================

    /**
     * Most recent reservations with guest + room.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentReservations(int $limit = 5): array
    {
        return $this->db->fetchAll(
            "SELECT r.id, r.reservation_no, r.status, r.booking_source,
                    r.check_in_date, r.check_out_date, r.total_amount, r.created_at,
                    g.given_name, g.father_name, g.family_name,
                    rm.room_number
               FROM reservations r
               JOIN guests g  ON g.id  = r.guest_id
               JOIN rooms  rm ON rm.id = r.room_id
              ORDER BY r.created_at DESC
              LIMIT " . (int) $limit
        );
    }

    /**
     * Rooms grouped by housekeeping status (for HK dashboard).
     *
     * @return array<string,array<int,array<string,mixed>>>
     */
    public function housekeepingBoard(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT id, room_number, status, housekeeping_status, notes
               FROM rooms
              WHERE is_active = 1
              ORDER BY room_number ASC"
        );

        $grouped = [
            'dirty'     => [],
            'cleaning'  => [],
            'clean'     => [],
            'inspected' => [],
        ];

        foreach ($rows as $row) {
            $hk = (string) $row['housekeeping_status'];
            if (!isset($grouped[$hk])) {
                $grouped[$hk] = [];
            }
            $grouped[$hk][] = $row;
        }

        return $grouped;
    }

    /**
     * Open maintenance reports.
     *
     * @return array<int,array<string,mixed>>
     */
    public function maintenanceOpen(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT m.id, m.room_id, m.description, m.priority, m.status,
                    m.created_at,
                    rm.room_number,
                    u.full_name AS reported_by_name
               FROM maintenance_reports m
               JOIN rooms rm ON rm.id = m.room_id
               JOIN users u  ON u.id  = m.reported_by
              WHERE m.status IN ('open', 'in_progress')
              ORDER BY
                CASE m.priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high'   THEN 2
                    WHEN 'normal' THEN 3
                    WHEN 'low'    THEN 4
                    ELSE 5
                END ASC,
                m.created_at ASC
              LIMIT " . (int) $limit
        );
    }

    /**
     * Top services by revenue this calendar month.
     *
     * @return array<int,array<string,mixed>>
     */
    public function topServices(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT s.id, s.code, s.name, s.price, s.image_path, s.is_active,
                    COUNT(rs.id)                AS times_used,
                    COALESCE(SUM(rs.amount), 0) AS revenue
               FROM services s
               LEFT JOIN reservation_services rs
                      ON rs.service_id = s.id
                     AND YEAR(rs.service_date)  = YEAR(CURDATE())
                     AND MONTH(rs.service_date) = MONTH(CURDATE())
              GROUP BY s.id, s.code, s.name, s.price, s.image_path, s.is_active
              ORDER BY s.is_active DESC, revenue DESC, s.id ASC
              LIMIT " . (int) $limit
        );
    }

    // =================================================================
    // AGGREGATE
    // =================================================================

    /**
     * Full dashboard summary for admin/manager.
     * Returns every KPI the admin dashboard needs.
     *
     * @return array<string,mixed>
     */
    public function adminSummary(?string $asOf = null): array
    {
        return [
            'rooms'         => $this->roomStats(),
            'room_types'    => $this->roomTypeBreakdown(),
            'guests'        => $this->guestStats(),
            'reservations'  => $this->reservationStats(),
            'occupancy'     => $this->occupancyRate($asOf),
            'revenue_today' => $this->revenueToday($asOf),
            'revenue_month' => $this->revenueThisMonth(),
            'revenue_year'  => $this->revenueThisYear(),
            'revenue_7days' => $this->revenueLast7Days(),
            'outstanding'   => $this->outstandingBalance(),
            'arrivals'      => $this->todayArrivals($asOf),
            'departures'    => $this->todayDepartures($asOf),
            'pending'       => $this->pendingReservations(5),
            'recent'        => $this->recentReservations(5),
            'top_services'  => $this->topServices(10),
            'maintenance'   => $this->maintenanceOpen(5),
            'remote_orders' => (new RemoteOrderRepository($this->db))->dashboardSummary(8),
        ];
    }

    /**
     * Unified role-aware dashboard summary used by both web /dashboard
     * and JSON REST API /api/dashboard for all 5 staff roles.
     *
     * @return array<string,mixed>
     */
    public function summaryForRole(string $role, int $userId = 0, ?string $asOf = null): array
    {
        $summary = $this->adminSummary($asOf);
        if ($role === 'housekeeping') {
            $summary['board']    = $this->housekeepingBoard();
            $summary['my_tasks'] = $userId > 0
                ? (new HousekeepingTaskRepository($this->db))->myOpenTasks($userId, 10)
                : [];
        }
        if (in_array($role, ['admin', 'manager'], true)) {
            $summary['customer_thank_yous'] = (new RemoteOrderRepository($this->db))->recentAcknowledgementsForRole($role, 10);
        }
        return $summary;
    }

    /**
     * Active room types with current available room count for Customer Portal.
     *
     * @return array<int,array<string,mixed>>
     */
    public function availableRoomTypesCatalog(): array
    {
        return $this->db->fetchAll(
            "SELECT rt.id, rt.code, rt.name, rt.description, rt.base_price,
                    rt.capacity_adults, rt.capacity_children,
                    COUNT(r.id) AS available_count
               FROM room_types rt
               LEFT JOIN rooms r
                      ON r.room_type_id = rt.id
                     AND r.is_active = 1
                     AND r.status = 'available'
              WHERE rt.is_active = 1
              GROUP BY rt.id, rt.code, rt.name, rt.description, rt.base_price,
                       rt.capacity_adults, rt.capacity_children
              ORDER BY rt.base_price ASC"
        );
    }
}
