<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Staff User domain model.
 */
final class User extends BaseModel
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

    public function roleCode(): string
    {
        return $this->strVal('role_code', 'staff');
    }

    public function roleName(): string
    {
        return $this->strVal('role_name', ucfirst($this->roleCode()));
    }

    public function isActive(): bool
    {
        return $this->boolVal('is_active');
    }

    public function preferredLang(): string
    {
        return $this->strVal('preferred_lang', 'en');
    }

    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'             => $this->id(),
            'account_type'   => 'staff',
            'username'       => $this->username(),
            'full_name'      => $this->fullName(),
            'email'          => $this->email(),
            'phone'          => $this->phone(),
            'role_code'      => $this->roleCode(),
            'role_name'      => $this->roleName(),
            'preferred_lang' => $this->preferredLang(),
            'is_active'      => $this->isActive(),
        ];
    }
}
