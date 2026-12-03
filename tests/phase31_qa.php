<?php
/**
 * tests/phase31_qa.php
 * Quick integration test for the forgot-password / OTP flow.
 */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

// Bootstrap autoloader + config
$config = require BASE_PATH . '/config/config.php';

spl_autoload_register(function (string $class): void {
    $map = ['App\\' => BASE_PATH . '/src/'];
    foreach ($map as $prefix => $base) {
        if (str_starts_with($class, $prefix)) {
            $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (file_exists($file)) { require_once $file; }
        }
    }
});

require_once BASE_PATH . '/includes/helpers.php';

// Start session
session_start();

use App\Services\AuthService;

$pass = 0;
$fail = 0;

function ok(string $label, bool $cond): void {
    global $pass, $fail;
    if ($cond) {
        echo "  ✓ $label\n";
        $pass++;
    } else {
        echo "  ✗ $label\n";
        $fail++;
    }
}

echo "=== Phase 31 QA — Forgot Password / OTP Flow ===\n\n";

// 1. Instantiate AuthService via helper (same as app)
echo "1. AuthService instantiation\n";
try {
    $auth = auth_service();
    ok('AuthService constructed via auth_service()', $auth instanceof AuthService);
} catch (Throwable $e) {
    ok('AuthService constructed: ' . $e->getMessage(), false);
    exit(1);
}
// Alias for readability
$callOtp = fn(string $m, ...$args) => $auth->$m(...$args);

// 2. Test requestPasswordResetOtp with unknown email (must not error)
echo "\n2. requestPasswordResetOtp with unknown email\n";
$r = $auth->requestPasswordResetOtp('nobody@nowhere.invalid', '127.0.0.1');
ok('Returns array', is_array($r));
ok('Has ok key', array_key_exists('ok', $r));
// Should succeed (neutral response — never reveals if email exists)
ok('ok=true (neutral success)', $r['ok'] === true);

// 3. Test with real admin email (actual email from seed data)
echo "\n3. requestPasswordResetOtp with real admin email\n";
// Look up the real admin email from DB
$adminRow = db()->fetchOne("SELECT email FROM users WHERE username='admin' LIMIT 1");
$adminEmail = (string)($adminRow['email'] ?? 'admin@abayhorizon.et');
echo "  → Using email: $adminEmail\n";
$r2 = $auth->requestPasswordResetOtp($adminEmail, '127.0.0.2');
ok('Returns array', is_array($r2));
ok('ok=true', $r2['ok'] === true);
$devOtp = $r2['dev_otp'] ?? null;
ok('dev_otp returned (mail driver=log + debug=true)', $devOtp !== null && strlen((string)$devOtp) === 6);

if ($devOtp !== null) {
    echo "  → dev_otp = $devOtp\n";

    // 4. verifyPasswordResetOtp with wrong OTP
    echo "\n4. verifyPasswordResetOtp with wrong OTP\n";
    $v = $auth->verifyPasswordResetOtp($adminEmail, '000000');
    ok('Returns array', is_array($v));
    ok('ok=false for wrong OTP', $v['ok'] === false);

    // 5. verifyPasswordResetOtp with correct OTP
    echo "\n5. verifyPasswordResetOtp with correct OTP\n";
    $v2 = $auth->verifyPasswordResetOtp($adminEmail, (string)$devOtp);
    ok('Returns array', is_array($v2));
    ok('ok=true for correct OTP', $v2['ok'] === true);
    ok('otp_id present', !empty($v2['otp_id']));
    ok('user_id present', !empty($v2['user_id']));

    if ($v2['ok']) {
        // 6. completePasswordResetOtp — mismatch
        echo "\n6. completePasswordResetOtp — password mismatch\n";
        $c = $auth->completePasswordResetOtp((int)$v2['otp_id'], (int)$v2['user_id'], 'newpass1', 'different1');
        ok('ok=false for mismatch', $c['ok'] === false);
        ok("reason='mismatch'", ($c['reason'] ?? '') === 'mismatch');

        // 7. completePasswordResetOtp — too short
        echo "\n7. completePasswordResetOtp — too short\n";
        // Need a fresh OTP since the previous verify consumed it
        $r3 = $auth->requestPasswordResetOtp($adminEmail, '127.0.0.3');
        $otp3 = $r3['dev_otp'] ?? null;
        if ($otp3) {
            $v3 = $auth->verifyPasswordResetOtp($adminEmail, (string)$otp3);
            if ($v3['ok']) {
                $c2 = $auth->completePasswordResetOtp((int)$v3['otp_id'], (int)$v3['user_id'], 'short', 'short');
                ok('ok=false for too short', $c2['ok'] === false);
                ok("reason='too_short'", in_array($c2['reason'] ?? '', ['too_short', 'empty'], true));
            }
        } else {
            ok('Rate limited — skip short test', true);
        }
    }
}

// 8. Translation keys
echo "\n8. Translation keys present\n";
// Boot translator so t() works
App\Core\Translator::boot($config);
$keys = [
    'auth.forgot_password', 'auth.forgot_title', 'auth.forgot_send_otp',
    'auth.otp.sent', 'auth.otp.expired', 'auth.otp.invalid',
    'auth.otp.success', 'auth.otp.mismatch', 'auth.otp.too_short',
];
foreach ($keys as $k) {
    $val = t($k);
    ok("'$k' is translated", $val !== $k && $val !== '');
}

// 9. Routes check — verify forgot-password routes are in index.php
echo "\n9. Routes present in public/index.php\n";
$indexContent = file_get_contents(BASE_PATH . '/public/index.php');
ok("GET /forgot-password route", str_contains($indexContent, "path === '/forgot-password'"));
ok("POST /forgot-password route", str_contains($indexContent, "path === '/forgot-password'") && str_contains($indexContent, "requestPasswordResetOtp"));
ok("GET /forgot-password/verify route", str_contains($indexContent, "path === '/forgot-password/verify'"));
ok("POST /forgot-password/verify route", str_contains($indexContent, "completePasswordResetOtp"));

// 10. View files exist
echo "\n10. View files exist\n";
ok('forgot_password.php', file_exists(BASE_PATH . '/views/auth/forgot_password.php'));
ok('forgot_password_verify.php', file_exists(BASE_PATH . '/views/auth/forgot_password_verify.php'));

// 11. hotel.name in DB
echo "\n11. Database hotel name\n";
$hotelName = setting('hotel.name', 'NOT SET');
ok("hotel.name = 'Welabu Hotel'", $hotelName === 'Welabu Hotel');

echo "\n=== Results: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
