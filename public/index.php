<?php

declare(strict_types=1);

/**
 * public/index.php
 * =========================================================
 * Front controller — the single entry point for the app.
 * =========================================================
 */

// ---------------------------------------------------------
// 1. Paths
// ---------------------------------------------------------
define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', __DIR__);
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

// ---------------------------------------------------------
// 2. Autoload + 3. Config
// ---------------------------------------------------------
require BASE_PATH . '/includes/autoload.php';
$config = require BASE_PATH . '/config/config.php';

// ---------------------------------------------------------
// 4. Helpers + middleware
// ---------------------------------------------------------
require BASE_PATH . '/includes/helpers.php';
require BASE_PATH . '/includes/middleware.php';

// ---------------------------------------------------------
// 5. Session
// ---------------------------------------------------------
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (bool) ($config['session']['secure'] ?? false);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    session_name((string) $config['session']['name']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure || $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---------------------------------------------------------
// 6. Timezone, errors, security headers
// ---------------------------------------------------------
date_default_timezone_set((string) $config['app']['timezone']);
$isDebug = (bool) $config['app']['debug'];

if ($isDebug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', LOG_PATH . '/php-errors.log');
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Type: text/html; charset=utf-8');

// ---------------------------------------------------------
// 7. Boot Translator
// ---------------------------------------------------------
use App\Core\Translator;

Translator::boot($config);

// ---------------------------------------------------------
// 8. Resolve request path
// ---------------------------------------------------------
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

$publicBase = rtrim(dirname($scriptName), '/');

$appBase = $publicBase;
$pos = strrpos($appBase, '/');
if ($pos !== false && $pos > 0) {
    $appBase = substr($appBase, 0, $pos);
}

$prefixes = [];
if ($publicBase !== '' && $publicBase !== '/') {
    $prefixes[] = $publicBase;
}
if ($appBase !== '' && $appBase !== '/' && $appBase !== $publicBase) {
    $prefixes[] = $appBase;
}

foreach ($prefixes as $prefix) {
    if (str_starts_with($requestUri, $prefix)) {
        $requestUri = substr($requestUri, strlen($prefix));
        break;
    }
}

$path = '/' . trim($requestUri, '/');
if ($path !== '/' && str_ends_with($path, '/')) {
    $path = rtrim($path, '/');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------------------------------------------------------
// 9. ?lang=xx override (any GET page)
// ---------------------------------------------------------
if ($method === 'GET' && !empty($_GET['lang']) && is_string($_GET['lang'])) {
    $requested = strtolower(trim($_GET['lang']));
    if (Translator::isSupported($requested)) {
        Translator::setLanguage($requested);
        Translator::remember();
        $_SESSION['lang_seen'] = true;

        $cleanQuery = $_GET;
        unset($cleanQuery['lang']);
        $qs = http_build_query($cleanQuery);
        redirect($path . ($qs !== '' ? '?' . $qs : ''));
    }
}

// ---------------------------------------------------------
// 10. Routes — wrapped in try/catch for uncaught exceptions
// ---------------------------------------------------------
try {

    // --- GET /health/db — dev-only DB connectivity check ------
    if ($method === 'GET' && $path === '/health/db') {
        if (!$isDebug) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo "Not Found\n";
            exit;
        }

        header('Content-Type: text/plain; charset=utf-8');

        try {
            $row = db()->fetchOne('SELECT 1 AS ok');
            $mysqlVersion = db()->fetchValue('SELECT VERSION()');
            $charset      = db()->fetchValue('SELECT @@character_set_connection');
            $tz           = db()->fetchValue('SELECT @@session.time_zone');
            $roleCount    = db()->fetchValue('SELECT COUNT(*) FROM roles', [], 0);
            $roomCount    = db()->fetchValue('SELECT COUNT(*) FROM rooms', [], 0);

            echo "OK\n";
            echo "PHP:             " . PHP_VERSION . "\n";
            echo "MySQL:           " . $mysqlVersion . "\n";
            echo "Charset:         " . $charset . "\n";
            echo "Timezone:        " . $tz . "\n";
            echo "Roles table:     " . $roleCount . " rows\n";
            echo "Rooms table:     " . $roomCount . " rows\n";
            echo "\nA query result row: "
                . json_encode($row ?? [], JSON_UNESCAPED_UNICODE) . "\n";
        } catch (\Throwable $e) {
            http_response_code(500);
            echo "ERROR\n";
            echo $e->getMessage() . "\n";
        }
        exit;
    }

    // ---------------------------------------------------------
    // 10a. Auth routes
    // ---------------------------------------------------------

    // --- GET /login — show login form -------------------------
    if ($method === 'GET' && $path === '/login') {
        redirect_if_authenticated('/dashboard');
        require BASE_PATH . '/views/auth/login.php';
        exit;
    }

    // --- POST /login — process login --------------------------
    if ($method === 'POST' && $path === '/login') {
        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $result = auth_service()->login($username, $password);

        if ($result['ok']) {
            clear_old();
            $user = $result['user'] ?? [];
            flash('success', t('auth.login_success', [
                'name' => (string) ($user['full_name'] ?? $username),
            ]));

            $intended = $_SESSION['_intended_url'] ?? null;
            unset($_SESSION['_intended_url']);

            $basePath = parse_url((string) config('app.url', ''), PHP_URL_PATH);
            $basePath = is_string($basePath) ? rtrim($basePath, '/') : '';
            if (is_string($intended) && $basePath !== '' && str_starts_with($intended, $basePath)) {
                $intended = substr($intended, strlen($basePath));
                if ($intended === '' || $intended[0] !== '/') {
                    $intended = '/' . $intended;
                }
            }

            $destination = (is_string($intended) && $intended !== '' && $intended !== '/')
                ? $intended
                : '/dashboard';
            redirect($destination);
        }

        store_old($_POST);
        $reason = (string) $result['reason'];
        $message = match ($reason) {
            'disabled' => t('auth.account_disabled'),
            'locked'   => t('auth.account_locked'),
            default    => t('auth.invalid_credentials'),
        };
        flash('error', $message);
        redirect('/login');
    }

    // --- POST /logout — sign out ------------------------------
    if ($method === 'POST' && $path === '/logout') {
        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        auth_service()->logout();
        flash('success', t('auth.logout_success'));
        redirect('/login');
    }

    // --- GET /logout — convenience (redirects to dashboard) ---
    if ($method === 'GET' && $path === '/logout') {
        redirect('/dashboard');
    }

    // ---------------------------------------------------------
    // 10b. Protected routes
    // ---------------------------------------------------------

    // --- POST /profile/preferences — save user's own settings --
    if ($method === 'POST' && $path === '/profile/preferences') {
        require_auth();

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $userId = (int) (\App\Core\Auth::id() ?? 0);

        $newLang  = (string) ($_POST['preferred_lang'] ?? '');
        $newPhone = trim((string) ($_POST['phone'] ?? ''));

        $errors = [];
        if (!\App\Core\Translator::isSupported($newLang)) {
            $errors[] = t('language.invalid');
        }
        if (mb_strlen($newPhone) > 20) {
            $errors[] = t('validation.max_length', ['max' => '20']);
        }

        if ($errors !== []) {
            foreach ($errors as $err) {
                flash('error', $err);
            }
            store_old($_POST);
            redirect('/profile');
        }

        $repo = new \App\Repositories\UserRepository(db());
        $repo->update($userId, [
            'preferred_lang' => $newLang,
            'phone'          => $newPhone === '' ? null : $newPhone,
        ]);

        \App\Core\Translator::setLanguage($newLang);
        \App\Core\Translator::remember();

        \App\Core\Auth::refresh();

        flash('success', t('settings.saved'));
        clear_old();
        redirect('/profile');
    }

    // --- GET /profile — user profile page ---------------------
    if ($method === 'GET' && $path === '/profile') {
        require_auth();
        require BASE_PATH . '/views/auth/profile.php';
        exit;
    }

    // --- GET /dashboard — role-based dashboard ----------------
    if ($method === 'GET' && $path === '/dashboard') {
        require_auth();

        $user = \App\Core\Auth::user() ?? [];
        $role = (string) ($user['role_code'] ?? 'receptionist');

        // Fetch dashboard data once. Every role's view uses the
        // same $summary array; each view picks what it needs.
        $dashRepo = new \App\Repositories\DashboardRepository(db());
        $summary  = $dashRepo->adminSummary();

        // Housekeeping needs an extra query (the cleaning board).
        $board = [];
        if ($role === 'housekeeping') {
            $board = $dashRepo->housekeepingBoard();
        }

        // Pick the view file based on the user's role.
        // Unknown roles fall back to the receptionist view.
        $viewFile = match ($role) {
            'admin'        => 'admin.php',
            'manager'      => 'manager.php',
            'accountant'   => 'accountant.php',
            'housekeeping' => 'housekeeping.php',
            'receptionist' => 'receptionist.php',
            default        => 'receptionist.php',
        };

        $pageTitle = t('dashboard.title');
        $activeNav = 'dashboard';
        $bodyClass = 'page-dashboard page-dashboard-' . $role;

        // The view file itself sets $content and requires the layout.
        require BASE_PATH . '/views/dashboard/' . $viewFile;
        exit;
    }

    // --- GET /language/switch — quick switch (query param) ----
    if ($method === 'GET' && $path === '/language/switch') {
        $to = (string) ($_GET['to'] ?? '');
        if (\App\Core\Translator::isSupported($to)) {
            \App\Core\Translator::setLanguage($to);
            \App\Core\Translator::remember();
            $_SESSION['lang_seen'] = true;
        }
        $back = $_SERVER['HTTP_REFERER'] ?? url('/');
        redirect($back);
    }

    // --- GET /language — show language selector ---------------
    if ($method === 'GET' && $path === '/language') {
        require BASE_PATH . '/views/language/select.php';
        exit;
    }

    // --- POST /language/set — save chosen language ------------
    if ($method === 'POST' && $path === '/language/set') {
        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $lang = $_POST['lang'] ?? '';
        if (!is_string($lang) || !Translator::isSupported($lang)) {
            flash('error', t('language.invalid'));
            redirect('/language');
        }

        Translator::setLanguage($lang);
        Translator::remember();
        $_SESSION['lang_seen'] = true;
        flash('success', t('language.saved'));
        redirect('/');
    }

    // --- GET /index.php — treat as / --------------------------
    if ($method === 'GET' && $path === '/index.php') {
        redirect('/');
    }

    // --- GET / — root redirect --------------------------------
    if ($method === 'GET' && $path === '/') {
        if (empty($_SESSION['lang_seen']) && empty($_COOKIE[Translator::cookieName()])) {
            redirect('/language');
        }
        redirect('/dashboard');
    }

    // ---------------------------------------------------------
    // 11. 404 — no route matched
    // ---------------------------------------------------------
    error_page(404);

} catch (\Throwable $e) {
    // ---------------------------------------------------------
    // 12. Uncaught exception handler
    // ---------------------------------------------------------
    $logDir = LOG_PATH;
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    @file_put_contents(
        $logDir . '/php-errors.log',
        '[' . date('Y-m-d H:i:s') . '] ' . get_class($e) . ': ' . $e->getMessage()
            . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL
            . $e->getTraceAsString() . PHP_EOL . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );

    if ($isDebug) {
        error_page_debug($e);
    }

    error_page(500, ['exception' => $e]);
}
