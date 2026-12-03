<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * ReportRepository
 * =========================================================
 * Date-range aggregates for the /reports page.
 *
 * Every method takes ($from, $to) as 'YYYY-MM-DD' strings
 * and returns plain arrays ready for ReportService to assemble.
 *
 * Extends nothing — pure aggregate queries across
 * payments, invoices, reservations, rooms, services, transfers.
 * =========================================================
 */
final class ReportRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // =================================================================
    // FINANCIAL
    // =================================================================

    /**
     * Headline financial aggregates for the range.
     *
     * @return array{
     *   gross_revenue:float,
     *   refunds:float,
     *   net_revenue:float,
     *   payment_count:int,
     *   refund_count:int,
     *   avg_payment:float
     * }
     */
    public function financialSummary(string $from, string $to): array
    {
        $row = $this->db->fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN status IN ('paid','partially_paid') THEN amount ELSE 0 END), 0) AS gross,
                COALESCE(SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END), 0)                  AS refunds,
                COUNT(CASE WHEN status IN ('paid','partially_paid') THEN 1 END)                          AS payment_count,
                COUNT(CASE WHEN status = 'refunded' THEN 1 END)                                          AS refund_count
               FROM payments
              WHERE DATE(paid_at) BETWEEN ? AND ?",
            [$from, $to]
        );

        $gross    = (float) ($row['gross']    ?? 0);
        $refunds  = (float) ($row['refunds']  ?? 0);
        $payCount = (int)   ($row['payment_count'] ?? 0);

        return [
            'gross_revenue' => round($gross, 2),
            'refunds'       => round($refunds, 2),
            'net_revenue'   => round($gross - $refunds, 2),
            'payment_count' => $payCount,
            'refund_count'  => (int) ($row['refund_count'] ?? 0),
            'avg_payment'   => $payCount > 0 ? round($gross / $payCount, 2) : 0.0,
        ];
    }

    /**
     * Per-day revenue + refunds.
     *
     * @return array<string,array{gross:float,refunds:float,net:float}>
     */
    public function revenueByDay(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DATE(paid_at) AS day,
                    COALESCE(SUM(CASE WHEN status IN ('paid','partially_paid') THEN amount ELSE 0 END), 0) AS gross,
                    COALESCE(SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END), 0) AS refunds
               FROM payments
              WHERE DATE(paid_at) BETWEEN ? AND ?
              GROUP BY DATE(paid_at)
              ORDER BY day ASC",
            [$from, $to]
        );

        $out = [];
        foreach ($rows as $r) {
            $day = (string) $r['day'];
            $gross   = (float) $r['gross'];
            $refunds = (float) $r['refunds'];
            $out[$day] = [
                'gross'   => round($gross, 2),
                'refunds' => round($refunds, 2),
                'net'     => round($gross - $refunds, 2),
            ];
        }
        return $out;
    }

    /**
     * Payment totals by method.
     *
     * @return array<int,array{code:string,name:string,count:int,total:float}>
     */
    public function paymentsByMethod(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT pm.code, pm.name,
                    COUNT(p.id) AS cnt,
                    COALESCE(SUM(p.amount), 0) AS total
               FROM payments p
               JOIN payment_methods pm ON pm.id = p.method_id
              WHERE p.status IN ('paid','partially_paid')
                AND DATE(p.paid_at) BETWEEN ? AND ?
              GROUP BY pm.id, pm.code, pm.name
              ORDER BY total DESC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'code'  => (string) $r['code'],
                'name'  => (string) $r['name'],
                'count' => (int) $r['cnt'],
                'total' => round((float) $r['total'], 2),
            ];
        }, $rows);
    }

    /**
     * Revenue grouped by room type (from invoices in range).
     *
     * @return array<int,array{name:string,reservations:int,revenue:float}>
     */
    public function revenueByRoomType(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT rt.name,
                    COUNT(DISTINCT r.id) AS reservations,
                    COALESCE(SUM(i.total_amount), 0) AS revenue
               FROM invoices i
               JOIN reservations r ON r.id = i.reservation_id
               JOIN room_types  rt ON rt.id = r.room_type_id
              WHERE DATE(i.issued_at) BETWEEN ? AND ?
              GROUP BY rt.id, rt.name
              ORDER BY revenue DESC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'name'         => (string) $r['name'],
                'reservations' => (int) $r['reservations'],
                'revenue'      => round((float) $r['revenue'], 2),
            ];
        }, $rows);
    }

    /**
     * Revenue grouped by service (from reservation_services in range).
     *
     * @return array<int,array{name:string,uses:int,revenue:float}>
     */
    public function revenueByService(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT s.name,
                    COUNT(rs.id) AS uses,
                    COALESCE(SUM(rs.amount), 0) AS revenue
               FROM reservation_services rs
               JOIN services s ON s.id = rs.service_id
              WHERE DATE(rs.service_date) BETWEEN ? AND ?
              GROUP BY s.id, s.name
              ORDER BY revenue DESC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'name'    => (string) $r['name'],
                'uses'    => (int) $r['uses'],
                'revenue' => round((float) $r['revenue'], 2),
            ];
        }, $rows);
    }

    /**
     * Refund activity per day.
     *
     * @return array<int,array{day:string,count:int,total:float}>
     */
    public function refundsByDay(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DATE(paid_at) AS day,
                    COUNT(*) AS cnt,
                    COALESCE(SUM(amount), 0) AS total
               FROM payments
              WHERE status = 'refunded'
                AND DATE(paid_at) BETWEEN ? AND ?
              GROUP BY DATE(paid_at)
              ORDER BY day ASC",
            [$from, $to]
        );

        return array_map(static function (array $r): array {
            return [
                'day'   => (string) $r['day'],
                'count' => (int) $r['cnt'],
                'total' => round((float) $r['total'], 2),
            ];
        }, $rows);
    }

    // =================================================================
    // OPERATIONAL
    // =================================================================

    /**
     * Reservation counts in range by status.
     *
     * @return array{total:int,by_status:array<string,int>}
     */
    public function reservationsInRange(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT status, COUNT(*) AS cnt
               FROM reservations
              WHERE DATE(check_in_date) BETWEEN ? AND ?
              GROUP BY status",
            [$from, $to]
        );

        $byStatus = [];
        $total = 0;
        foreach ($rows as $r) {
            $status = (string) $r['status'];
            $cnt    = (int) $r['cnt'];
            $byStatus[$status] = $cnt;
            $total += $cnt;
        }

        return ['total' => $total, 'by_status' => $byStatus];
    }

    /**
     * Guests in range: total registered + new in period.
     *
     * @return array{total:int,new:int}
     */
    public function guestsInRange(string $from, string $to): array
    {
        $total = (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM guests WHERE deleted_at IS NULL",
            [],
            0
        );

        $new = (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM guests
              WHERE deleted_at IS NULL
                AND DATE(created_at) BETWEEN ? AND ?",
            [$from, $to],
            0
        );

        return ['total' => $total, 'new' => $new];
    }

    /**
     * Occupancy per day across the range.
     * A room is occupied if a reservation (status in checked_in or checked_out)
     * covers that day.
     *
     * @return array<string,array{occupied:int,total:int,rate:float}>
     */
    public function occupancyPerDay(string $from, string $to): array
    {
        $totalRooms = (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM rooms WHERE is_active = 1 AND status <> 'out_of_service'",
            [],
            0
        );

        // For each day in range, count distinct room_ids covered by any reservation
        // where day is in [check_in_date, check_out_date) and status is checked_in
        // or checked_out (covers days they actually stayed).
        $rows = $this->db->fetchAll(
            "SELECT d.day,
                    COUNT(DISTINCT r.room_id) AS occupied
               FROM (
                    SELECT DATE_ADD(?, INTERVAL seq.n DAY) AS day
                      FROM (
                           SELECT a.n + (10 * b.n) + (100 * c.n) AS n
                             FROM (
                                  SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                                  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                             ) a
                             CROSS JOIN (
                                  SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                                  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                             ) b
                             CROSS JOIN (
                                  SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
                             ) c
                      ) seq
                     WHERE DATE_ADD(?, INTERVAL seq.n DAY) <= ?
               ) d
               LEFT JOIN reservations r
                 ON d.day >= r.check_in_date
                AND d.day <  r.check_out_date
                AND r.status IN ('checked_in','checked_out','confirmed')
              GROUP BY d.day
              ORDER BY d.day ASC",
            [$from, $from, $to]
        );

        $out = [];
        foreach ($rows as $r) {
            $day      = (string) $r['day'];
            $occupied = (int) $r['occupied'];
            $rate     = $totalRooms > 0 ? round(($occupied / $totalRooms) * 100, 1) : 0.0;
            $out[$day] = [
                'occupied' => $occupied,
                'total'    => $totalRooms,
                'rate'     => $rate,
            ];
        }
        return $out;
    }

    /**
     * Transfers in range.
     *
     * @return array{count:int,delta_sum:float,rows:array<int,array<string,mixed>>}
     */
    public function transfersInRange(string $from, string $to): array
    {
        $rows = $this->db->fetchAll(
            "SELECT rt.transferred_at,
                    rt.reason,
                    rt.price_delta,
                    rf.room_number  AS from_room,
                    rt2.room_number AS to_room,
                    res.reservation_no,
                    u.full_name AS transferred_by_name
               FROM room_transfers rt
               JOIN rooms rf  ON rf.id  = rt.from_room_id
               JOIN rooms rt2 ON rt2.id = rt.to_room_id
               JOIN reservations res ON res.id = rt.reservation_id
               LEFT JOIN users u ON u.id = rt.transferred_by
              WHERE DATE(rt.transferred_at) BETWEEN ? AND ?
              ORDER BY rt.transferred_at ASC",
            [$from, $to]
        );

        $count    = count($rows);
        $deltaSum = 0.0;
        foreach ($rows as $r) {
            $deltaSum += (float) $r['price_delta'];
        }

        return [
            'count'     => $count,
            'delta_sum' => round($deltaSum, 2),
            'rows'      => $rows,
        ];
    }

    /**
     * Current outstanding balance (from reservations, not date-scoped).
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
}
