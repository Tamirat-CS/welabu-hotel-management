<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use RuntimeException;

/**
 * Repository
 * =========================================================
 * Base class for all data-access repositories.
 *
 * Subclasses define:
 *   protected string $table       = 'guests';
 *   protected string $primaryKey  = 'id';
 *   protected array  $fillable    = ['guest_no', 'given_name', ...];
 *   protected bool   $timestamps  = true;   // auto-manage created_at/updated_at
 *   protected bool   $softDelete  = false;  // use deleted_at column
 *
 * All queries go through the Database class (PDO, prepared statements).
 *
 * Example usage in a subclass:
 *   $repo = new GuestRepository($db);
 *   $repo->findAll();
 *   $repo->findById(42);
 *   $repo->findBy(['phone' => '+251...']);
 *   $repo->insert(['guest_no' => 'G-2025-0009', ...]);
 *   $repo->update(42, ['notes' => 'VIP']);
 *   $repo->delete(42);
 * =========================================================
 */
abstract class Repository
{
    /** Table name. Subclass MUST override. */
    protected string $table = '';

    /** Primary key column. Default 'id'. */
    protected string $primaryKey = 'id';

    /**
     * Columns that can be written via insert()/update().
     * Anything not in this list is ignored (mass-assignment protection).
     *
     * @var array<int,string>
     */
    protected array $fillable = [];

    /** Auto-manage created_at / updated_at if the table has them. */
    protected bool $timestamps = true;

    /** Use deleted_at soft-delete semantics. */
    protected bool $softDelete = false;

    /** Default ORDER BY for findAll(). */
    protected string $defaultOrder = '';

    public function __construct(
        protected Database $db
    ) {
        if ($this->table === '') {
            throw new RuntimeException(
                static::class . ' must define a $table property.'
            );
        }
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * Find all rows (respects soft-delete).
     *
     * @return array<int,array<string,mixed>>
     */
    public function findAll(string $orderBy = '', int $limit = 0, int $offset = 0): array
    {
        $sql = "SELECT * FROM `{$this->table}`";
        $sql .= $this->softDeleteCondition();
        $sql .= $this->orderClause($orderBy);

        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $limit;
            if ($offset > 0) {
                $sql .= ' OFFSET ' . (int) $offset;
            }
        }

        return $this->db->fetchAll($sql);
    }

    /**
     * Find a single row by primary key.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int|string $id): ?array
    {
        $sql = "SELECT * FROM `{$this->table}` WHERE `{$this->primaryKey}` = ?";
        if ($this->softDelete) {
            $sql .= ' AND `deleted_at` IS NULL';
        }
        $sql .= ' LIMIT 1';

        return $this->db->fetchOne($sql, [$id]);
    }

    /**
     * Find a single row by any column value.
     *
     * @return array<string,mixed>|null
     */
    public function findByOne(string $column, mixed $value): ?array
    {
        $this->assertColumnIsSafe($column);

        $sql = "SELECT * FROM `{$this->table}` WHERE `{$column}` = ?";
        if ($this->softDelete) {
            $sql .= ' AND `deleted_at` IS NULL';
        }
        $sql .= ' LIMIT 1';

        return $this->db->fetchOne($sql, [$value]);
    }

    /**
     * Find rows matching column => value pairs (all conditions AND'ed).
     *
     * @param array<string,mixed> $conditions
     * @return array<int,array<string,mixed>>
     */
    public function findBy(array $conditions, string $orderBy = '', int $limit = 0, int $offset = 0): array
    {
        if ($conditions === []) {
            return $this->findAll($orderBy, $limit, $offset);
        }

        $where = [];
        $params = [];
        foreach ($conditions as $col => $val) {
            $this->assertColumnIsSafe((string) $col);
            $where[] = "`{$col}` = ?";
            $params[] = $val;
        }

        $sql = "SELECT * FROM `{$this->table}` WHERE " . implode(' AND ', $where);
        if ($this->softDelete) {
            $sql .= ' AND `deleted_at` IS NULL';
        }
        $sql .= $this->orderClause($orderBy);

        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $limit;
            if ($offset > 0) {
                $sql .= ' OFFSET ' . (int) $offset;
            }
        }

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Check if a row exists with the given column/value.
     */
    public function exists(string $column, mixed $value): bool
    {
        $this->assertColumnIsSafe($column);

        $sql = "SELECT 1 FROM `{$this->table}` WHERE `{$column}` = ?";
        if ($this->softDelete) {
            $sql .= ' AND `deleted_at` IS NULL';
        }
        $sql .= ' LIMIT 1';

        return $this->db->fetchValue($sql, [$value]) !== null;
    }

    /**
     * Count rows (respects soft-delete).
     *
     * @param array<string,mixed> $conditions
     */
    public function count(array $conditions = []): int
    {
        $sql    = "SELECT COUNT(*) FROM `{$this->table}` WHERE 1=1";
        $params = [];

        if ($this->softDelete) {
            $sql .= ' AND `deleted_at` IS NULL';
        }

        foreach ($conditions as $col => $val) {
            $this->assertColumnIsSafe((string) $col);
            $sql .= " AND `{$col}` = ?";
            $params[] = $val;
        }

        return (int) $this->db->fetchValue($sql, $params, 0);
    }

