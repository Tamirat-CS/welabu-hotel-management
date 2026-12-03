<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\DoubleBookingException;
use App\Exceptions\RefundCancelException;
use App\Exceptions\RefundException;
use App\Repositories\GuestRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\ReservationServiceRepository;
use App\Repositories\RoomRepository;
use App\Repositories\RoomTypeRepository;
use App\Support\Validator;

/**
 * ReservationService
 * =========================================================
 * Business logic for reservations.
 *
 * Pricing model:
 *   room_subtotal   = room_rate × nights
 *   services_total  = 0                     (Phase 16 fills this)
 *   subtotal        = room_subtotal + services_total
 *   taxable_base    = subtotal − discount
 *   tax_amount      = taxable_base × (tax_percent / 100)
 *   service_amount  = taxable_base × (service_percent / 100)
 *   total_amount    = taxable_base + tax_amount + service_amount
 *   balance_amount  = total_amount − paid_amount
 *
 * Phase 27: cancelWithRefunds() cancels a reservation AND refunds
 * any paid/partially_paid payments on it in one transaction. If any
 * refund fails, the whole operation rolls back — reservation stays
 * uncancelled. cancelReservation() (no refunds) is preserved and
 * now also writes a reservation.cancel audit row (Phase 26 gap fix).
 * =========================================================
 */
