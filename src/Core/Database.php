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
    private static ?string $lastConnectionError = null;
    /** @var array<string,mixed>|null */
    private static ?array $lastConfigMeta = null;

    private PDO $pdo;

    /**
     * Private constructor — use Database::instance() instead.
     *
     * @param array<string,mixed> $config
     */
    private function __construct(array $config)
    {
        self::$lastConfigMeta = [
            'host'   => (string) ($config['host'] ?? '127.0.0.1'),
            'port'   => (int) ($config['port'] ?? 3306),
            'name'   => (string) ($config['name'] ?? ''),
            'source' => (string) ($config['source'] ?? 'env'),
            'tls'    => !empty($config['ssl_needed']) || !empty($config['ssl_ca']),
        ];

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
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => false,
            PDO::ATTR_TIMEOUT            => 6,
            $initCmdAttr =>
                "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+03:00'",
        ];

        // Optional TLS/SSL CA certificate for remote/public cloud MySQL databases
        // Supports either a file path OR inline PEM text (single-line or multi-line).
        $sslCa = trim((string) ($config['ssl_ca'] ?? ''));
        if ($sslCa !== '' && str_contains($sslCa, '-----BEGIN ')) {
            $pemText = self::normalizePem($sslCa);
            $pemFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'welabu_db_ca.pem';
            if (!is_file($pemFile) || @file_get_contents($pemFile) !== $pemText) {
                @file_put_contents($pemFile, $pemText);
            }
            $sslCa = $pemFile;
        } elseif ($sslCa !== '' && !is_file($sslCa)) {
            $sslCa = '';
        }

        $sslCaAttr = class_exists(\Pdo\Mysql::class) && defined('\Pdo\Mysql::ATTR_SSL_CA')
            ? \Pdo\Mysql::ATTR_SSL_CA
            : (defined('PDO::MYSQL_ATTR_SSL_CA') ? PDO::MYSQL_ATTR_SSL_CA : null);
        $sslVerifyAttr = class_exists(\Pdo\Mysql::class) && defined('\Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            ? \Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT
            : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT : null);

        if ($sslCa !== '' && is_file($sslCa) && $sslCaAttr !== null) {
            $options[$sslCaAttr] = $sslCa;
        }
        if ($sslVerifyAttr !== null && ($sslCa !== '' || !empty($config['ssl_needed']) || array_key_exists('ssl_verify', $config))) {
            $options[$sslVerifyAttr] = (bool) ($config['ssl_verify'] ?? true);
        }

        try {
            $this->pdo = $this->connectWithInitFallback($dsn, (string) $config['user'], (string) $config['pass'], $options, $initCmdAttr);
            self::$lastConnectionError = null;
        } catch (PDOException $e) {
            $errMsg = $e->getMessage();
            // If strict CA / inline PEM handshake failed ([2002] Cannot connect to MySQL using SSL) or cloud demands TLS,
            // retry cleanly once using the container's system CA bundle with encrypted transport.
            if ($sslCaAttr !== null && (stripos($errMsg, 'using SSL') !== false || stripos($errMsg, 'insecure transport') !== false || stripos($errMsg, 'SSL') !== false)) {
                $sysCa = self::findSystemCaBundle();
                if ($sysCa !== '') {
                    $retryOpts = $options;
                    $retryOpts[$sslCaAttr] = $sysCa;
                    if ($sslVerifyAttr !== null) {
                        $retryOpts[$sslVerifyAttr] = false;
                    }
                    try {
                        $this->pdo = $this->connectWithInitFallback($dsn, (string) $config['user'], (string) $config['pass'], $retryOpts, $initCmdAttr);
                        self::$lastConnectionError = null;
                        return;
                    } catch (PDOException $retryEx) {
                        $e = $retryEx;
                    }
                }
            }
            $this->logConnectionError($e);
            self::$lastConnectionError = $this->sanitizeConnectionError($e);
            throw new RuntimeException(
                'Database connection failed. Check logs for details.'
            );
        }
    }

    /**
     * Connect with fallback if a cloud MySQL proxy rejects changing session time_zone in INIT_COMMAND.
     *
     * @param array<int|string,mixed> $options
     */
    private function connectWithInitFallback(string $dsn, string $user, string $pass, array $options, int $initCmdAttr): PDO
    {
        try {
            return new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            $errMsg = $e->getMessage();
            if (stripos($errMsg, 'time_zone') !== false || stripos($errMsg, 'Unknown or incorrect time zone') !== false) {
                $options[$initCmdAttr] = 'SET NAMES utf8mb4';
                return new PDO($dsn, $user, $pass, $options);
            }
            throw $e;
        }
    }

    private static function normalizePem(string $raw): string
    {
        $pem = str_replace(['\\r\\n', '\\n', "\r\n", "\r"], "\n", trim($raw));
        if (preg_match_all('/-----BEGIN ([A-Z0-9 ]+)-----(.*?)-----END \1-----/s', $pem, $matches, PREG_SET_ORDER)) {
            $blocks = [];
            foreach ($matches as $m) {
                $label = trim($m[1]);
                $body  = preg_replace('/\s+/', '', $m[2]) ?? '';
                if ($body !== '') {
                    $blocks[] = "-----BEGIN {$label}-----\n" . chunk_split($body, 64, "\n") . "-----END {$label}-----\n";
                }
            }
            if ($blocks !== []) {
                return implode('', $blocks);
            }
        }
        return $pem;
    }

    private static function findSystemCaBundle(): string
    {
        foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem', '/etc/pki/tls/certs/ca-bundle.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $sysCa) {
            if (is_file($sysCa)) {
                return $sysCa;
            }
        }
        return '';
    }

    /**
     * Sanitized, non-secret connection diagnostic for health checks and setup hints.
     */
    public static function connectionDiagnostic(): string
    {
        $meta = self::$lastConfigMeta;
        if ($meta === null) {
            try {
                $full = require dirname(__DIR__, 2) . '/config/config.php';
                $dbCfg = is_array($full['db'] ?? null) ? $full['db'] : [];
                $meta = [
                    'host'   => (string) ($dbCfg['host'] ?? '127.0.0.1'),
                    'port'   => (int) ($dbCfg['port'] ?? 3306),
                    'name'   => (string) ($dbCfg['name'] ?? ''),
                    'source' => (string) ($dbCfg['source'] ?? 'local_default'),
                    'tls'    => !empty($dbCfg['ssl_needed']) || !empty($dbCfg['ssl_ca']),
                ];
            } catch (Throwable) {
                return 'Database configuration could not be read.';
            }
        }

        if (($meta['source'] ?? '') === 'local_default' && in_array($meta['host'] ?? '', ['127.0.0.1', 'localhost', ''], true)) {
            return 'No public cloud DATABASE_URL or DB_HOST is set in Environment (still pointing to localhost 127.0.0.1). Add DATABASE_URL from a remote MySQL provider (such as TiDB Cloud Serverless or Aiven) in Render Environment.';
        }

        $target = ($meta['host'] ?? 'unknown') . ':' . (int) ($meta['port'] ?? 3306) . '/' . ($meta['name'] ?? '')
            . (!empty($meta['tls']) ? ' [TLS]' : ' [no-TLS]');
        $err = self::$lastConnectionError ?? 'Connection failed';
        return "Target {$target} -> {$err}";
    }

    private function sanitizeConnectionError(PDOException $e): string
    {
        $msg = trim($e->getMessage());
        $msg = preg_replace('/password\s*=\s*\S+/i', 'password=***', $msg) ?? $msg;
        return mb_substr($msg, 0, 220);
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
