<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Database
 * =========================================================
 * PDO wrapper — the ONLY place in the app that talks to MySQL.
 *
 * Usage:
 *   $db = Database::instance();     // get the singleton (auto-loads config)
 *   $rows = $db->fetchAll('SELECT * FROM rooms WHERE status = ?', ['available']);
 *   $row  = $db->fetchOne('SELECT * FROM guests WHERE id = ?', [42]);
 *   $id   = $db->insert('INSERT INTO payments ...', [...]);
 *   $db->execute('UPDATE rooms SET status = ? WHERE id = ?', ['occupied', 5]);
 *
 * Transactions:
 *   $db->transaction(function (Database $db) {
 *       $db->execute('UPDATE reservations ...');
 *       $db->execute('INSERT INTO payments ...');
 *   });
 *
 * Design:
 *   - Singleton: one connection per request
 *   - Self-sufficient: loads config on first call if needed
 *   - Prepared statements only; never string concatenation
 *   - utf8mb4 charset at connection level
 *   - Session timezone set to Africa/Addis_Ababa (+03:00)
 *   - Exceptions on all failures (never silent)
 * =========================================================
 */
final class Database
{
    private static ?self $instance = null;

    private PDO $pdo;

    /**
     * Private constructor — use Database::instance() instead.
     *
     * @param array{host:string,port:int,name:string,user:string,pass:string,charset:string} $config
     */
    private function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['name'],
            $config['charset']
        );

        $initCmdAttr = class_exists(\Pdo\Mysql::class)
            ? \Pdo\Mysql::ATTR_INIT_COMMAND
            : PDO::MYSQL_ATTR_INIT_COMMAND;

        $options = [
            // Throw exceptions on errors (never silently return false)
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,

            // Return associative arrays by default
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Real server-side prepared statements (not emulated client-side).
            // Security upgrade: even if PDO had a bug, the DB itself parses
            // the SQL and parameter list separately.
            PDO::ATTR_EMULATE_PREPARES   => false,

            // Persistent connections can cause stale state on shared hosting.
            PDO::ATTR_PERSISTENT         => false,

            // Set session timezone and charset at connect time.
            $initCmdAttr =>
                "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+03:00'",
        ];

        // Optional TLS/SSL CA certificate for remote/public cloud MySQL databases
        // Supports either a file path OR inline PEM text (e.g. Aiven/TiDB CA env var).
        $sslCa = trim((string) ($config['ssl_ca'] ?? ''));
        if ($sslCa !== '' && str_contains($sslCa, '-----BEGIN ')) {
            $pemText = str_replace('\n', "\n", $sslCa);
            $pemFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'welabu_db_ca.pem';
            if (!is_file($pemFile) || @file_get_contents($pemFile) !== $pemText) {
                @file_put_contents($pemFile, $pemText);
            }
            $sslCa = $pemFile;
        }
        if ($sslCa !== '' && is_file($sslCa)) {
            $sslCaAttr = class_exists(\Pdo\Mysql::class) && defined('\Pdo\Mysql::ATTR_SSL_CA')
                ? \Pdo\Mysql::ATTR_SSL_CA
                : (defined('PDO::MYSQL_ATTR_SSL_CA') ? PDO::MYSQL_ATTR_SSL_CA : null);
            $sslVerifyAttr = class_exists(\Pdo\Mysql::class) && defined('\Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
                ? \Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT
                : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT : null);
            if ($sslCaAttr !== null) {
                $options[$sslCaAttr] = $sslCa;
            }
            if ($sslVerifyAttr !== null) {
                $options[$sslVerifyAttr] = (bool) ($config['ssl_verify'] ?? true);
            }
        }

        try {
            $this->pdo = new PDO($dsn, $config['user'], $config['pass'], $options);
        } catch (PDOException $e) {
            // Never leak credentials in the error. Log context internally,
            // throw a generic message to the caller.
            $this->logConnectionError($e);
            throw new RuntimeException(
                'Database connection failed. Check logs for details.'
            );
        }
    }

    /**
     * Return (and lazily create) the singleton instance.
     *
     * If no config is passed and the singleton doesn't exist yet,
     * we load it ourselves from config/config.php. This means any
     * caller — helper or class — can safely call Database::instance()
     * without worrying about initialization order.
     *
     * @param array<string,mixed>|null $config
     */
    public static function instance(?array $config = null): self
    {
        if (self::$instance === null) {
            if ($config === null) {
                // Load the config file once to get DB credentials.
                $fullConfig = require dirname(__DIR__, 2) . '/config/config.php';

                if (!is_array($fullConfig) || !is_array($fullConfig['db'] ?? null)) {
                    throw new RuntimeException(
                        'Database config not found in config/config.php.'
                    );
                }

                $config = $fullConfig['db'];
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    /**
     * Allow tests to reset the singleton (useful in PHPUnit setup/teardown).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Get the underlying PDO handle (rare — prefer wrapper methods).
     */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    // -----------------------------------------------------------------
    // Query methods
    // -----------------------------------------------------------------

    /**
     * Run a prepared statement and return the PDOStatement.
     *
     * @param array<string|int,mixed> $params
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            $this->logQueryError($sql, $params, $e);
            throw $e;
        }
    }

    /**
     * Fetch all rows as an array of associative arrays.
     *
     * @param array<string|int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        /** @var array<int,array<string,mixed>> $rows */
        $rows = $this->query($sql, $params)->fetchAll();
        return $rows;
    }

    /**
     * Fetch a single row, or null if not found.
     *
     * @param array<string|int,mixed> $params
     * @return array<string,mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        /** @var array<string,mixed>|false $row */
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Fetch a single scalar value (first column of first row).
     * Returns $default if there is no row.
     *
     * @param array<string|int,mixed> $params
     */
    public function fetchValue(string $sql, array $params = [], mixed $default = null): mixed
    {
        $value = $this->query($sql, $params)->fetchColumn();
        return $value === false ? $default : $value;
    }

    /**
     * Execute an INSERT/UPDATE/DELETE. Returns affected row count.
     *
     * @param array<string|int,mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    /**
     * Execute an INSERT and return the new auto-increment id.
     *
     * @param array<string|int,mixed> $params
     */
    public function insert(string $sql, array $params = []): int
    {
        $this->query($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    // -----------------------------------------------------------------
    // Transactions
    // -----------------------------------------------------------------

    /**
     * Run a callable inside a transaction.
     *
     * Commits on normal return; rolls back on any Throwable.
     * Nested calls reuse the same transaction (no implicit savepoints).
     *
     * @template T
     * @param  callable(Database):T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $alreadyInTransaction = $this->pdo->inTransaction();

        if (!$alreadyInTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $callback($this);

            if (!$alreadyInTransaction) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            if (!$alreadyInTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // Convenience accessors
    // -----------------------------------------------------------------

    /**
     * Get the primary key of the last inserted row.
     */
    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    // -----------------------------------------------------------------
    // Internal logging (never leaks credentials to the caller)
    // -----------------------------------------------------------------

    private function logConnectionError(PDOException $e): void
    {
        $this->logToFile(
            'Database CONNECTION error: ' . $e->getMessage()
        );
    }

    /**
     * @param array<string|int,mixed> $params
     */
    private function logQueryError(string $sql, array $params, PDOException $e): void
    {
        $safeParams = $this->redactSensitiveParams($params);
        $this->logToFile(sprintf(
            "Database QUERY error: %s\nSQL: %s\nParams: %s",
            $e->getMessage(),
            $sql,
            json_encode($safeParams, JSON_UNESCAPED_UNICODE) ?: '[]'
        ));
    }

    /**
     * Redact obvious sensitive fields from logged parameters.
     *
     * @param array<string|int,mixed> $params
     * @return array<string|int,mixed>
     */
    private function redactSensitiveParams(array $params): array
    {
        $sensitive = ['password', 'password_hash', 'token', '_token', 'csrf'];
        foreach ($params as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            $lower = strtolower($key);
            foreach ($sensitive as $needle) {
                if (str_contains($lower, $needle)) {
                    $params[$key] = '***redacted***';
                    break;
                }
            }
        }
        return $params;
    }

    /**
     * Write a line to storage/logs/db.log.
     * Never throws — logging must not break the request.
     */
    private function logToFile(string $message): void
    {
        try {
            $logDir = defined('LOG_PATH')
                ? LOG_PATH
                : dirname(__DIR__, 2) . '/storage/logs';

            if (!is_dir($logDir)) {
                @mkdir($logDir, 0775, true);
            }

            $file = $logDir . '/db.log';
            $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
            @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // Swallow — logging failures must never break the app.
        }
    }
}
