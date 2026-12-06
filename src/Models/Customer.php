<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Customer Portal account domain model.
 */
final class Customer extends BaseModel
{
    public function username(): string
    {
        return $this->strVal('username');
    }

    public function fullName(): string
    {
        return $this->strVal('full_name');
    }

    public function email(): string
    {
        return $this->strVal('email');
    }

    public function phone(): string
    {
        return $this->strVal('phone');
    }

    public function preferredLang(): string
    {
        return $this->strVal('preferred_lang', 'en');
    }

    public function isActive(): bool
    {
        return $this->boolVal('is_active');
    }

    public function orderCount(): int
    {
        return $this->intVal('order_count');
    }

    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'             => $this->id(),
            'account_type'   => 'customer',
            'username'       => $this->username(),
            'full_name'      => $this->fullName(),
            'email'          => $this->email(),
            'phone'          => $this->phone(),
            'role_code'      => 'customer',
            'role_name'      => 'Customer',
            'preferred_lang' => $this->preferredLang(),
            'is_active'      => $this->isActive(),
            'order_count'    => $this->orderCount(),
        ];
    }
}
