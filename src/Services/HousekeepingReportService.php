<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\HousekeepingReportRepository;
use App\Repositories\ReportRepository;

/**
 * HousekeepingReportService
 * =========================================================
 * Assembles the housekeeping report payload.
 *
 * Range resolution is delegated to ReportService::resolveRange()
 * (same rules as /reports: default current month, max 366 days,
 * ReportException on invalid input). The route catches that
 * exception and shows the same error messages as /reports.
 *
 * Scope: cleaning-task metrics + inspections + per-housekeeper
 * throughput + aging rooms + top rejection reasons. All data
 * comes from HousekeepingReportRepository.
 * =========================================================
 */
final class HousekeepingReportService
{
    private Database $db;
    private HousekeepingReportRepository $reports;
    private ReportService $rangeResolver;

    public function __construct(
        ?HousekeepingReportRepository $reports = null,
        ?ReportService $rangeResolver = null
    ) {
        $this->db            = Database::instance();
        $this->reports       = $reports       ?? new HousekeepingReportRepository($this->db);
        $this->rangeResolver = $rangeResolver ?? new ReportService();
    }

    /**
     * Build the full housekeeping report payload.
     *
     * @return array{
     *   from:string,
     *   to:string,
     *   summary:array<string,mixed>,
     *   by_housekeeper:array<int,array<string,mixed>>,
     *   cleaning_time_by_room:array<int,array<string,mixed>>,
     *   aging_rooms:array<int,array<string,mixed>>,
     *   rejection_reasons:array<int,array<string,mixed>>
     * }
     * @throws \App\Exceptions\ReportException on invalid date range
     */
    public function generate(?string $from, ?string $to): array
    {
        $range = $this->rangeResolver->resolveRange($from, $to);
        $f     = $range['from'];
        $t     = $range['to'];

        return [
            'from'                 => $f,
            'to'                   => $t,
            'summary'              => $this->reports->summary($f, $t),
            'by_housekeeper'       => $this->reports->byHousekeeper($f, $t),
            'cleaning_time_by_room'=> $this->reports->cleaningTimeByRoom($f, $t),
            'aging_rooms'          => $this->reports->agingDirtyRooms(),
            'rejection_reasons'    => $this->reports->topRejectionReasons($f, $t),
        ];
    }
}
