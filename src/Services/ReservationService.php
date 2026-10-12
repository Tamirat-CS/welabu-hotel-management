<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\DoubleBookingException;
use App\Repositories\GuestRepository;
use App\Repositories\ReservationRepository;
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
 * Tax and service percents come from the `settings` table via setting().
 *
 * Concurrency:
 *   createReservation() locks the room row (SELECT ... FOR UPDATE)
 *   before the overlap check. This serializes concurrent bookings on
 *   the same room and prevents double-booking.
 * =========================================================
 */
final class ReservationService
{
    private ReservationRepository $reservations;
    private GuestRepository $guests;
    private RoomRepository $rooms;
    private RoomTypeRepository $roomTypes;
    private AvailabilityService $availability;
    private Database $db;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?GuestRepository $guests = null,
        ?RoomRepository $rooms = null,
        ?RoomTypeRepository $roomTypes = null,
        ?AvailabilityService $availability = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->guests       = $guests       ?? new GuestRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->roomTypes    = $roomTypes    ?? new RoomTypeRepository($this->db);
        $this->availability = $availability ?? new AvailabilityService($this->reservations);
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

        // --- Pre-transaction cheap validations ---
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

        // --- Pricing (snapshot at booking time) ---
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

        // --- Transactional create with row lock ---
        try {
            $id = $this->db->transaction(function (Database $db) use (
                $data, $room, $nights, $roomRate, $taxPercent, $servicePercent,
                $discount, $pricing, $createdBy, $checkIn, $checkOut
            ): int {
                // 1. Acquire exclusive row lock on the room.
                //    Blocks any concurrent booking for this room until commit.
                $this->reservations->lockRoom((int) $room['id']);

                // 2. Now safe to check for overlaps — any prior transaction
                //    either committed or rolled back before we acquired the lock.
                if ($this->reservations->hasOverlap((int) $room['id'], $checkIn, $checkOut)) {
                    throw new DoubleBookingException(
                        (int) $room['id'],
                        $checkIn,
                        $checkOut
                    );
                }

                // 3. Generate reservation number (also under FOR UPDATE).
                $reservationNo = $this->reservations->generateReservationNo();

                // 4. Insert.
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

        return [
            'ok'          => true,
            'errors'      => [],
            'reservation' => $this->reservations->findByIdWithMeta($id),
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

        $status = (string) $existing['status'];
        $canChangeCore = in_array($status, ['pending', 'confirmed'], true);

        $data = $this->prepareData($input);

        if (!$canChangeCore) {
            foreach ([
                'guest_id', 'room_id', 'check_in_date', 'check_out_date',
                'adults', 'children', 'booking_source',
            ] as $f) {
                $data[$f] = $existing[$f];
            }
        }

        $result = Validator::validate($data, $this->rules($id));
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'reservation' => null];
        }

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
            $roomType = $this->roomTypes->findById((int) $room['room_type_id']);
            if ($roomType === null) {
                return [
                    'ok'          => false,
                    'errors'      => ['room_id' => t('validation.exists')],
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
            $taxPercent     = (float) ($existing['tax_percent']    ?: setting('tax.vat_percent', 15.0));
            $servicePercent = (float) ($existing['service_percent'] ?: setting('tax.service_percent', 10.0));
            $discount       = (float) ($data['discount_amount'] ?? 0);

            $pricing = self::computePricing(
                roomRate: $roomRate,
                nights: $nights,
                discount: $discount,
                taxPercent: $taxPercent,
                servicePercent: $servicePercent,
                servicesTotal: 0.0
            );

            // Transactional update with row lock
            try {
                $this->db->transaction(function (Database $db) use (
                    $id, $data, $room, $checkIn, $checkOut, $nights,
                    $roomRate, $taxPercent, $servicePercent, $discount, $pricing, $existing
                ): void {
                    $this->reservations->lockRoom((int) $room['id']);

                    if ($this->reservations->hasOverlap((int) $room['id'], $checkIn, $checkOut, $id)) {
                        throw new DoubleBookingException(
                            (int) $room['id'],
                            $checkIn,
                            $checkOut
                        );
                    }

                    $data['room_type_id']   = (int) $room['room_type_id'];
                    $data['nights']         = $nights;
                    $data['room_rate']      = $roomRate;
                    $data['subtotal']       = $pricing['subtotal'];
                    $data['tax_amount']     = $pricing['tax_amount'];
                    $data['service_amount'] = $pricing['service_amount'];
                    $data['total_amount']   = $pricing['total_amount'];
                    $data['balance_amount'] = round($pricing['total_amount'] - (float) $existing['paid_amount'], 2);

                    $this->reservations->update($id, $data);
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
        } else {
            // Locked reservation — only notes/discount updated, no lock needed
            $this->reservations->update($id, $data);
        }

        return [
            'ok'          => true,
            'errors'      => [],
            'reservation' => $this->reservations->findByIdWithMeta($id),
        ];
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

        return ['ok' => true, 'errors' => []];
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
