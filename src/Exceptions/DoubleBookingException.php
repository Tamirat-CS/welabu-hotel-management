<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * DoubleBookingException
 * =========================================================
 * Thrown when a reservation would overlap with an existing
 * blocking reservation for the same room.
 *
 * Caught in ReservationService::createReservation() and
 * updateReservation() and mapped to a friendly user error.
 * =========================================================
 */
final class DoubleBookingException extends RuntimeException
{
    /** @var int */
    public $roomId;

    /** @var string */
    public $checkIn;

    /** @var string */
    public $checkOut;

    public function __construct(
        int $roomId,
        string $checkIn,
        string $checkOut,
        string $message = ''
    ) {
        $this->roomId   = $roomId;
        $this->checkIn  = $checkIn;
        $this->checkOut = $checkOut;

        parent::__construct(
            $message !== ''
                ? $message
                : "Room {$roomId} is already booked for {$checkIn}..{$checkOut}"
        );
    }
}
