<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Mailer
 * =========================================================
 * Zero-dependency transactional email sender supporting:
 *   - 'brevo'   : Brevo HTTP API — free 300 emails/day, HTTPS port 443
 *   - 'webhook' : Free Google Apps Script / HTTP JSON webhook relay
 *   - 'smtp'    : Native PHP socket SMTP client (STARTTLS / SSL / plain + AUTH)
 *   - 'mail'    : Built-in PHP mail()
 *   - 'log'     : Local development outbox at storage/logs/mail.log
 *
 * Configuration priority:
 *   1. Explicit array passed to constructor (used in tests)
 *   2. Database `settings` (`mail.*`) if Admin configured Email/OTP in Settings
 *   3. Environment / `.env` (`config('mail')`)
 * =========================================================
 */
final class Mailer
{
    /** @var array<string,mixed> */
    private array $config;

    /**
     * @param array<string,mixed>|null $mailConfig
     */
    public function __construct(?array $mailConfig = null)
    {
        if ($mailConfig !== null) {
            $this->config = $mailConfig;
            return;
        }

        $base = function_exists('config') ? (array) config('mail', []) : [];
        $this->config = self::mergeDatabaseMailSettings($base);
    }

    /**
     * Merge non-empty `mail.*` settings from the database over env config.
     * Allows the Admin to configure OTP email delivery directly in `/settings`.
     *
     * @param array<string,mixed> $base
     * @return array<string,mixed>
     */
    private static function mergeDatabaseMailSettings(array $base): array
    {
        $hasSvc = function_exists('service_config');
        $hasSet = function_exists('setting');
        if (!$hasSvc && !$hasSet) {
            return $base;
        }

        try {
            if ($hasSvc) {
                service_config('mail.driver', null, true);
            }
            $read = static function (string $key) use ($hasSvc, $hasSet): mixed {
                if ($hasSvc) {
                    $v = service_config($key, null);
                    if ($v !== null && trim((string) $v) !== '') {
                        return $v;
                    }
                }
                return $hasSet ? setting($key, null) : null;
            };

            $dbDriver = trim((string) ($read('mail.driver') ?? ''));
            if ($dbDriver !== '') {
                $base['driver'] = strtolower($dbDriver);
            }

            $map = [
                'mail.from_address'    => 'from_address',
                'mail.from_name'       => 'from_name',
                'mail.brevo_api_key'   => 'brevo_api_key',
                'mail.webhook_url'     => 'webhook_url',
                'mail.smtp_host'       => 'host',
                'mail.smtp_port'       => 'port',
                'mail.smtp_username'   => 'username',
                'mail.smtp_password'   => 'password',
                'mail.smtp_encryption' => 'encryption',
            ];

            foreach ($map as $settingKey => $cfgKey) {
                $val = $read($settingKey);
                if ($val !== null && trim((string) $val) !== '') {
                    $base[$cfgKey] = $cfgKey === 'port' ? (int) $val : trim((string) $val);
                }
            }
        } catch (\Throwable) {
            // Keep env config if settings table is unavailable
        }

        return $base;
    }

    /**
     * Return the active driver name resolved by this Mailer instance.
     */
    public function driver(): string
    {
        return strtolower((string) ($this->config['driver'] ?? 'log'));
    }

