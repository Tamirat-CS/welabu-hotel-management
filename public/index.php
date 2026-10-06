<?php

declare(strict_types=1);

/**
 * public/index.php
 * =========================================================
 * Front Controller — the single entry point for the entire app.
 *
 * Every HTTP request to the application enters here.
 * Responsibilities at this stage (Phase 3):
 *   1. Define project paths
 *   2. Load configuration (which loads .env)
 *   3. Set timezone
 *   4. Configure error reporting based on environment
 *   5. Emit security-relevant HTTP headers
 *   6. Render a multilingual welcome (proof of stack)
 *
 * Later phases will add: routing, session, DB, controllers.
 * =========================================================
 */

// ---------------------------------------------------------
// 1. Define project paths (root = parent of public/)
// ---------------------------------------------------------
define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', __DIR__);
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

// ---------------------------------------------------------
// 2. Load configuration (which loads .env)
// ---------------------------------------------------------
$config = require BASE_PATH . '/config/config.php';

// ---------------------------------------------------------
// 3. Set the application timezone (from .env)
// ---------------------------------------------------------
date_default_timezone_set($config['app']['timezone']);

// ---------------------------------------------------------
// 4. Configure error reporting based on environment
//    - Development (APP_DEBUG=true): show all errors
//    - Production  (APP_DEBUG=false): hide errors, log them
// ---------------------------------------------------------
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

// ---------------------------------------------------------
// 5. Emit security headers (baseline hardening)
//    Real CSP / HSTS headers get added in Phase 20.
// ---------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Type: text/html; charset=utf-8');

// ---------------------------------------------------------
// 6. Render a multilingual welcome page.
//    This is a TEMPORARY preview — Phase 4 replaces it with
//    the real translation system and language selector.
// ---------------------------------------------------------

$hotelName = htmlspecialchars($config['app']['name'], ENT_QUOTES, 'UTF-8');

$greetings = [
    'en' => [
        'lang'    => 'English',
        'title'   => 'Hotel Management System',
        'welcome' => 'Welcome to',
        'status'  => 'Application bootstrap is working.',
        'next'    => 'Next: Phase 4 - Localization system with language selection.',
    ],
    'am' => [
        'lang'    => 'አማርኛ',
        'title'   => 'የሆቴል አስተዳደር ስርዓት',
        'welcome' => 'እንኳን ደህና መጡ ወደ',
        'status'  => 'የመተግበሪያው መሰረት እየሰራ ነው።',
        'next'    => 'ቀጣይ፡ ደረጃ 4 - የቋንቋ ምርጫ ስርዓት።',
    ],
    'om' => [
        'lang'    => 'Afaan Oromoo',
        'title'   => 'Sirna Bulchiinsa Hoteelaa',
        'welcome' => 'Baga nagaan dhuftan gara',
        'status'  => 'Bu\'uura appilikeeshinii hojjechaa jira.',
        'next'    => 'Itti aanu: Sadarkaa 4 - Sirna filannoo afaanii.',
    ],
];