final class ReservationService
{
    private ReservationRepository $reservations;
    private GuestRepository $guests;
    private RoomRepository $rooms;
    private RoomTypeRepository $roomTypes;
    private AvailabilityService $availability;
    private PaymentRepository $payments;
    private ReservationServiceRepository $serviceLines;
    private InvoiceRepository $invoices;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?GuestRepository $guests = null,
        ?RoomRepository $rooms = null,
        ?RoomTypeRepository $roomTypes = null,
        ?AvailabilityService $availability = null,
        ?PaymentRepository $payments = null,
        ?AuditService $audit = null,
        ?ReservationServiceRepository $serviceLines = null,
        ?InvoiceRepository $invoices = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->guests       = $guests       ?? new GuestRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->roomTypes    = $roomTypes    ?? new RoomTypeRepository($this->db);
        $this->availability = $availability ?? new AvailabilityService($this->reservations);
        $this->payments     = $payments     ?? new PaymentRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
        $this->serviceLines = $serviceLines ?? new ReservationServiceRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
    }

    // =================================================================
    // Reads
    // =================================================================

    /**
     * @param array<string,mixed> $filters
     * @return array{items:array,total:int,page:int,per_page:int,last_page:int,from:int,to:int}
     */
    public function listReservations(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $total    = $this->reservations->countSearch($filters);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $lastPage);
        $offset   = ($page - 1) * $perPage;

        $items = $this->reservations->search($filters, $perPage, $offset);

        return [
            'items'     => $items,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => $lastPage,
            'from'      => $total > 0 ? $offset + 1 : 0,
            'to'        => min($offset + $perPage, $total),
        ];
    }

    public function getReservation(int $id): ?array
    {
        return $this->reservations->findByIdWithMeta($id);
    }

    public function listForGuest(int $guestId, int $limit = 20): array
    {
        return $this->reservations->forGuest($guestId, $limit);
    }

    // =================================================================
    // Create
    // =================================================================

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,reservation:?array}
     */
    public function createReservation(array $input, int $createdBy): array
    {
        $data = $this->prepareData($input);

        $result = Validator::validate($data, $this->rules());
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'reservation' => null];
        }

        $guest = $this->guests->findById((int) $data['guest_id']);
        if ($guest === null) {
            return [
                'ok'          => false,
                'errors'      => ['guest_id' => t('validation.exists')],
                'reservation' => null,
            ];
        }

        $room = $this->rooms->findByIdWithRelations((int) $data['room_id']);
        if ($room === null) {
            return [
                'ok'          => false,
                'errors'      => ['room_id' => t('validation.exists')],
                'reservation' => null,
            ];
        }
        if ((int) $room['is_active'] !== 1) {
            return [
                'ok'          => false,
                'errors'      => ['room_id' => t('reservations.room_inactive')],
                'reservation' => null,
            ];
        }
        if (in_array((string) $room['status'], ['maintenance', 'out_of_service'], true)) {
            return [
                'ok'          => false,
                'errors'      => ['room_id' => t('reservations.room_unavailable')],
                'reservation' => null,
            ];
        }

        $roomType = $this->roomTypes->findById((int) $room['room_type_id']);
        if ($roomType === null || (int) $roomType['is_active'] !== 1) {
            return [
                'ok'          => false,
                'errors'      => ['room_id' => t('reservations.room_type_inactive')],
                'reservation' => null,
            ];
        }

        $adults   = (int) $data['adults'];
        $children = (int) $data['children'];
        if ($adults > (int) $roomType['capacity_adults']
            || $children > (int) $roomType['capacity_children']) {
            return [
                'ok'          => false,
                'errors'      => ['adults' => t('reservations.exceeds_capacity')],
                'reservation' => null,
            ];
        }

        $checkIn  = (string) $data['check_in_date'];
        $checkOut = (string) $data['check_out_date'];
        $nights   = $this->availability->calculateNights($checkIn, $checkOut);

        if ($nights < 1) {
            return [
                'ok'          => false,
                'errors'      => ['check_out_date' => t('reservations.invalid_dates')],
                'reservation' => null,
            ];
        }

        $roomRate       = (float) $roomType['base_price'];
        $discount       = (float) ($data['discount_amount'] ?? 0);

        $taxPercent     = array_key_exists('tax_percent', $data)
            ? (float) $data['tax_percent']
            : (float) setting('tax.vat_percent', 15.0);

        $servicePercent = array_key_exists('service_percent', $data)
            ? (float) $data['service_percent']
            : (float) setting('tax.service_percent', 10.0);

        $pricing = self::computePricing(
            roomRate: $roomRate,
            nights: $nights,
            discount: $discount,
            taxPercent: $taxPercent,
            servicePercent: $servicePercent,
            servicesTotal: 0.0
        );

        try {
            $id = $this->db->transaction(function (Database $db) use (
                $data, $room, $nights, $roomRate, $taxPercent, $servicePercent,
                $discount, $pricing, $createdBy, $checkIn, $checkOut
            ): int {
                $this->reservations->lockRoom((int) $room['id']);

                if ($this->reservations->hasOverlap((int) $room['id'], $checkIn, $checkOut)) {
                    throw new DoubleBookingException(
                        (int) $room['id'],
                        $checkIn,
                        $checkOut
                    );
                }

                $reservationNo = $this->reservations->generateReservationNo();

                $insert = array_merge($data, [
                    'reservation_no'  => $reservationNo,
                    'room_type_id'    => (int) $room['room_type_id'],
                    'nights'          => $nights,
                    'room_rate'       => $roomRate,
                    'tax_percent'     => $taxPercent,
                    'service_percent' => $servicePercent,
                    'discount_amount' => $discount,
                    'subtotal'        => $pricing['subtotal'],
                    'tax_amount'      => $pricing['tax_amount'],
                    'service_amount'  => $pricing['service_amount'],
                    'total_amount'    => $pricing['total_amount'],
                    'paid_amount'     => 0.0,
                    'balance_amount'  => $pricing['total_amount'],
                    'created_by'      => $createdBy,
                ]);

                return $this->reservations->insert($insert);
            });
        } catch (DoubleBookingException $e) {
            return [
                'ok'          => false,
                'errors'      => ['room_id' => t('reservations.double_booking')],
                'reservation' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'          => false,
                'errors'      => ['_global' => t('reservations.create_failed')],
                'reservation' => null,
            ];
        }

        $created = $this->reservations->findByIdWithMeta($id);
        if ($created !== null) {
            $resNo = (string) ($created['reservation_no'] ?? ('#' . $id));
            $this->audit->log(
                $createdBy,
                'reservations',
                'reservation.create',
                $id,
                "Created reservation {$resNo}"
            );
        }

        return [
            'ok'          => true,
            'errors'      => [],
            'reservation' => $created,
        ];
    }

    // =================================================================
    // Update
    // =================================================================

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,reservation:?array}
     */
    public function updateReservation(int $id, array $input): array
    {
        $existing = $this->reservations->findById($id);
        if ($existing === null) {
            return [
                'ok'          => false,
                'errors'      => ['_global' => t('reservations.not_found')],
                'reservation' => null,
            ];
        }

        $status        = (string) $existing['status'];
        $canChangeCore = in_array($status, ['pending', 'confirmed'], true);
        $isFinished    = in_array($status, ['checked_out', 'cancelled', 'no_show'], true);

        $data = $this->prepareData($input);

        if (!$canChangeCore) {
            foreach ([
                'guest_id', 'room_id', 'check_in_date', 'check_out_date',
                'adults', 'children', 'booking_source',
            ] as $f) {
                $data[$f] = $existing[$f];
            }
        }
        if ($isFinished) {
            $data['discount_amount'] = (float) ($existing['discount_amount'] ?? 0);
            unset($data['tax_percent'], $data['service_percent']);
        }

        $result = Validator::validate($data, $this->rules($id));
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'reservation' => null];
        }

        $servicesTotal = $this->serviceLines->sumByReservation($id);

        if ($canChangeCore) {
            $roomId   = (int) $data['room_id'];
            $checkIn  = (string) $data['check_in_date'];
            $checkOut = (string) $data['check_out_date'];

            $room = $this->rooms->findByIdWithRelations($roomId);
            if ($room === null) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('validation.exists')],
                    'reservation' => null,
                ];
            }
            if ((int) $room['is_active'] !== 1) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('reservations.room_inactive')],
                    'reservation' => null,
                ];
            }
            if (in_array((string) $room['status'], ['maintenance', 'out_of_service'], true)) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('reservations.room_unavailable')],
                    'reservation' => null,
                ];
            }
            $roomType = $this->roomTypes->findById((int) $room['room_type_id']);
            if ($roomType === null || (int) $roomType['is_active'] !== 1) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('reservations.room_type_inactive')],
                    'reservation' => null,
                ];
            }

            $adults   = (int) $data['adults'];
            $children = (int) $data['children'];
            if ($adults > (int) $roomType['capacity_adults']
                || $children > (int) $roomType['capacity_children']) {
                return [
                    'ok'          => false,
                    'errors'      => ['adults' => t('reservations.exceeds_capacity')],
                    'reservation' => null,
                ];
            }

            $nights = $this->availability->calculateNights($checkIn, $checkOut);
            if ($nights < 1) {
                return [
                    'ok'          => false,
                    'errors'      => ['check_out_date' => t('reservations.invalid_dates')],
                    'reservation' => null,
                ];
            }

            $roomRate       = (float) $roomType['base_price'];
            $taxPercent     = isset($existing['tax_percent'])
                ? (float) $existing['tax_percent']
                : (float) setting('tax.vat_percent', 15.0);
            $servicePercent = isset($existing['service_percent'])
                ? (float) $existing['service_percent']
                : (float) setting('tax.service_percent', 10.0);
            $discount       = (float) ($data['discount_amount'] ?? 0);

            $pricing = self::computePricing(
                roomRate: $roomRate,
                nights: $nights,
                discount: $discount,
                taxPercent: $taxPercent,
                servicePercent: $servicePercent,
                servicesTotal: $servicesTotal
            );

            try {
                $this->db->transaction(function (Database $db) use (
                    $id, $data, $room, $checkIn, $checkOut, $nights,
                    $roomRate, $discount, $pricing
                ): void {
                    $this->reservations->lockRoom((int) $room['id']);

                    if ($this->reservations->hasOverlap((int) $room['id'], $checkIn, $checkOut, $id)) {
                        throw new DoubleBookingException(
                            (int) $room['id'],
                            $checkIn,
                            $checkOut
                        );
                    }

                    $paidAmount             = $this->payments->sumPaidByReservation($id);
                    $balanceAmount          = round($pricing['total_amount'] - $paidAmount, 2);
                    $data['room_type_id']   = (int) $room['room_type_id'];
                    $data['nights']         = $nights;
                    $data['room_rate']      = $roomRate;
                    $data['subtotal']       = $pricing['subtotal'];
                    $data['tax_amount']     = $pricing['tax_amount'];
                    $data['service_amount'] = $pricing['service_amount'];
                    $data['total_amount']   = $pricing['total_amount'];
                    $data['paid_amount']    = $paidAmount;
                    $data['balance_amount'] = $balanceAmount;

                    $this->reservations->update($id, $data);
                    $this->syncInvoicePricing($id, $pricing, $discount, $paidAmount, $balanceAmount);
                });
            } catch (DoubleBookingException $e) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('reservations.double_booking')],
                    'reservation' => null,
                ];
            } catch (\Throwable $e) {
                return [
                    'ok'          => false,
                    'errors'      => ['_global' => t('reservations.update_failed')],
                    'reservation' => null,
                ];
            }
        } elseif ($status === 'checked_in') {
            $roomRate       = (float) $existing['room_rate'];
            $nights         = (int) $existing['nights'];
            $taxPercent     = (float) ($existing['tax_percent'] ?? 0);
            $servicePercent = (float) ($existing['service_percent'] ?? 0);
            $discount       = (float) ($data['discount_amount'] ?? 0);

            $pricing = self::computePricing(
                roomRate: $roomRate,
                nights: $nights,
                discount: $discount,
                taxPercent: $taxPercent,
                servicePercent: $servicePercent,
                servicesTotal: $servicesTotal
            );

            try {
                $this->db->transaction(function () use ($id, $data, $pricing, $discount): void {
                    $paidAmount             = $this->payments->sumPaidByReservation($id);
                    $balanceAmount          = round($pricing['total_amount'] - $paidAmount, 2);
                    $data['subtotal']       = $pricing['subtotal'];
                    $data['tax_amount']     = $pricing['tax_amount'];
                    $data['service_amount'] = $pricing['service_amount'];
                    $data['total_amount']   = $pricing['total_amount'];
                    $data['paid_amount']    = $paidAmount;
                    $data['balance_amount'] = $balanceAmount;

                    $this->reservations->update($id, $data);
                    $this->syncInvoicePricing($id, $pricing, $discount, $paidAmount, $balanceAmount);
                });
            } catch (\Throwable $e) {
                return [
                    'ok'          => false,
                    'errors'      => ['_global' => t('reservations.update_failed')],
                    'reservation' => null,
                ];
            }
        } else {
            // Finished reservations (checked_out / cancelled / no_show) only allow notes updates.
            $this->reservations->update($id, ['notes' => $data['notes']]);
        }

        $resNo   = (string) ($existing['reservation_no'] ?? ('#' . $id));
        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $this->audit->log(
            $actorId,
            'reservations',
            'reservation.update',
            $id,
            "Updated reservation {$resNo}"
        );

        return [
            'ok'          => true,
            'errors'      => [],
            'reservation' => $this->reservations->findByIdWithMeta($id),
        ];
    }

    /**
     * Keep an existing invoice aligned when reservation pricing changes.
     *
     * @param array{subtotal:float,tax_amount:float,service_amount:float,total_amount:float} $pricing
     */
    private function syncInvoicePricing(
        int $reservationId,
        array $pricing,
        float $discount,
        float $paidAmount,
        float $balanceAmount
    ): void {
        $invoice = $this->invoices->findByReservationId($reservationId);
        if ($invoice === null) {
            return;
        }

        $this->invoices->update((int) $invoice['id'], [
            'subtotal'        => $pricing['subtotal'],
            'discount_amount' => $discount,
            'tax_amount'      => $pricing['tax_amount'],
            'service_amount'  => $pricing['service_amount'],
            'total_amount'    => $pricing['total_amount'],
            'paid_amount'     => $paidAmount,
            'balance_amount'  => $balanceAmount,
        ]);
    }

    // =================================================================
    // Cancel / status change
    // =================================================================

    /**
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function cancelReservation(int $id): array
    {
        $existing = $this->reservations->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_global' => t('reservations.not_found')]];
        }

        $status = (string) $existing['status'];
        if (in_array($status, ['checked_in', 'checked_out'], true)) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('reservations.cannot_cancel_after_checkin')],
            ];
        }

        if ($status === 'cancelled') {
            return ['ok' => true, 'errors' => []];
        }

        $this->reservations->update($id, ['status' => 'cancelled']);

        // Phase 27: close the Phase 26 audit gap for simple cancels.
        $resNo = (string) ($existing['reservation_no'] ?? '');
        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $this->audit->log(
            $actorId,
            'reservations',
            'reservation.cancel',
            $id,
            "Cancelled reservation {$resNo}"
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Phase 27 — cancel the reservation AND refund any paid / partially_paid
     * payments on it, all in one transaction.
     *
     * Behaviour:
     *   - Reservation must exist and be in pending/confirmed
     *     (checked_in/checked_out are not cancellable — use checkout flow)
     *   - Already-refunded payments are silently skipped (RefundService
     *     throws already_refunded internally — we catch and skip)
     *   - If NO paid/partially_paid payments exist, still cancels the
     *     reservation with refunded_count=0 (not an error)
     *   - If ANY refund fails, the whole transaction rolls back and
     *     the reservation stays uncancelled (RefundCancelException)
     *
     * @return array{ok:bool, refunded_count:int, refunded_total:float, reservation_no:string}
     * @throws RefundCancelException
     */
    public function cancelWithRefunds(int $reservationId, int $actorId): array
    {
        $existing = $this->reservations->findById($reservationId);
        if ($existing === null) {
            throw new RefundCancelException('not_found');
        }

        $status = (string) $existing['status'];
        if (in_array($status, ['checked_in', 'checked_out'], true)) {
            throw new RefundCancelException('invalid_status');
        }
        if ($status === 'cancelled') {
            // Already cancelled — refunds may or may not have run.
            // Return idempotently with refunded_count=0.
            return [
                'ok'             => true,
                'refunded_count' => 0,
                'refunded_total' => 0.0,
                'reservation_no' => (string) ($existing['reservation_no'] ?? ''),
            ];
        }

        $reservationNo = (string) ($existing['reservation_no'] ?? '');
        $refundedCount = 0;
        $refundedTotal = 0.0;

        // Find all refundable payments for this reservation
        $refundable = $this->db->fetchAll(
            "SELECT id, amount, status
               FROM payments
              WHERE reservation_id = ?
                AND status IN ('paid', 'partially_paid')
              ORDER BY id ASC",
            [$reservationId]
        );

        $refundSvc = new RefundService();

        try {
            $this->db->transaction(function () use (
                $reservationId, $actorId, $refundable, $refundSvc,
                &$refundedCount, &$refundedTotal
            ): void {
                // 1. Cancel the reservation first (within the transaction)
                $this->reservations->update($reservationId, ['status' => 'cancelled']);

                // 2. Refund each payment — inner RefundService::refund() calls
                //    its own transaction, which becomes a savepoint here.
                //    If any refund fails, throwing rolls the whole thing back.
                foreach ($refundable as $row) {
                    $paymentId = (int) $row['id'];
                    $amount    = (float) $row['amount'];

                    $res = $refundSvc->refund(
                        $paymentId,
                        'Cancelled by staff',
                        $actorId
                    );

                    if (!($res['ok'] ?? false)) {
                        $reason = (string) ($res['reason'] ?? 'refund_failed');
                        // Already-refunded is not a failure — skip it.
                        if ($reason === 'already_refunded') {
                            continue;
                        }
                        throw new RefundCancelException(
                            'refund_failed',
                            "Refund for payment #{$paymentId} failed: {$reason}"
                        );
                    }

                    $refundedCount++;
                    $refundedTotal += $amount;
                }
            });
        } catch (RefundCancelException $e) {
            // Rethrow as-is (caller handles the flash message)
            throw $e;
        } catch (RefundException $e) {
            throw new RefundCancelException(
                'refund_failed',
                'RefundException: ' . $e->reason
            );
        } catch (\Throwable $e) {
            throw new RefundCancelException(
                'refund_failed',
                'Unexpected: ' . $e->getMessage()
            );
        }

        // 3. Write the audit row AFTER the transaction commits
        $this->audit->log(
            $actorId,
            'reservations',
            'reservation.cancel_with_refunds',
            $reservationId,
            "Cancelled reservation {$reservationNo} with {$refundedCount} refund(s) totaling "
                . number_format($refundedTotal, 2) . ' ETB'
        );

        return [
            'ok'             => true,
            'refunded_count' => $refundedCount,
            'refunded_total' => round($refundedTotal, 2),
            'reservation_no' => $reservationNo,
        ];
    }

    public function confirmReservation(int $id): array
    {
        return $this->transition($id, 'confirmed', ['pending']);
    }

    public function markNoShow(int $id): array
    {
        return $this->transition($id, 'no_show', ['pending', 'confirmed']);
    }

    /**
     * @param array<int,string> $allowedFrom
     * @return array{ok:bool,errors:array<string,string>}
     */
    private function transition(int $id, string $to, array $allowedFrom): array
    {
        $existing = $this->reservations->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_global' => t('reservations.not_found')]];
        }

        $from = (string) $existing['status'];
        if (!in_array($from, $allowedFrom, true)) {
            return ['ok' => false, 'errors' => ['_global' => t('reservations.invalid_transition')]];
        }

        $this->reservations->update($id, ['status' => $to]);

        $resNo   = (string) ($existing['reservation_no'] ?? ('#' . $id));
        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $action  = $to === 'confirmed' ? 'reservation.confirm' : 'reservation.' . $to;
        $this->audit->log(
            $actorId,
            'reservations',
            $action,
            $id,
            "Changed reservation {$resNo} status from {$from} to {$to}"
        );

        return ['ok' => true, 'errors' => []];
    }

    // =================================================================
    // Pricing
    // =================================================================

    /**
     * @return array{subtotal:float,tax_amount:float,service_amount:float,total_amount:float}
     */
    public static function computePricing(
        float $roomRate,
        int $nights,
        float $discount,
        float $taxPercent,
        float $servicePercent,
        float $servicesTotal = 0.0
    ): array {
        $roomSubtotal = round($roomRate * $nights, 2);
        $subtotal     = round($roomSubtotal + $servicesTotal, 2);

        if ($discount < 0) {
            $discount = 0.0;
        }
        if ($discount > $subtotal) {
            $discount = $subtotal;
        }

        $taxableBase   = round($subtotal - $discount, 2);
        $taxAmount     = round($taxableBase * ($taxPercent    / 100), 2);
        $serviceAmount = round($taxableBase * ($servicePercent / 100), 2);
        $totalAmount   = round($taxableBase + $taxAmount + $serviceAmount, 2);

        return [
            'subtotal'       => $subtotal,
            'tax_amount'     => $taxAmount,
            'service_amount' => $serviceAmount,
            'total_amount'   => $totalAmount,
        ];
    }

    // =================================================================
    // Internals
    // =================================================================

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function prepareData(array $input): array
    {
        $nullableString = static function (mixed $v): ?string {
            if ($v === null) {
                return null;
            }
            $s = trim((string) $v);
            return $s === '' ? null : $s;
        };

        $data = [
            'guest_id'        => (int) ($input['guest_id']         ?? 0) ?: null,
            'room_id'         => (int) ($input['room_id']          ?? 0) ?: null,
            'check_in_date'   => (string) ($input['check_in_date']  ?? ''),
            'check_out_date'  => (string) ($input['check_out_date'] ?? ''),
            'adults'          => (int) ($input['adults']            ?? 1),
            'children'        => (int) ($input['children']          ?? 0),
            'booking_source'  => (string) ($input['booking_source'] ?? 'walk_in'),
            'discount_amount' => (float) ($input['discount_amount'] ?? 0),
            'notes'           => $nullableString($input['notes'] ?? null),
        ];

        if (array_key_exists('tax_percent', $input) && $input['tax_percent'] !== null && $input['tax_percent'] !== '') {
            $data['tax_percent'] = (float) $input['tax_percent'];
        }
        if (array_key_exists('service_percent', $input) && $input['service_percent'] !== null && $input['service_percent'] !== '') {
            $data['service_percent'] = (float) $input['service_percent'];
        }

        return $data;
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rules(?int $ignoreReservationId = null): array
    {
        $sources = implode(',', ReservationRepository::SOURCES);

        return [
            'guest_id'        => ['required', 'integer', 'exists:guests,id'],
            'room_id'         => ['required', 'integer', 'exists:rooms,id'],
            'check_in_date'   => ['required', 'date'],
            'check_out_date'  => ['required', 'date', 'after:check_in_date'],
            'adults'          => ['required', 'integer', 'min:1', 'max:20'],
            'children'        => ['integer', 'min:0', 'max:20'],
            'booking_source'  => ['required', 'in:' . $sources],
            'discount_amount' => ['numeric', 'min:0'],
            'notes'           => ['maxlen:2000'],
        ];
    }
}