    /**
     * Send an email using the configured driver.
     *
     * @return array{ok:bool, driver:string, error:?string}
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'driver' => 'none', 'error' => 'Invalid recipient email address.'];
        }

        $driver      = $this->driver();
        $fromAddress = (string) ($this->config['from_address'] ?? 'noreply@welabuhotel.et');
        $fromName    = (string) ($this->config['from_name'] ?? 'Welabu Hotel');

        if ($textBody === '') {
            $textBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));
        }

        // ------------------------------------------------------------------
        // BREVO (Sendinblue) HTTP API driver — free 300/day, HTTPS port 443
        // ------------------------------------------------------------------
        if ($driver === 'brevo') {
            $apiKey = trim((string) ($this->config['brevo_api_key'] ?? ''));
            if ($apiKey === '') {
                $this->logMail('brevo_error', $toEmail, $toName, $subject, $textBody, 'Brevo API key not configured.');
                return ['ok' => false, 'driver' => 'brevo', 'error' => 'Brevo API key not configured.'];
            }
            $res = $this->sendBrevo($apiKey, $fromAddress, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
            $this->logMail(
                $res['ok'] ? 'brevo_sent' : 'brevo_error',
                $toEmail,
                $toName,
                $subject,
                $res['ok'] ? '[sent via brevo api]' : $textBody,
                (string) ($res['error'] ?? '')
            );
            return $res;
        }

        // ------------------------------------------------------------------
        // WEBHOOK driver (e.g. free Google Apps Script email relay)
        // ------------------------------------------------------------------
        if ($driver === 'webhook') {
            $webhookUrl = trim((string) ($this->config['webhook_url'] ?? ''));
            if ($webhookUrl === '' || !filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
                $this->logMail('webhook_error', $toEmail, $toName, $subject, $textBody, 'Webhook URL not configured.');
                return ['ok' => false, 'driver' => 'webhook', 'error' => 'Webhook URL is not configured or invalid.'];
            }
            $res = $this->sendWebhook($webhookUrl, $fromAddress, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
            $this->logMail(
                $res['ok'] ? 'webhook_sent' : 'webhook_error',
                $toEmail,
                $toName,
                $subject,
                $res['ok'] ? '[sent via webhook]' : $textBody,
                (string) ($res['error'] ?? '')
            );
            return $res;
        }

        // ------------------------------------------------------------------
        // SMTP driver
        // ------------------------------------------------------------------
        if ($driver === 'smtp') {
            $host = trim((string) ($this->config['host'] ?? ''));
            if ($host === '') {
                $this->logMail('smtp_fallback', $toEmail, $toName, $subject, $textBody, 'SMTP host missing');
                return ['ok' => false, 'driver' => 'smtp', 'error' => 'SMTP host is not configured.'];
            }
            $smtpFrom = (str_contains(strtolower($host), 'gmail.') && filter_var($smtpUser = trim((string) ($this->config['username'] ?? '')), FILTER_VALIDATE_EMAIL))
                ? $smtpUser
                : $fromAddress;
            $res = $this->sendSmtp($smtpFrom, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
            if (!$res['ok']) {
                $this->logMail('smtp_error', $toEmail, $toName, $subject, $textBody, (string) ($res['error'] ?? ''));
            } else {
                $this->logMail('smtp_sent', $toEmail, $toName, $subject, '[redacted in smtp mode]');
            }
            return $res;
        }

        // ------------------------------------------------------------------
        // PHP mail() driver
        // ------------------------------------------------------------------
        if ($driver === 'mail') {
            $boundary = 'bnd_' . bin2hex(random_bytes(12));
            $headers  = [
                'MIME-Version: 1.0',
                'From: ' . $this->formatAddress($fromAddress, $fromName),
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];
            $payload = $this->buildMultipartBody($boundary, $textBody, $htmlBody);
            $sent    = @mail($toEmail, $this->encodeHeader($subject), $payload, implode("\r\n", $headers));
            $this->logMail($sent ? 'mail_sent' : 'mail_failed', $toEmail, $toName, $subject, $textBody);
            return [
                'ok'     => $sent,
                'driver' => 'mail',
                'error'  => $sent ? null : 'PHP mail() returned false.',
            ];
        }

        // Default 'log' driver for local development
        $written = $this->logMail('log', $toEmail, $toName, $subject, $textBody);
        return [
            'ok'     => $written,
            'driver' => 'log',
            'error'  => $written ? null : 'Failed to write mail log.',
        ];
    }

    /**
     * Send via Brevo Transactional Email API v3 (free tier: 300/day, HTTPS).
     *
     * @return array{ok:bool, driver:string, error:?string}
     */
    private function sendBrevo(
        string $apiKey,
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $payload = json_encode([
            'sender'      => ['name' => $fromName, 'email' => $fromAddress],
            'to'          => [['email' => $toEmail, 'name' => $toName !== '' ? $toName : $toEmail]],
            'subject'     => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $textBody,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $res = $this->httpPostJson(
            'https://api.brevo.com/v3/smtp/email',
            ['accept: application/json', 'api-key: ' . $apiKey, 'content-type: application/json'],
            $payload
        );

        if ($res['error'] !== null) {
            return ['ok' => false, 'driver' => 'brevo', 'error' => $res['error']];
        }
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return ['ok' => true, 'driver' => 'brevo', 'error' => null];
        }

        $decoded = json_decode($res['body'], true);
        $errMsg  = is_array($decoded) ? (string) ($decoded['message'] ?? $res['body']) : $res['body'];
        return ['ok' => false, 'driver' => 'brevo', 'error' => "Brevo API HTTP {$res['status']}: {$errMsg}"];
    }

    /**
     * Send via a free HTTPS JSON relay webhook (such as Google Apps Script Web App).
     *
     * @return array{ok:bool, driver:string, error:?string}
     */
    private function sendWebhook(
        string $webhookUrl,
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $payload = json_encode([
            'to'        => $toEmail,
            'toName'    => $toName,
            'from'      => $fromAddress,
            'fromName'  => $fromName,
            'subject'   => $subject,
            'html'      => $htmlBody,
            'text'      => $textBody,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $isGoogleAppsScript = str_contains(strtolower($webhookUrl), 'script.google.com/');
        $res = $this->httpPostJson(
            $webhookUrl,
            ['accept: application/json', 'content-type: application/json'],
            $payload,
            !$isGoogleAppsScript
        );

        if ($res['error'] !== null) {
            return ['ok' => false, 'driver' => 'webhook', 'error' => $res['error']];
        }

        // Google Apps Script runs doPost(e) on Hop 1 and redirects (302) to
        // script.googleusercontent.com/macros/echo to serve ContentService JSON.
        if (
            $isGoogleAppsScript
            && in_array($res['status'], [301, 302, 303], true)
            && is_string($res['location'] ?? null)
            && str_contains(strtolower((string) $res['location']), 'script.googleusercontent.com/macros/echo')
        ) {
            $hop2 = $this->httpGetJson((string) $res['location'], 4);
            if ($hop2['status'] >= 200 && $hop2['status'] < 300 && $hop2['body'] !== '') {
                $decoded = json_decode($hop2['body'], true);
                if (is_array($decoded) && isset($decoded['ok']) && $decoded['ok'] === false) {
                    return ['ok' => false, 'driver' => 'webhook', 'error' => (string) ($decoded['error'] ?? 'Webhook rejected email.')];
                }
            }
            return ['ok' => true, 'driver' => 'webhook', 'error' => null];
        }

        if ($res['status'] >= 200 && $res['status'] < 300) {
            $decoded = json_decode($res['body'], true);
            if (is_array($decoded) && isset($decoded['ok']) && $decoded['ok'] === false) {
                return ['ok' => false, 'driver' => 'webhook', 'error' => (string) ($decoded['error'] ?? 'Webhook rejected email.')];
            }
            if ($isGoogleAppsScript && $decoded === null && stripos($res['body'], '<html') !== false) {
                return ['ok' => false, 'driver' => 'webhook', 'error' => 'Google Apps Script returned an HTML page instead of JSON (ensure Web App access is set to Anyone and authorized).'];
            }
            return ['ok' => true, 'driver' => 'webhook', 'error' => null];
        }

        return ['ok' => false, 'driver' => 'webhook', 'error' => "Webhook HTTP {$res['status']}: " . substr($res['body'], 0, 200)];
    }

    /**
     * Execute an HTTPS request using cURL when loaded, or PHP stream context fallback
     * (so XAMPP Apache works even when php_curl.dll is unavailable).
     *
     * @param array<int,string> $headers
     * @return array{status:int, body:string, location:?string, error:?string}
     */
    private function httpPostJson(
        string $url,
        array $headers,
        string $payload,
        bool $followRedirects = true,
        string $method = 'POST',
        int $timeoutSeconds = 20
    ): array {
        $caFile = $this->resolveCaFile();

        if (function_exists('curl_init')) {
            $redirectLocation = null;
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_FOLLOWLOCATION => $followRedirects,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => $timeoutSeconds,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_IPRESOLVE      => defined('CURL_IPRESOLVE_V4') ? CURL_IPRESOLVE_V4 : 1,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$redirectLocation): int {
                    if (stripos($headerLine, 'location:') === 0) {
                        $redirectLocation = trim(substr($headerLine, 9));
                    }
                    return strlen($headerLine);
                },
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST]       = true;
                $opts[CURLOPT_POSTFIELDS] = $payload;
            }
            if ($caFile !== '') {
                $opts[CURLOPT_CAINFO] = $caFile;
            }
            curl_setopt_array($ch, $opts);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            if ($curlErr !== '') {
                return ['status' => 0, 'body' => '', 'location' => $redirectLocation, 'error' => 'cURL error: ' . $curlErr];
            }
            return [
                'status'   => $httpCode,
                'body'     => is_string($response) ? $response : '',
                'location' => $redirectLocation,
                'error'    => null,
            ];
        }

        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
            return ['status' => 0, 'body' => '', 'location' => null, 'error' => 'Neither PHP cURL nor allow_url_fopen HTTPS streams are enabled.'];
        }

        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        if ($caFile !== '') {
            $ssl['cafile'] = $caFile;
        }