    /**
     * Paginate a query. Returns a structured result for list views.
     *
     * @param array<string,mixed> $conditions
     * @return array{
     *   items: array<int,array<string,mixed>>,
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   last_page: int,
     *   from: int,
     *   to: int
     * }
     */
    public function paginate(int $page = 1, int $perPage = 20, array $conditions = [], string $orderBy = ''): array
    {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);

        $total    = $this->count($conditions);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $lastPage);

        $offset = ($page - 1) * $perPage;
        $items  = $this->findBy($conditions, $orderBy, $perPage, $offset);

        $from = $total > 0 ? $offset + 1 : 0;
        $to   = min($offset + $perPage, $total);

        return [
            'items'     => $items,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => $lastPage,
            'from'      => $from,
            'to'        => $to,
        ];
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Insert a row. Returns the new primary key.
     *
     * @param array<string,mixed> $data
     */
    public function insert(array $data): int
    {
        $data = $this->filterFillable($data);

        if ($this->timestamps) {
            $now = date('Y-m-d H:i:s');
            $data['created_at'] = $data['created_at'] ?? $now;
            $data['updated_at'] = $data['updated_at'] ?? $now;
        }

        if ($data === []) {
            throw new InvalidArgumentException(
                'No fillable columns provided for insert on ' . $this->table
            );
        }

        $columns      = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');

        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $this->table,
            implode('`, `', $columns),
            implode(', ', $placeholders)
        );

        return $this->db->insert($sql, array_values($data));
    }

    /**
     * Update a row by primary key. Returns number of affected rows.
     *
     * @param array<string,mixed> $data
     */
    public function update(int|string $id, array $data): int
    {
        $data = $this->filterFillable($data);

        if ($this->timestamps) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        if ($data === []) {
            return 0;
        }

        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            $set[]    = "`{$col}` = ?";
            $params[] = $val;
        }
        $params[] = $id;

        $sql = sprintf(
            'UPDATE `%s` SET %s WHERE `%s` = ?',
            $this->table,
            implode(', ', $set),
            $this->primaryKey
        );

        return $this->db->execute($sql, $params);
    }

    /**
     * Update all rows matching conditions.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $conditions
     */
    public function updateWhere(array $data, array $conditions): int
    {
        $data = $this->filterFillable($data);

        if ($this->timestamps) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        if ($data === [] || $conditions === []) {
            throw new InvalidArgumentException(
                'updateWhere requires non-empty data AND conditions.'
            );
        }

        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            $set[]    = "`{$col}` = ?";
            $params[] = $val;
        }

        $where = [];
        foreach ($conditions as $col => $val) {
            $this->assertColumnIsSafe((string) $col);
            $where[]  = "`{$col}` = ?";
            $params[] = $val;
        }

        $sql = sprintf(
            'UPDATE `%s` SET %s WHERE %s',
            $this->table,
            implode(', ', $set),
            implode(' AND ', $where)
        );

        return $this->db->execute($sql, $params);
    }

    /**
     * Delete a row by primary key.
     * If soft-delete is enabled, sets deleted_at instead.
     */
    public function delete(int|string $id): int
    {
        if ($this->softDelete) {
            return $this->db->execute(
                "UPDATE `{$this->table}` SET `deleted_at` = ? WHERE `{$this->primaryKey}` = ?",
                [date('Y-m-d H:i:s'), $id]
            );
        }

        return $this->db->execute(
            "DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = ?",
            [$id]
        );
    }

    // -----------------------------------------------------------------
    // Helpers for subclasses
    // -----------------------------------------------------------------

    /**
     * Escape-safe access to the table name.
     */
    protected function table(): string
    {
        return $this->table;
    }

    /**
     * Escape-safe access to the primary key column.
     */
    protected function primaryKey(): string
    {
        return $this->primaryKey;
    }

    /**
     * Return the underlying database connection (for custom queries in subclasses).
     */
    protected function db(): Database
    {
        return $this->db;
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    /**
     * Keep only columns listed in $fillable.
     * Prevents attackers from inserting/updating columns they shouldn't.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    protected function filterFillable(array $data): array
    {
        if ($this->fillable === []) {
            return $data;
        }

        $filtered = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $this->fillable, true)) {
                $filtered[$key] = $value;
            }
        }
        return $filtered;
    }

    /**
     * Guard against SQL injection via column names in identifiers.
     * Column names must match [A-Za-z_][A-Za-z0-9_]*.
     */
    protected function assertColumnIsSafe(string $column): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException(
                "Unsafe column name: {$column}"
            );
        }
    }

    /**
     * Build "AND deleted_at IS NULL" fragment if soft-delete is on.
     */
    protected function softDeleteCondition(): string
    {
        return $this->softDelete ? ' WHERE `deleted_at` IS NULL' : '';
    }

    /**
     * Build ORDER BY clause (respects defaultOrder).
     */
    protected function orderClause(string $orderBy = ''): string
    {
        $order = trim($orderBy) !== '' ? trim($orderBy) : trim($this->defaultOrder);
        return $order === '' ? '' : ' ORDER BY ' . $order;
    }
}
