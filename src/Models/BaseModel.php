<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

/**
 * BaseModel
 * =========================================================
 * Shared lightweight OOP domain model foundation wrapping
 * database/repository rows cleanly with strict type helpers
 * and JSON serialization.
 * =========================================================
 */
abstract class BaseModel implements JsonSerializable
{
    /** @var array<string,mixed> */
    protected array $attributes = [];

    /**
     * @param array<string,mixed> $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->attributes = $attributes;
    }

    /**
     * Hydrate a model instance from a database/repository row.
     *
     * @param array<string,mixed> $row
     */
    public static function fromRow(array $row): static
    {
        return new static($row);
    }

    /**
     * Hydrate an array of models from repository rows.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,static>
     */
    public static function fromRows(array $rows): array
    {
        return array_map(static fn (array $r): static => static::fromRow($r), $rows);
    }

    public function id(): int
    {
        return (int) ($this->attributes['id'] ?? 0);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    protected function strVal(string $key, string $default = ''): string
    {
        return (string) ($this->attributes[$key] ?? $default);
    }

    protected function intVal(string $key, int $default = 0): int
    {
        return (int) ($this->attributes[$key] ?? $default);
    }

    protected function floatVal(string $key, float $default = 0.0): float
    {
        return (float) ($this->attributes[$key] ?? $default);
    }

    protected function boolVal(string $key): bool
    {
        return (int) ($this->attributes[$key] ?? 0) === 1 || ($this->attributes[$key] ?? false) === true;
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Public API representation (subclasses override to strip sensitive fields).
     *
     * @return array<string,mixed>
     */
    abstract public function toPublicArray(): array;

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toPublicArray();
    }
}