        $headerLines   = $headers;
        $headerLines[] = 'Connection: close';

        $httpOpts = [
            'protocol_version' => 1.1,
            'method'           => $method,
            'header'           => implode("\r\n", $headerLines) . "\r\n",
            'follow_location'  => $followRedirects ? 1 : 0,
            'max_redirects'    => 5,
            'ignore_errors'    => true,
            'timeout'          => $timeoutSeconds,
        ];
        if ($method === 'POST') {
            $httpOpts['content'] = $payload;
        }

        $ctx = stream_context_create([
            'socket' => ['bindto' => '0:0'],
            'http'   => $httpOpts,
            'ssl'    => $ssl,
        ]);

        $response = @file_get_contents($url, false, $ctx);
        $hdrList  = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?: [])
            : ($http_response_header ?? []);

        $httpCode         = 0;
        $redirectLocation = null;
        foreach ($hdrList as $hdrLine) {
            $line = (string) $hdrLine;
            if (preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})/i', $line, $m)) {
                $httpCode = (int) $m[1];
            } elseif (stripos($line, 'location:') === 0) {
                $redirectLocation = trim(substr($line, 9));
            }
        }

        if ($response === false && $httpCode === 0) {
            $lastErr = error_get_last();
            $msg     = is_array($lastErr) ? (string) ($lastErr['message'] ?? 'HTTP request failed.') : 'HTTP request failed.';
            return ['status' => 0, 'body' => '', 'location' => $redirectLocation, 'error' => 'HTTPS stream error: ' . $msg];
        }

        return [
            'status'   => $httpCode,
            'body'     => is_string($response) ? $response : '',
            'location' => $redirectLocation,
            'error'    => null,
        ];
    }

    /**
     * @return array{status:int, body:string, location:?string, error:?string}
     */
    private function httpGetJson(string $url, int $timeoutSeconds = 5): array
    {
        return $this->httpPostJson($url, ['accept: application/json'], '', false, 'GET', $timeoutSeconds);
    }

    private function resolveCaFile(): string
    {
        $caFile = (string) (ini_get('curl.cainfo') ?: ini_get('openssl.cafile') ?: '');
        if ($caFile !== '' && is_file($caFile)) {
            return $caFile;
        }
        $fallback = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
        return is_file($fallback) ? $fallback : '';
    }

    /**
     * @return array{ok:bool, driver:string, error:?string}
     */
    private function sendSmtp(
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $host       = trim((string) ($this->config['host'] ?? 'localhost'));
        $port       = (int) ($this->config['port'] ?? 587);
        $encryption = strtolower((string) ($this->config['encryption'] ?? 'tls'));
        $username   = (string) ($this->config['username'] ?? '');
        $password   = (string) ($this->config['password'] ?? '');

        $remote  = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sslOpts = [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ];
        $caFile = (string) (ini_get('openssl.cafile') ?: ini_get('curl.cainfo') ?: '');
        if ($caFile !== '' && is_file($caFile)) {
            $sslOpts['cafile'] = $caFile;
        }
        $ctx = stream_context_create(['ssl' => $sslOpts]);

        $errno  = 0;
        $errstr = '';
        $sock   = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($sock)) {
            return ['ok' => false, 'driver' => 'smtp', 'error' => "SMTP connect failed ({$errno}): {$errstr}"];
        }

        stream_set_timeout($sock, 15);

        try {
            $this->expectCode($sock, 220);
            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
            $this->smtpCmd($sock, 'EHLO ' . $ehloHost, 250);

            if ($encryption === 'tls') {
                $this->smtpCmd($sock, 'STARTTLS', 220);
                if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('STARTTLS handshake failed.');
                }
                $this->smtpCmd($sock, 'EHLO ' . $ehloHost, 250);
            }

            if ($username !== '') {
                $this->smtpCmd($sock, 'AUTH LOGIN', 334);
                $this->smtpCmd($sock, base64_encode($username), 334);
                $this->smtpCmd($sock, base64_encode($password), 235);
            }

            $this->smtpCmd($sock, 'MAIL FROM:<' . $fromAddress . '>', 250);
            $this->smtpCmd($sock, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            $this->smtpCmd($sock, 'DATA', 354);

            $boundary = 'bnd_' . bin2hex(random_bytes(12));
            $headers  = [
                'Date: ' . date('r'),
                'From: ' . $this->formatAddress($fromAddress, $fromName),
                'To: ' . $this->formatAddress($toEmail, $toName),
                'Subject: ' . $this->encodeHeader($subject),
                'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $ehloHost . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];

            $raw = implode("\r\n", $headers) . "\r\n\r\n" . $this->buildMultipartBody($boundary, $textBody, $htmlBody);
            // Dot-stuff lines beginning with '.' per RFC 5321
            $raw = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], "\r\n", $raw)) ?? $raw;

            fwrite($sock, $raw . "\r\n.\r\n");
            $this->expectCode($sock, 250);
            $this->smtpCmd($sock, 'QUIT', 221);

            fclose($sock);
            return ['ok' => true, 'driver' => 'smtp', 'error' => null];
        } catch (\Throwable $e) {
            if (is_resource($sock)) {
                @fclose($sock);
            }
            return ['ok' => false, 'driver' => 'smtp', 'error' => $e->getMessage()];
        }
    }

    /**
     * @param resource $sock
     * @param int|array<int,int> $expectedCodes
     */
    private function smtpCmd($sock, string $cmd, int|array $expectedCodes): string
    {
        fwrite($sock, $cmd . "\r\n");
        return $this->expectCode($sock, $expectedCodes);
    }

    /**
     * @param resource $sock
     * @param int|array<int,int> $expectedCodes
     */
    private function expectCode($sock, int|array $expectedCodes): string
    {
        $codes = is_array($expectedCodes) ? $expectedCodes : [$expectedCodes];
        $reply = '';
        while (($line = fgets($sock, 512)) !== false) {
            $reply .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('Unexpected SMTP response: ' . trim($reply));
        }
        return $reply;
    }

    private function buildMultipartBody(string $boundary, string $textBody, string $htmlBody): string
    {
        return "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($textBody)) . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody)) . "\r\n"
            . "--{$boundary}--\r\n";
    }

    private function encodeHeader(string $value): string
    {
        $clean = str_replace(["\r", "\n"], '', $value);
        if (preg_match('/[^\x20-\x7E]/', $clean)) {
            return '=?UTF-8?B?' . base64_encode($clean) . '?=';
        }
        return $clean;
    }

    private function formatAddress(string $email, string $name): string
    {
        $email = str_replace(["\r", "\n"], '', trim($email));
        $name  = trim(str_replace(["\r", "\n", '"'], '', $name));
        if ($name === '') {
            return "<{$email}>";
        }
        return $this->encodeHeader($name) . " <{$email}>";
    }

    private function logMail(
        string $status,
        string $toEmail,
        string $toName,
        string $subject,
        string $body,
        string $error = ''
    ): bool {
        $dir = defined('LOG_PATH') ? LOG_PATH : (dirname(__DIR__, 2) . '/storage/logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $entry = "=== [" . date('Y-m-d H:i:s') . "] status={$status} ===\n"
            . "To: " . ($toName !== '' ? "{$toName} <{$toEmail}>" : $toEmail) . "\n"
            . "Subject: {$subject}\n"
            . ($error !== '' ? "Error: {$error}\n" : '')
            . "---\n{$body}\n\n";

        return @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
