<?php

declare(strict_types=1);

/**
 * public/index.php
 * =========================================================
 * Front controller — the single entry point for the app.
 *
 * Request lifecycle:
 *   1. Define paths
 *   2. Autoload classes
 *   3. Load config (loads .env)
 *   4. Load helpers
 *   5. Start session
 *   6. Set timezone, error reporting, security headers
 *   7. Boot Translator
 *   8. Resolve the request path
 *   9. Handle ?lang=xx override
 *  10. Route the request
 *  11. Fall through to 404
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
// 4. Helpers
// ---------------------------------------------------------
require BASE_PATH . '/includes/helpers.php';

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
// Handles:
//   /hotel_management/                     -> /
//   /hotel_management/language             -> /language
//   /hotel_management/public/language      -> /language
//   /hotel_management/index.php            -> /index.php
//   /hotel_management/public/index.php     -> /index.php

$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

// Public base: strip the file part -> /hotel_management/public
$publicBase = rtrim(dirname($scriptName), '/');

// App base: strip one more segment -> /hotel_management
$appBase = $publicBase;
$pos = strrpos($appBase, '/');
if ($pos !== false && $pos > 0) {
    $appBase = substr($appBase, 0, $pos);
}

// Longest prefix first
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

// Normalize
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

        // Redirect to same path without ?lang
        $cleanQuery = $_GET;
        unset($cleanQuery['lang']);
        $qs = http_build_query($cleanQuery);
        redirect($path . ($qs !== '' ? '?' . $qs : ''));
    }
}

// ---------------------------------------------------------
// 10. Routes
// ---------------------------------------------------------

// --- POST /language/set — save chosen language ------------
if ($method === 'POST' && $path === '/language/set') {
    $token = $_POST['_token'] ?? null;

    if (!verify_csrf(is_string($token) ? $token : null)) {
        http_response_code(419);
        $pageTitle = t('error.419.title');
        ob_start();
        ?>
        <div class="card-elevated text-center">
            <h1><?= e(t('error.419.title')) ?></h1>
            <p class="lead"><?= e(t('error.419.message')) ?></p>
            <a class="btn btn-success" href="<?= e(url('/language')) ?>">
                <?= e(t('common.back')) ?>
            </a>
        </div>
        <?php
        $content = ob_get_clean();
        require BASE_PATH . '/views/layouts/minimal.php';
        exit;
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

// --- GET /language — show language selector ---------------
if ($method === 'GET' && $path === '/language') {
    require BASE_PATH . '/views/language/select.php';
    exit;
}

// --- GET /index.php — treat as / (safe redirect) ----------
if ($method === 'GET' && $path === '/index.php') {
    redirect('/');
}

// --- GET / — main entry -----------------------------------
if ($method === 'GET' && $path === '/') {
    // First-time visitor: no language chosen → show selector
    if (empty($_SESSION['lang_seen']) && empty($_COOKIE[Translator::cookieName()])) {
        redirect('/language');
    }

    $pageTitle = t('dashboard.title');
    $bodyClass = 'page-dashboard-preview';

    ob_start();
    ?>
    <div class="card-elevated" style="max-width: 720px;">
        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="brand-mark" style="margin:0;">AH</div>
            <div>
                <h1 class="mb-0"><?= e(config('app.name')) ?></h1>
                <p class="text-muted mb-0"><?= e(t('app.tagline')) ?></p>
            </div>
        </div>

        <hr class="my-4">

        <p class="lead mb-3">
            <?= e(t('dashboard.welcome', ['name' => 'Tamirat'])) ?>
        </p>

        <div class="alert alert-success d-flex align-items-center mb-4">
            <i class="bi bi-check-circle-fill me-2"></i>
            <div>
                <strong><?= e(t('language.current')) ?>:</strong>
                <?= e(Translator::currentMeta()['native_name'] ?? '') ?>
                (<?= e(lang()) ?>)
            </div>
        </div>

        <h2 class="h5 mt-4 mb-3"><?= e(t('nav.dashboard')) ?></h2>
        <div class="row g-3">
            <?php
            $cards = [
                ['nav.rooms',        'bi-door-closed',    '12'],
                ['nav.guests',       'bi-people',         '34'],
                ['nav.reservations', 'bi-calendar-check', '18'],
                ['nav.payments',     'bi-cash-coin',      'ETB 42,500'],
            ];
            foreach ($cards as [$key, $icon, $value]):
                ?>
                <div class="col-6 col-md-3">
                    <div class="border rounded p-3 h-100 bg-white">
                        <div class="text-muted small mb-1">
                            <i class="bi <?= e($icon) ?> me-1"></i><?= e(t($key)) ?>
                        </div>
                        <div class="fs-4 fw-semibold"><?= e($value) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="d-flex gap-2 mt-4 flex-wrap">
            <a class="btn btn-outline-success" href="<?= e(url('/language')) ?>">
                <i class="bi bi-translate me-1"></i><?= e(t('language.change')) ?>
            </a>
            <a class="btn btn-outline-secondary" href="<?= e(url('/?lang=en')) ?>">English</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('/?lang=am')) ?>">አማርኛ</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('/?lang=om')) ?>">Afaan Oromoo</a>
        </div>

        <p class="text-muted small mt-4 mb-0">
            <?= e(t('app.footer')) ?> · Phase 4 preview
        </p>
    </div>
    <?php
    $content = ob_get_clean();
    require BASE_PATH . '/views/layouts/minimal.php';
    exit;
}

// ---------------------------------------------------------
// 11. 404 — no route matched
// ---------------------------------------------------------
http_response_code(404);
$pageTitle = t('error.404.title');

ob_start();
?>
<div class="card-elevated text-center">
    <i class="bi bi-compass text-muted" style="font-size:3rem;"></i>
    <h1 class="mt-3"><?= e(t('error.404.title')) ?></h1>
    <p class="lead"><?= e(t('error.404.message')) ?></p>
    <a class="btn btn-success" href="<?= e(url('/')) ?>">
        <?= e(t('error.back_home')) ?>
    </a>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
