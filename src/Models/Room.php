<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Room domain model.
 */
final class Room extends BaseModel
{
    public function roomNumber(): string
    {
        return $this->strVal('room_number');
    }

    public function status(): string
    {
        return $this->strVal('status', 'available');
    }

    public function housekeepingStatus(): string
    {
        return $this->strVal('housekeeping_status', 'clean');
    }

    public function roomTypeName(): string
    {
        return $this->strVal('room_type_name', $this->strVal('type_name'));
    }

    public function basePrice(): float
    {
        return $this->floatVal('base_price');
    }

    public function isBookable(): bool
    {
        return $this->status() === 'available'
            && in_array($this->housekeepingStatus(), ['clean', 'inspected'], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'                  => $this->id(),
            'room_number'         => $this->roomNumber(),
            'floor_id'            => $this->intVal('floor_id'),
            'room_type_name'      => $this->roomTypeName(),
            'base_price'          => $this->basePrice(),
            'status'              => $this->status(),
            'housekeeping_status' => $this->housekeepingStatus(),
            'is_bookable'         => $this->isBookable(),
        ];
    }
}
