<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\ServiceChargeException;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\ReservationServiceRepository;
use App\Repositories\ServiceRepository;

/**
 * ServiceChargeService
 * =========================================================
 * Attach / detach a hotel service to a reservation and keep
 * the reservation (and any existing invoice) money fields in
 * sync using ReservationService::computePricing().
 *
 * Refusal reasons:
 *   not_found            reservation or line item missing
 *   invalid_status       reservation is checked_out/cancelled/no_show
 *   service_inactive     service is_active = 0
 *   invalid_quantity     qty <= 0
 *   line_not_found       detach: line item belongs to a different reservation
 * =========================================================
 */
final class ServiceChargeService
{
    private Database $db;
    private ReservationRepository $reservations;
    private ReservationServiceRepository $lines;
    private ServiceRepository $services;
    private InvoiceRepository $invoices;
    private PaymentRepository $payments;
    private AuditService $audit;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?ReservationServiceRepository $lines = null,
        ?ServiceRepository $services = null,
        ?InvoiceRepository $invoices = null,
        ?PaymentRepository $payments = null,
        ?AuditService $audit = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->lines        = $lines        ?? new ReservationServiceRepository($this->db);
        $this->services     = $services     ?? new ServiceRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
        $this->payments     = $payments     ?? new PaymentRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
    }

    /**
     * @return array{ok:bool, reason?:string, message?:string,
     *                reservation?:array<string,mixed>,
     *                line?:array<string,mixed>}
     */
    public function attach(
        int $reservationId,
        int $serviceId,
        float $quantity,
        ?string $serviceDate,
        int $actorUserId
    ): array {
        try {
            $result = $this->db->transaction(function (Database $db) use (
                $reservationId, $serviceId, $quantity, $serviceDate, $actorUserId
            ): array {
                // 1. Lock reservation
                $reservation = $db->fetchOne(
                    'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                    [$reservationId]
                );
                if ($reservation === null) {
                    throw new ServiceChargeException('not_found', $reservationId);
                }

                $status = (string) $reservation['status'];
                if (in_array($status, ['checked_out', 'cancelled', 'no_show'], true)) {
                    throw new ServiceChargeException('invalid_status', $reservationId);
                }

                // 2. Validate service
                $service = $this->services->findActiveById($serviceId);
                if ($service === null) {
                    throw new ServiceChargeException('service_inactive', $reservationId);
                }

                // 3. Validate quantity & date
                if ($quantity <= 0) {
                    throw new ServiceChargeException('invalid_quantity', $reservationId);
                }

                $date = trim((string) $serviceDate);
                if ($date === '') {
                    $date = date('Y-m-d');
                } elseif (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
                    || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    throw new ServiceChargeException('invalid_date', $reservationId);
                }

                // 4. Insert line item
                $unitPrice = round((float) $service['price'], 2);
                $amount    = round($unitPrice * $quantity, 2);

                $lineId = $this->lines->insert([
                    'reservation_id' => $reservationId,
                    'service_id'     => $serviceId,
                    'quantity'       => $quantity,
                    'unit_price'     => $unitPrice,
                    'amount'         => $amount,
                    'service_date'   => $date,
                    'added_by'       => $actorUserId,
                ]);

                if ($lineId <= 0) {
                    throw new ServiceChargeException('insert_failed', $reservationId);
                }

                // 5. Recompute reservation money
                $this->recomputeMoney($reservationId, $actorUserId);

                $freshReservation = $this->reservations->findByIdWithMeta($reservationId);
                $freshLine        = $this->lines->findByIdWithMeta($lineId);

                return [
                    'ok'          => true,
                    'reservation' => $freshReservation ?? [],
                    'line'        => $freshLine        ?? [],
                ];
            });

            if (!empty($result['ok'])) {
                $svcName = (string) ($result['line']['service_name'] ?? ('#' . $serviceId));
                $amt     = (float) ($result['line']['amount'] ?? 0);
                $resNo   = (string) ($result['reservation']['reservation_no'] ?? ('#' . $reservationId));
                $this->audit->log(
                    $actorUserId,
                    'services',
                    'service.attach',
                    (int) ($result['line']['id'] ?? 0) ?: null,
                    "Attached {$svcName} (" . number_format($amt, 2) . " ETB) to {$resNo}"
                );
            }

            return $result;
        } catch (ServiceChargeException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok:bool, reason?:string, message?:string,
     *                reservation?:array<string,mixed>}
     */
    public function detach(int $reservationId, int $lineId, int $actorUserId): array
    {
        try {
            $removedInfo = [];
            $result = $this->db->transaction(function (Database $db) use (
                $reservationId, $lineId, $actorUserId, &$removedInfo
            ): array {
                $reservation = $db->fetchOne(
                    'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                    [$reservationId]
                );
                if ($reservation === null) {
                    throw new ServiceChargeException('not_found', $reservationId);
                }

                $status = (string) $reservation['status'];
                if (in_array($status, ['checked_out', 'cancelled', 'no_show'], true)) {
                    throw new ServiceChargeException('invalid_status', $reservationId);
                }

                $line = $db->fetchOne(
                    'SELECT * FROM reservation_services WHERE id = ? FOR UPDATE',
                    [$lineId]
                );
                if ($line === null || (int) $line['reservation_id'] !== $reservationId) {
                    throw new ServiceChargeException('line_not_found', $reservationId);
                }

                $removedInfo = $this->lines->findByIdWithMeta($lineId) ?? $line;

                $db->execute('DELETE FROM reservation_services WHERE id = ?', [$lineId]);

                $this->recomputeMoney($reservationId, $actorUserId);

                return [
                    'ok'          => true,
                    'reservation' => $this->reservations->findByIdWithMeta($reservationId) ?? [],
                ];
            });

            if (!empty($result['ok'])) {
                $svcName = (string) ($removedInfo['service_name'] ?? ('#' . $lineId));
                $amt     = (float) ($removedInfo['amount'] ?? 0);
                $resNo   = (string) ($result['reservation']['reservation_no'] ?? ('#' . $reservationId));
                $this->audit->log(
                    $actorUserId,
                    'services',
                    'service.detach',
                    $lineId,
                    "Removed {$svcName} (" . number_format($amt, 2) . " ETB) from {$resNo}"
                );
            }

            return $result;
        } catch (ServiceChargeException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForReservation(int $reservationId): array
    {
        return $this->lines->findByReservationId($reservationId);
    }

    /**
     * Recompute subtotal/tax/service/total/balance for a reservation
     * (and its invoice, if one exists) using the same pricing rules
     * as ReservationService and CheckOutService.
     */
    private function recomputeMoney(int $reservationId, int $actorUserId): void
    {
        $reservation = $this->reservations->findById($reservationId);
        if ($reservation === null) {
            return;
        }

        $roomRate       = (float) $reservation['room_rate'];
        $nights         = (int)   $reservation['nights'];
        $discount       = (float) $reservation['discount_amount'];
        $taxPercent     = (float) $reservation['tax_percent'];
        $servicePercent = (float) $reservation['service_percent'];

        $servicesTotal = $this->lines->sumByReservation($reservationId);
        $paidAmount    = $this->payments->sumPaidByReservation($reservationId);

        $pricing = ReservationService::computePricing(
            roomRate: $roomRate,
            nights: $nights,
            discount: $discount,
            taxPercent: $taxPercent,
            servicePercent: $servicePercent,
            servicesTotal: $servicesTotal
        );

        $totalAmount   = $pricing['total_amount'];
        $balanceAmount = round($totalAmount - $paidAmount, 2);

        $this->reservations->update($reservationId, [
            'subtotal'       => $pricing['subtotal'],
            'tax_amount'     => $pricing['tax_amount'],
            'service_amount' => $pricing['service_amount'],
            'total_amount'   => $totalAmount,
            'paid_amount'    => $paidAmount,
            'balance_amount' => $balanceAmount,
        ]);

        // If an invoice already exists for this reservation, refresh it too.
        $invoice = $this->invoices->findByReservationId($reservationId);
        if ($invoice !== null) {
            $this->invoices->update((int) $invoice['id'], [
                'subtotal'       => $pricing['subtotal'],
                'tax_amount'     => $pricing['tax_amount'],
                'service_amount' => $pricing['service_amount'],
                'total_amount'   => $totalAmount,
                'paid_amount'    => $paidAmount,
                'balance_amount' => $balanceAmount,
            ]);
        }
    }
}
