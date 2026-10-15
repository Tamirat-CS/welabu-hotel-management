<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\InvoiceRepository;

/**
 * InvoiceService
 * =========================================================
 * Thin orchestration layer over InvoiceRepository for
 * listing, counting, and fetching single invoices.
 * =========================================================
 */
final class InvoiceService
{
    private InvoiceRepository $repo;

    public function __construct(?InvoiceRepository $repo = null)
    {
        $this->repo = $repo ?? new InvoiceRepository(db());
    }

    /**
     * @param array{q?:string,date_from?:string,date_to?:string,status?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int,stats:array<string,mixed>}
     */
    public function listInvoices(array $filters, int $page = 1, int $perPage = 20): array
    {
        $result          = $this->repo->listInvoices($filters, $page, $perPage);
        $result['stats'] = $this->repo->statusCounts();
        return $result;
    }

    /**
     * Single invoice joined with reservation/guest/room + services list.
     *
     * @return array{invoice:array<string,mixed>,services:array<int,array<string,mixed>>}|null
     */
    public function getInvoiceWithServices(int $id): ?array
    {
        $invoice = $this->repo->findByIdWithMeta($id);
        if ($invoice === null) {
            return null;
        }

        $services = db()->fetchAll(
            "SELECT rs.*, s.name AS service_name, s.code AS service_code
               FROM reservation_services rs
               JOIN services s ON s.id = rs.service_id
              WHERE rs.reservation_id = ?
              ORDER BY rs.service_date ASC, rs.id ASC",
            [(int) $invoice['reservation_id']]
        );

        return [
            'invoice'  => $invoice,
            'services' => $services,
        ];
    }
}
