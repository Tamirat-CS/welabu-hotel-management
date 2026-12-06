<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Reservation domain model.
 */
final class Reservation extends BaseModel
{
    public function reservationNo(): string
    {
        return $this->strVal('reservation_no');
    }

    public function guestName(): string
    {
        return $this->strVal('guest_name');
    }

    public function roomNumber(): string
    {
        return $this->strVal('room_number');
    }

    public function checkInDate(): string
    {
        return $this->strVal('check_in_date');
    }

    public function checkOutDate(): string
    {
        return $this->strVal('check_out_date');
    }

    public function status(): string
    {
        return $this->strVal('status', 'pending');
    }

    public function totalAmount(): float
    {
        return $this->floatVal('total_amount');
    }

    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'             => $this->id(),
            'reservation_no' => $this->reservationNo(),
            'guest_name'     => $this->guestName(),
            'room_number'    => $this->roomNumber(),
            'check_in_date'  => $this->checkInDate(),
            'check_out_date' => $this->checkOutDate(),
            'status'         => $this->status(),
            'total_amount'   => $this->totalAmount(),
        ];
    }
}