// Very basic diagnostics — proves the stack end-to-end
$diag = [
    'PHP version'        => PHP_VERSION,
    'App environment'    => (string) $config['app']['env'],
    'Debug mode'         => $isDebug ? 'ON' : 'OFF',
    'Timezone'           => date_default_timezone_get(),
    'Current time'       => date('Y-m-d H:i:s'),
    'Database (name)'    => (string) $config['db']['name'],
    'Log path writable'  => is_writable(LOG_PATH) ? 'yes' : 'NO',
    'Storage path'       => STORAGE_PATH,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $hotelName ?> — <?= $greetings['en']['title'] ?></title>
<style>
    :root {
        --green:  #0b6e3a;  /* Ethiopian flag green */
        --yellow: #f5c800;  /* Ethiopian flag yellow */
        --red:    #c8102e;  /* Ethiopian flag red */
        --ink:    #1a1a1a;
        --muted:  #555;
        --bg:     #f4f6f8;
        --card:   #ffffff;
        --border: #d8dde3;
    }
    * { box-sizing: border-box; }
    body {
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Ethiopic", sans-serif;
        margin: 0;
        padding: 0;
        background: var(--bg);
        color: var(--ink);
        line-height: 1.55;
    }
    .flag-stripe {
        height: 6px;
        background: linear-gradient(to right,
            var(--green) 0 33.33%,
            var(--yellow) 33.33% 66.66%,
            var(--red) 66.66% 100%);
    }
    .wrap {
        max-width: 960px;
        margin: 0 auto;
        padding: 2.5rem 1.25rem 4rem;
    }
    .brand {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 0.25rem;
    }
    .brand-mark {
        width: 40px; height: 40px;
        background: var(--green);
        border-radius: 8px;
        display: grid; place-items: center;
        color: #fff;
        font-weight: 700;
        font-size: 1.25rem;
    }
    .brand-name {
        font-size: 1.4rem;
        font-weight: 700;
        letter-spacing: 0.01em;
    }
    .sub {
        color: var(--muted);
        font-size: 0.95rem;
        margin-bottom: 2rem;
    }
    .card {
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 1.5rem 1.5rem 1.25rem;
        margin-bottom: 1.25rem;
        box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    }
    h1 { font-size: 1.6rem; margin: 0 0 0.25rem; }
    h2 { font-size: 1.05rem; margin: 0 0 0.75rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.06em; }
    .greet-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 1rem;
    }
    .greet {
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 1rem 1.1rem;
        background: #fbfcfd;
    }
    .greet .lang {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--muted);
        margin-bottom: 0.5rem;
    }
    .greet .title {
        font-weight: 600;
        font-size: 1rem;
        margin-bottom: 0.35rem;
    }
    .greet .body {
        font-size: 0.95rem;
        color: #333;
    }
    .greet .next {
        margin-top: 0.6rem;
        font-size: 0.85rem;
        color: var(--muted);
    }
    table.diag {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.92rem;
    }
    table.diag th, table.diag td {
        text-align: left;
        padding: 0.5rem 0.6rem;
        border-bottom: 1px solid #eef1f4;
    }
    table.diag th {
        width: 40%;
        color: var(--muted);
        font-weight: 500;
    }
    .badge-ok {
        display: inline-block;
        background: #e6f4ea;
        color: #0b6e3a;
        padding: 0.15rem 0.55rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 600;
    }
    .badge-bad {
        display: inline-block;
        background: #fdecea;
        color: #c8102e;
        padding: 0.15rem 0.55rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 600;
    }
    footer {
        text-align: center;
        color: var(--muted);
        font-size: 0.85rem;
        margin-top: 2rem;
    }
</style>
</head>
<body>
<div class="flag-stripe"></div>
<div class="wrap">

    <div class="brand">
        <div class="brand-mark">AH</div>
        <div>
            <div class="brand-name"><?= $hotelName ?></div>
            <div class="sub"><?= htmlspecialchars($greetings['en']['title'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="card">
        <h1><?= htmlspecialchars($greetings['en']['welcome'], ENT_QUOTES, 'UTF-8') ?> <?= $hotelName ?></h1>
        <p style="color:#555; margin:0.25rem 0 1.25rem;">
            <span class="badge-ok">Phase 3 · Step 11 complete</span>
        </p>

        <h2>Multilingual preview</h2>
        <div class="greet-row">
            <?php foreach ($greetings as $code => $g): ?>
                <div class="greet">
                    <div class="lang"><?= htmlspecialchars($g['lang'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="title"><?= htmlspecialchars($g['title'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="body">
                        <?= htmlspecialchars($g['welcome'], ENT_QUOTES, 'UTF-8') ?>
                        <?= $hotelName ?>
                    </div>
                    <div class="next"><?= htmlspecialchars($g['status'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2>System diagnostics</h2>
        <table class="diag">
            <?php foreach ($diag as $k => $v): ?>
                <tr>
                    <th><?= htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8') ?></th>
                    <td>
                        <?php if ($k === 'Log path writable'): ?>
                            <?php if ($v === 'yes'): ?>
                                <span class="badge-ok">writable</span>
                            <?php else: ?>
                                <span class="badge-bad">NOT writable — check permissions</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <footer>
        &copy; <?= date('Y') ?> <?= $hotelName ?> — Ethiopian Hotel Management System
    </footer>

</div>
</body>
</html>
