<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\ReportException;
use App\Repositories\ReportRepository;

/**
 * ReportService
 * =========================================================
 * Validates the date range, orchestrates all report queries,
 * and assembles a single payload for the /reports view.
 *
 * Date rules:
 *   - Missing both  → current month (1st to today)
 *   - Missing from  → first day of `to`'s month
 *   - Missing to    → today
 *   - from > to     → ReportException('invalid_range')
 *   - range > 366d  → ReportException('range_too_large')
 *   - bad format    → ReportException('invalid_date')
 * =========================================================
 */
final class ReportService
{
    private Database $db;
    private ReportRepository $reports;

    public function __construct(?ReportRepository $reports = null)
    {
        $this->db      = Database::instance();
        $this->reports = $reports ?? new ReportRepository($this->db);
    }

    /**
     * Resolve a from/to pair with defaults + validation.
     *
     * @return array{from:string,to:string}
     * @throws ReportException
     */
    public function resolveRange(?string $from, ?string $to): array
    {
        $from = $from !== null ? trim($from) : '';
        $to   = $to   !== null ? trim($to)   : '';

        if ($from === '' && $to === '') {
            $from = date('Y-m-01');
            $to   = date('Y-m-d');
        } elseif ($from === '' && $to !== '') {
            $this->assertDate($to);
            $from = date('Y-m-01', strtotime($to));
        } elseif ($from !== '' && $to === '') {
            $this->assertDate($from);
            $to = date('Y-m-d');
        } else {
            $this->assertDate($from);
            $this->assertDate($to);
        }

        if (strtotime($from) > strtotime($to)) {
            throw new ReportException('invalid_range');
        }

        $days = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;
        if ($days > 366) {
            throw new ReportException('range_too_large');
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Build the complete report payload.
     *
     * @return array<string,mixed>
     * @throws ReportException
     */
    public function generate(?string $from, ?string $to, bool $includeFinancial): array
    {
        $range = $this->resolveRange($from, $to);
        $f = $range['from'];
        $t = $range['to'];

        $operational = [
            'reservations' => $this->reports->reservationsInRange($f, $t),
            'guests'       => $this->reports->guestsInRange($f, $t),
            'occupancy'    => $this->reports->occupancyPerDay($f, $t),
            'transfers'    => $this->reports->transfersInRange($f, $t),
        ];

        $financial = null;
        if ($includeFinancial) {
            $financial = [
                'summary'     => $this->reports->financialSummary($f, $t),
                'daily'       => $this->reports->revenueByDay($f, $t),
                'by_method'   => $this->reports->paymentsByMethod($f, $t),
                'by_room_type'=> $this->reports->revenueByRoomType($f, $t),
                'by_service'  => $this->reports->revenueByService($f, $t),
                'refunds_daily'=> $this->reports->refundsByDay($f, $t),
                'outstanding' => $this->reports->outstandingBalance(),
            ];
        }

        return [
            'from'        => $f,
            'to'          => $t,
            'include_financial' => $includeFinancial,
            'financial'   => $financial,
            'operational' => $operational,
        ];
    }

    private function assertDate(string $date): void
    {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date) {
            throw new ReportException('invalid_date');
        }
    }
}
