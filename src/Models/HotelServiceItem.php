<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Hotel Service / Menu Catalog item domain model.
 */
final class HotelServiceItem extends BaseModel
{
    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'          => $this->id(),
            'code'        => $this->strVal('code'),
            'name'        => $this->strVal('name'),
            'description' => $this->strVal('description'),
            'price'       => $this->floatVal('price'),
            'is_active'   => $this->boolVal('is_active'),
        ];
    }
}
