<?php

declare(strict_types=1);

/**
 * public/index.php
 * Front controller.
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
// 4. Helpers + middleware + router
// ---------------------------------------------------------
require BASE_PATH . '/includes/helpers.php';
require BASE_PATH . '/includes/middleware.php';
require BASE_PATH . '/includes/router.php';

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
// 9. ?lang=xx override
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
// 10. Routes
// ---------------------------------------------------------
try {

    // --- GET /health/db — dev-only ----------------------------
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

    if ($method === 'GET' && $path === '/login') {
        redirect_if_authenticated('/dashboard');
        require BASE_PATH . '/views/auth/login.php';
        exit;
    }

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

    if ($method === 'POST' && $path === '/logout') {
        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }
        auth_service()->logout();
        flash('success', t('auth.logout_success'));
        redirect('/login');
    }

    if ($method === 'GET' && $path === '/logout') {
        redirect('/dashboard');
    }

    // ---------------------------------------------------------
    // 10b. Protected routes
    // ---------------------------------------------------------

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
            foreach ($errors as $err) { flash('error', $err); }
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

        if ($method === 'POST' && $path === '/profile/password') {
        require_auth();

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $userId  = (int) (\App\Core\Auth::id() ?? 0);
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password']     ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        // Server-side confirm check — client-side validation is bypassable
        if ($new !== $confirm) {
            flash('error', t('profile.password.err_mismatch'));
            redirect('/profile');
        }

        $result = auth_service()->changePassword($userId, $current, $new);

        if (!$result['ok']) {
            $key = match ($result['reason']) {
                'wrong_password' => 'profile.password.err_wrong_current',
                'too_short'      => 'profile.password.err_too_short',
                'same_password'  => 'profile.password.err_same',
                'empty'          => 'profile.password.err_empty',
                'not_found'      => 'profile.password.err_generic',
                default          => 'profile.password.err_generic',
            };
            flash('error', t($key));
            redirect('/profile');
        }

        flash('success', t('profile.password.changed'));
        redirect('/profile');
    }

    if ($method === 'GET' && $path === '/profile') {
        require_auth();
        require BASE_PATH . '/views/auth/profile.php';
        exit;
    }

    if ($method === 'GET' && $path === '/dashboard') {
        require_auth();

        $user = \App\Core\Auth::user() ?? [];
        $role = (string) ($user['role_code'] ?? 'receptionist');

        $dashRepo = new \App\Repositories\DashboardRepository(db());
        $summary  = $dashRepo->adminSummary();

        $board   = [];
        $myTasks = [];
        if ($role === 'housekeeping') {
            $board = $dashRepo->housekeepingBoard();
            $hkRepo = new \App\Repositories\HousekeepingTaskRepository(db());
            $myTasks = $hkRepo->myOpenTasks((int) ($user['id'] ?? 0), 10);
        }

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

        require BASE_PATH . '/views/dashboard/' . $viewFile;
        exit;
    }

    // ---------------------------------------------------------
    // 10c. Reservations CRUD
    // ---------------------------------------------------------

    // --- GET /reservations — list -----------------------------
    if ($method === 'GET' && $path === '/reservations') {
        require_permission('reservations.view');

        $resSvc   = new \App\Services\ReservationService();
        $guestSvc = new \App\Services\GuestService();

        $filters = [
            'q'         => trim((string) ($_GET['q']         ?? '')),
            'status'    => (string) ($_GET['status']    ?? ''),
            'date_from' => (string) ($_GET['date_from'] ?? ''),
            'date_to'   => (string) ($_GET['date_to']   ?? ''),
        ];
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));

        $page = $resSvc->listReservations($filters, $currentPage, 20);

        $canCreate   = \App\Core\Auth::can('reservations.create');
        $canEdit     = \App\Core\Auth::can('reservations.update');
        $canCancel   = \App\Core\Auth::can('reservations.cancel');
        $canCheckIn  = \App\Core\Auth::can('reservations.checkin');
        $canCheckOut = \App\Core\Auth::can('reservations.checkout');

        require BASE_PATH . '/views/reservations/index.php';
        exit;
    }

    // --- GET /reservations/availability — search --------------
    if ($method === 'GET' && $path === '/reservations/availability') {
        require_permission('reservations.view');

        $availSvc = new \App\Services\AvailabilityService();
        $roomSvc  = new \App\Services\RoomService();

        $checkIn  = trim((string) ($_GET['check_in']  ?? ''));
        $checkOut = trim((string) ($_GET['check_out'] ?? ''));
        $adults   = max(1, (int) ($_GET['adults']   ?? 1));
        $children = max(0, (int) ($_GET['children'] ?? 0));

        $filters = array_filter([
            'room_type_id' => (int) ($_GET['room_type_id'] ?? 0) ?: null,
            'floor_id'     => (int) ($_GET['floor_id']     ?? 0) ?: null,
        ]);

        $searched  = $checkIn !== '' && $checkOut !== '' && $availSvc->isValidRange($checkIn, $checkOut);
        $available = [];
        $nights    = 0;
        $summary   = ['total' => 0, 'available' => 0, 'blocked' => 0, 'occupancy_pct' => 0.0];

        if ($searched) {
            $available = $availSvc->findAvailableRooms($checkIn, $checkOut, $adults, $children, $filters);
            $nights    = $availSvc->calculateNights($checkIn, $checkOut);
            $summary   = $availSvc->summary($checkIn, $checkOut);
        }

        $options   = $roomSvc->formOptions();
        $roomTypes = $options['roomTypes'];
        $floors    = $options['floors'];

        $canCreate = \App\Core\Auth::can('reservations.create');

        require BASE_PATH . '/views/reservations/availability.php';
        exit;
    }

    // --- GET /reservations/new — create form ------------------
    if ($method === 'GET' && $path === '/reservations/new') {
        require_permission('reservations.create');

        $guestSvc = new \App\Services\GuestService();
        $roomSvc  = new \App\Services\RoomService();

        $guests = $guestSvc->listGuests([], 1, 500)['items'];
        $rooms  = $roomSvc->listRooms(['is_active' => 1]);

        if (!empty($_GET['room_id']))    { $_SESSION['_old']['room_id']       = (int) $_GET['room_id']; }
        if (!empty($_GET['check_in']))   { $_SESSION['_old']['check_in_date'] = (string) $_GET['check_in']; }
        if (!empty($_GET['check_out']))  { $_SESSION['_old']['check_out_date']= (string) $_GET['check_out']; }
        if (!empty($_GET['adults']))     { $_SESSION['_old']['adults']        = (int) $_GET['adults']; }
        if (!empty($_GET['children']))   { $_SESSION['_old']['children']      = (int) $_GET['children']; }
        if (!empty($_GET['guest_id']))   { $_SESSION['_old']['guest_id']      = (int) $_GET['guest_id']; }

        $mode        = 'create';
        $reservation = null;
        $errors      = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        $taxPercent  = (float) setting('tax.vat_percent', 15.0);
        $servicePct  = (float) setting('tax.service_percent', 10.0);
        $action      = url('/reservations');
        $roomLocked  = false;

        require BASE_PATH . '/views/reservations/form.php';
        exit;
    }

    // --- POST /reservations — create --------------------------
    if ($method === 'POST' && $path === '/reservations') {
        require_permission('reservations.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $actorId  = (int) (\App\Core\Auth::id() ?? 0);
        $resSvc   = new \App\Services\ReservationService();
        $guestSvc = new \App\Services\GuestService();
        $result   = $resSvc->createReservation($_POST, $actorId);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/reservations/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);
        flash('success', t('reservations.created', [
            'no' => (string) ($result['reservation']['reservation_no'] ?? ''),
        ]));
        redirect('/reservations/' . (int) $result['reservation']['id']);
    }

    // --- GET /reservations/{id}/checkout — bill preview -------
    if ($method === 'GET') {
        $params = match_route('/reservations/{id}/checkout', $path);
        if ($params !== null) {
            require_permission('reservations.checkout');

            $id          = (int) $params['id'];
            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation($id);

            if ($reservation === null) { error_page(404); }

            $guestSvc    = new \App\Services\GuestService();
            $canCheckOut = true;

            $services = db()->fetchAll(
                "SELECT rs.*, s.name AS service_name
                   FROM reservation_services rs
                   JOIN services s ON s.id = rs.service_id
                  WHERE rs.reservation_id = ?
                  ORDER BY rs.service_date ASC, rs.id ASC",
                [$id]
            );

            $payments = db()->fetchAll(
                "SELECT p.*, pm.name AS method_name
                   FROM payments p
                   LEFT JOIN payment_methods pm ON pm.id = p.method_id
                  WHERE p.reservation_id = ?
                  ORDER BY p.paid_at ASC",
                [$id]
            );

            require BASE_PATH . '/views/reservations/checkout.php';
            exit;
        }
    }

    // --- POST /reservations/{id}/checkout — perform checkout --
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/checkout', $path);
        if ($params !== null) {
            require_permission('reservations.checkout');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\CheckOutService();
            $result = $svc->checkOut($id, $actorId);

            if (!$result['ok']) {
                $reason = (string) ($result['reason'] ?? 'not_checked_in');
                $key = match ($reason) {
                    'not_found'           => 'reservations.not_found',
                    'not_checked_in'      => 'checkout.not_checked_in',
                    'already_checked_out' => 'checkout.already_checked_out',
                    'cancelled'           => 'checkout.cancelled',
                    'no_show'             => 'checkout.no_show',
                    'invoice_failed'      => 'checkout.invoice_failed',
                    default               => 'checkout.not_checked_in',
                };
                flash('error', t($key));
                redirect('/reservations/' . $id);
            }

            $guestName = trim(
                (string) ($result['reservation']['given_name']  ?? '') . ' ' .
                (string) ($result['reservation']['father_name'] ?? '')
            );
            $invNo   = (string) ($result['invoice']['invoice_no'] ?? '');
            $balance = (float) ($result['invoice']['balance_amount'] ?? 0);

            flash('success', t('checkout.success', [
                'name'    => $guestName,
                'invoice' => $invNo,
            ]));

            if ($balance > 0.01) {
                flash('warning', t('checkout.with_balance', [
                    'amount' => number_format($balance, 2),
                ]));
            }

            redirect('/invoices/' . (int) ($result['invoice']['id'] ?? 0));
        }
    }

    // --- POST /reservations/{id}/checkin ----------------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/checkin', $path);
        if ($params !== null) {
            require_permission('reservations.checkin');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $forceReady = !empty($_POST['force_room_ready'])
                && \App\Core\Auth::can('housekeeping.update');

            $svc    = new \App\Services\CheckInService();
            $result = $svc->checkIn($id, $actorId, $forceReady);

            if (!$result['ok']) {
                $reason = (string) ($result['reason'] ?? 'invalid_status');
                $key = match ($reason) {
                    'not_found'           => 'reservations.not_found',
                    'already_checked_in'  => 'checkin.already_checked_in',
                    'already_checked_out' => 'checkin.already_checked_out',
                    'cancelled'           => 'reservations.status.cancelled',
                    'no_show'             => 'reservations.status.no_show',
                    'room_not_ready'      => 'checkin.room_not_ready',
                    'room_dirty'          => 'checkin.room_dirty',
                    'room_not_found'      => 'checkin.room_not_found',
                    'too_early'           => 'checkin.too_early',
                    'too_late'            => 'checkin.too_late',
                    default               => 'checkin.invalid_status',
                };
                flash('error', t($key));
            } else {
                $guestName = trim(
                    (string) ($result['reservation']['given_name']  ?? '') . ' ' .
                    (string) ($result['reservation']['father_name'] ?? '')
                );
                $roomNo = (string) ($result['room']['room_number'] ?? '');
                flash('success', t('checkin.success', [
                    'name' => $guestName,
                    'room' => $roomNo,
                ]));
            }
            redirect('/reservations/' . $id);
        }
    }

        // --- GET /reservations/{id}/transfer — transfer form ------
    if ($method === 'GET') {
        $params = match_route('/reservations/{id}/transfer', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $id          = (int) $params['id'];
            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation($id);

            if ($reservation === null) { error_page(404); }
            if ((string) $reservation['status'] !== 'checked_in') {
                flash('error', t('transfer.invalid_status'));
                redirect('/reservations/' . $id);
            }

            $svc = new \App\Services\RoomTransferService();
            $availableRooms = $svc->availableRoomsFor($id);

            $transfersRepo = new \App\Repositories\RoomTransferRepository(db());
            $history = $transfersRepo->findByReservationId($id);

            $old = $_SESSION['_old'] ?? [];
            unset($_SESSION['_old']);

            require BASE_PATH . '/views/reservations/transfer.php';
            exit;
        }
    }

    // --- POST /reservations/{id}/transfer — perform -----------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/transfer', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id        = (int) $params['id'];
            $newRoomId = (int) ($_POST['new_room_id'] ?? 0);
            $reason    = trim((string) ($_POST['reason'] ?? ''));
            $actorId   = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\RoomTransferService();
            $result = $svc->transfer($id, $newRoomId, $reason, $actorId);

            if (!$result['ok']) {
                $reasonCode = (string) ($result['reason'] ?? 'exception');
                $key = match ($reasonCode) {
                    'not_found'          => 'reservations.not_found',
                    'invalid_status'     => 'transfer.invalid_status',
                    'room_not_found'     => 'transfer.room_not_found',
                    'room_not_available' => 'transfer.room_not_available',
                    'room_dirty'         => 'transfer.room_dirty',
                    'same_room'          => 'transfer.same_room',
                    'invalid_reason'     => 'transfer.reason_required',
                    'overlap'            => 'transfer.overlap',
                    default              => 'transfer.failed',
                };
                flash('error', t($key));
                store_old($_POST);
                redirect('/reservations/' . $id . '/transfer');
            }

            clear_old();

            $delta    = (float) ($result['price_delta'] ?? 0);
            $deltaStr = ($delta >= 0 ? '+' : '') . number_format($delta, 2);

            flash('success', t('transfer.success', [
                'from'  => (string) ($result['old_room']['room_number'] ?? ''),
                'to'    => (string) ($result['new_room']['room_number'] ?? ''),
                'delta' => $deltaStr,
            ]));

            redirect('/reservations/' . $id);
        }
    }

              // --- POST /reservations/{id}/cancel -----------------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/cancel', $path);
        if ($params !== null) {
            require_permission('reservations.cancel');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id            = (int) $params['id'];
            $refund        = !empty($_POST['refund_payments']);
            $actorId       = (int) (\App\Core\Auth::id() ?? 0);
            $resSvc        = new \App\Services\ReservationService();

            if ($refund) {
                try {
                    $result = $resSvc->cancelWithRefunds($id, $actorId);

                    if ($result['refunded_count'] > 0) {
                        flash('success', t('reservations.cancelled_with_refunds', [
                            'count' => (string) $result['refunded_count'],
                            'total' => number_format($result['refunded_total'], 2),
                        ]));
                    } else {
                        flash('success', t('reservations.cancel.no_payments'));
                    }
                } catch (\App\Exceptions\RefundCancelException $e) {
                    $key = match ($e->reason) {
                        'not_found'      => 'reservations.not_found',
                        'invalid_status' => 'reservations.cannot_cancel_after_checkin',
                        'refund_failed'  => 'reservations.cancel.refund_failed',
                        default          => 'reservations.cancel.refund_failed',
                    };
                    flash('error', t($key));
                }
            } else {
                $result = $resSvc->cancelReservation($id);
                if (!$result['ok']) {
                    foreach ($result['errors'] as $msg) { flash('error', $msg); }
                } else {
                    flash('success', t('reservations.cancelled'));
                }
            }

            redirect('/reservations/' . $id);
        }
    }

        // --- GET /reservations/{id}/services — list + add form ----
    if ($method === 'GET') {
        $params = match_route('/reservations/{id}/services', $path);
        if ($params !== null) {
            require_permission('reservations.view');

            $id          = (int) $params['id'];
            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation($id);

            if ($reservation === null) { error_page(404); }

            $chargeSvc = new \App\Services\ServiceChargeService();
            $lines     = $chargeSvc->listForReservation($id);

            $services = (new \App\Repositories\ServiceRepository(db()))->listActive();

            $canAttach = \App\Core\Auth::can('services.attach')
                      && !in_array((string) $reservation['status'], ['checked_out','cancelled','no_show'], true);

            require BASE_PATH . '/views/reservations/services.php';
            exit;
        }
    }

    // --- POST /reservations/{id}/services — attach ------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/services', $path);
        if ($params !== null) {
            require_permission('services.attach');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id        = (int) $params['id'];
            $serviceId = (int) ($_POST['service_id'] ?? 0);
            $quantity  = (float) ($_POST['quantity'] ?? 0);
            $date      = trim((string) ($_POST['service_date'] ?? ''));
            $actorId   = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\ServiceChargeService();
            $result = $svc->attach($id, $serviceId, $quantity, $date !== '' ? $date : null, $actorId);

            if (!$result['ok']) {
                $reason = (string) ($result['reason'] ?? 'exception');
                $key = match ($reason) {
                    'not_found'        => 'reservations.not_found',
                    'invalid_status'   => 'services.err_invalid_status',
                    'service_inactive' => 'services.err_inactive',
                    'invalid_quantity' => 'services.err_qty',
                    default            => 'services.err_generic',
                };
                flash('error', t($key));
            } else {
                flash('success', t('services.attached'));
            }
            redirect('/reservations/' . $id . '/services');
        }
    }

    // --- POST /reservations/{id}/services/{sid}/delete --------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/services/{sid}/delete', $path);
        if ($params !== null) {
            require_permission('services.attach');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id     = (int) $params['id'];
            $lineId = (int) $params['sid'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\ServiceChargeService();
            $result = $svc->detach($id, $lineId, $actorId);

            if (!$result['ok']) {
                $reason = (string) ($result['reason'] ?? 'exception');
                $key = match ($reason) {
                    'not_found'      => 'reservations.not_found',
                    'invalid_status' => 'services.err_invalid_status',
                    'line_not_found' => 'services.err_line_missing',
                    default          => 'services.err_generic',
                };
                flash('error', t($key));
            } else {
                flash('success', t('services.detached'));
            }
            redirect('/reservations/' . $id . '/services');
        }
    }


    // --- POST /reservations/{id}/confirm ----------------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/confirm', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id     = (int) $params['id'];
            $resSvc = new \App\Services\ReservationService();
            $result = $resSvc->confirmReservation($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('reservations.confirmed'));
            }
            redirect('/reservations/' . $id);
        }
    }

    // --- POST /reservations/{id}/no-show ----------------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}/no-show', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id     = (int) $params['id'];
            $resSvc = new \App\Services\ReservationService();
            $result = $resSvc->markNoShow($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('reservations.no_show_marked'));
            }
            redirect('/reservations/' . $id);
        }
    }

    // --- GET /reservations/{id}/edit — edit form --------------
    if ($method === 'GET') {
        $params = match_route('/reservations/{id}/edit', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $id          = (int) $params['id'];
            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation($id);

            if ($reservation === null) { error_page(404); }

            $guestSvc = new \App\Services\GuestService();
            $roomSvc  = new \App\Services\RoomService();

            $guests = $guestSvc->listGuests([], 1, 500)['items'];
            $rooms  = $roomSvc->listRooms(['is_active' => 1]);

            $mode        = 'edit';
            $errors      = $_SESSION['_form_errors'] ?? [];
            unset($_SESSION['_form_errors']);
            $taxPercent  = (float) ($reservation['tax_percent']    ?: setting('tax.vat_percent', 15.0));
            $servicePct  = (float) ($reservation['service_percent'] ?: setting('tax.service_percent', 10.0));
            $action      = url('/reservations/' . $id);
            $roomLocked  = in_array((string) $reservation['status'], ['checked_in', 'checked_out'], true);

            require BASE_PATH . '/views/reservations/form.php';
            exit;
        }
    }

    // --- POST /reservations/{id} — update ---------------------
    if ($method === 'POST') {
        $params = match_route('/reservations/{id}', $path);
        if ($params !== null) {
            require_permission('reservations.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id     = (int) $params['id'];
            $resSvc = new \App\Services\ReservationService();
            $result = $resSvc->updateReservation($id, $_POST);

            if (!$result['ok']) {
                store_old($_POST);
                $_SESSION['_form_errors'] = $result['errors'];
                redirect('/reservations/' . $id . '/edit');
            }

            clear_old();
            unset($_SESSION['_form_errors']);
            flash('success', t('reservations.updated', [
                'no' => (string) ($result['reservation']['reservation_no'] ?? ''),
            ]));
            redirect('/reservations/' . $id);
        }
    }

    // --- GET /reservations/{id} — detail (LAST) ---------------
    if ($method === 'GET') {
        $params = match_route('/reservations/{id}', $path);
        if ($params !== null) {
            require_permission('reservations.view');

            $id          = (int) $params['id'];
            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation($id);

            if ($reservation === null) { error_page(404); }

            $guestSvc    = new \App\Services\GuestService();
            $canEdit     = \App\Core\Auth::can('reservations.update');
            $canCancel   = \App\Core\Auth::can('reservations.cancel');
            $canCheckIn  = \App\Core\Auth::can('reservations.checkin');
            $canCheckOut = \App\Core\Auth::can('reservations.checkout');
            $canPay      = \App\Core\Auth::can('payments.create');

            require BASE_PATH . '/views/reservations/show.php';
            exit;
        }
    }

    // ---------------------------------------------------------
    // 10k. Invoices
    // ---------------------------------------------------------

    // --- GET /invoices — list ---------------------------------
    if ($method === 'GET' && $path === '/invoices') {
        require_permission('invoices.view');

        $invSvc = new \App\Services\InvoiceService();

        $filters = [
            'q'         => trim((string) ($_GET['q']         ?? '')),
            'date_from' => trim((string) ($_GET['date_from'] ?? '')),
            'date_to'   => trim((string) ($_GET['date_to']   ?? '')),
            'status'    => trim((string) ($_GET['status']    ?? '')),
        ];
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));

        $page = $invSvc->listInvoices($filters, $currentPage, 20);

        require BASE_PATH . '/views/invoices/index.php';
        exit;
    }

    // --- GET /invoices/{id}/payments/new — payment form -------
    if ($method === 'GET') {
        $params = match_route('/invoices/{id}/payments/new', $path);
        if ($params !== null) {
            require_permission('payments.create');

            $invoiceId = (int) $params['id'];
            $invRepo   = new \App\Repositories\InvoiceRepository(db());
            $invoice   = $invRepo->findByIdWithMeta($invoiceId);

            if ($invoice === null) { error_page(404); }
            if ((float) $invoice['balance_amount'] <= 0.01) {
                flash('warning', t('payments.already_settled'));
                redirect('/invoices/' . $invoiceId);
            }

            $resSvc      = new \App\Services\ReservationService();
            $reservation = $resSvc->getReservation((int) $invoice['reservation_id']);

            $methods = db()->fetchAll(
                'SELECT id, code, name FROM payment_methods WHERE is_active = 1 ORDER BY id'
            );

            $old = $_SESSION['_old'] ?? [];
            unset($_SESSION['_old']);

            require BASE_PATH . '/views/payments/form.php';
            exit;
        }
    }

    // --- POST /invoices/{id}/payments — record payment ---------
    if ($method === 'POST') {
        $params = match_route('/invoices/{id}/payments', $path);
        if ($params !== null) {
            require_permission('payments.create');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $invoiceId = (int) $params['id'];
            $actorId   = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\PaymentService();
            $result = $svc->recordForInvoice($invoiceId, $_POST, $actorId);

            if (!$result['ok']) {
                store_old($_POST);
                $reason = (string) ($result['reason'] ?? 'invalid_amount');
                $key = match ($reason) {
                    'invoice_not_found'     => 'invoices.not_found',
                    'reservation_not_found' => 'reservations.not_found',
                    'invalid_amount'        => 'payments.invalid_amount',
                    'exceeds_balance'       => 'payments.amount_exceeds_balance',
                    'invalid_method'        => 'payments.invalid_method',
                    default                 => 'payments.invalid_amount',
                };
                flash('error', t($key));
                redirect('/invoices/' . $invoiceId . '/payments/new');
            }

            clear_old();
            flash('success', t('payments.recorded'));

            $newBalance = (float) ($result['invoice']['balance_amount'] ?? 0);
            if ($newBalance <= 0.01) {
                flash('info', t('payments.settled'));
            }

            redirect('/invoices/' . $invoiceId);
        }
    }

        // --- POST /payments/{id}/refund — issue a refund ----------
    if ($method === 'POST') {
        $params = match_route('/payments/{id}/refund', $path);
        if ($params !== null) {
            require_permission('payments.refund');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $paymentId = (int) $params['id'];
            $reason    = trim((string) ($_POST['reason'] ?? ''));
            $actorId   = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\RefundService();
            $result = $svc->refund($paymentId, $reason, $actorId);

            if (!$result['ok']) {
                $reasonCode = (string) ($result['reason'] ?? 'exception');
                $key = match ($reasonCode) {
                    'not_found'        => 'payments.not_found',
                    'already_refunded' => 'refund.already_refunded',
                    'invalid_reason'   => 'refund.reason_required',
                    'no_invoice'       => 'invoices.not_found',
                    'insert_failed'    => 'refund.failed',
                    default            => 'refund.failed',
                };
                flash('error', t($key));

                // Best-effort redirect back to the invoice
                $invId = (int) db()->fetchValue(
                    "SELECT i.id FROM invoices i
                       JOIN payments p ON p.reservation_id = i.reservation_id
                      WHERE p.id = ? LIMIT 1",
                    [$paymentId],
                    0
                );
                if ($invId > 0) {
                    redirect('/invoices/' . $invId);
                }
                redirect('/invoices');
            }

            flash('success', t('refund.success', [
                'no' => (string) ($result['refund']['payment_no'] ?? ''),
            ]));

            redirect('/invoices/' . (int) ($result['invoice']['id'] ?? 0));
        }
    }


    // --- GET /invoices/{id} — detail --------------------------
    if ($method === 'GET') {
        $params = match_route('/invoices/{id}', $path);
        if ($params !== null) {
            require_permission('invoices.view');

            $id      = (int) $params['id'];
            $invRepo = new \App\Repositories\InvoiceRepository(db());
            $invoice = $invRepo->findByIdWithMeta($id);

            if ($invoice === null) { error_page(404); }

            $guestSvc = new \App\Services\GuestService();

            $services = db()->fetchAll(
                "SELECT rs.*, s.name AS service_name
                   FROM reservation_services rs
                   JOIN services s ON s.id = rs.service_id
                  WHERE rs.reservation_id = ?
                  ORDER BY rs.service_date ASC, rs.id ASC",
                [(int) $invoice['reservation_id']]
            );

            $payRepo  = new \App\Repositories\PaymentRepository(db());
            $payments = $payRepo->findByReservationId((int) $invoice['reservation_id']);

            require BASE_PATH . '/views/invoices/show.php';
            exit;
        }
    }

    // ---------------------------------------------------------
    // 10j. Reports
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/reports') {
        require_permission('reports.view');

        $canViewFinancial = \App\Core\Auth::can('reports.financial');

        $svc = new \App\Services\ReportService();

        try {
            $report = $svc->generate(
                $_GET['from'] ?? null,
                $_GET['to']   ?? null,
                $canViewFinancial
            );
        } catch (\App\Exceptions\ReportException $e) {
            $key = match ($e->reason) {
                'invalid_date'    => 'reports.invalid_date',
                'invalid_range'   => 'reports.invalid_range',
                'range_too_large' => 'reports.range_too_large',
                default           => 'reports.invalid_range',
            };
            flash('error', t($key));
            redirect('/reports?from=' . date('Y-m-01') . '&to=' . date('Y-m-d'));
        }

        require BASE_PATH . '/views/reports/index.php';
        exit;
    }

        // ---------------------------------------------------------
    // 10p. Housekeeping report (Phase 25)
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/reports/housekeeping') {
        require_permission('reports.view');
        require_permission('housekeeping.view');

        $svc = new \App\Services\HousekeepingReportService();

        try {
            $report = $svc->generate(
                $_GET['from'] ?? null,
                $_GET['to']   ?? null
            );
        } catch (\App\Exceptions\ReportException $e) {
            $key = match ($e->reason) {
                'invalid_date'    => 'reports.invalid_date',
                'invalid_range'   => 'reports.invalid_range',
                'range_too_large' => 'reports.range_too_large',
                default           => 'reports.invalid_range',
            };
            flash('error', t($key));
            redirect('/reports/housekeeping?from=' . date('Y-m-01') . '&to=' . date('Y-m-d'));
        }

        require BASE_PATH . '/views/reports/housekeeping.php';
        exit;
    }

        // ---------------------------------------------------------
    // 10q. Audit log (Phase 26)
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/audit') {
        require_permission('audit.view');

        $svc = new \App\Services\AuditService();

        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 50;

        try {
            $result = $svc->list($_GET, $page, $perPage);
        } catch (\App\Exceptions\AuditException $e) {
            $key = match ($e->reason) {
                'invalid_date'  => 'audit.err_invalid_date',
                'invalid_range' => 'audit.err_invalid_range',
                default         => 'audit.err_invalid_date',
            };
            flash('error', t($key));
            redirect('/audit');
        }

        $filters = [
            'user_id'   => (int) ($_GET['user_id'] ?? 0) ?: null,
            'module'    => trim((string) ($_GET['module'] ?? '')),
            'action'    => trim((string) ($_GET['action'] ?? '')),
            'q'         => trim((string) ($_GET['q'] ?? '')),
            'date_from' => trim((string) ($_GET['date_from'] ?? '')),
            'date_to'   => trim((string) ($_GET['date_to'] ?? '')),
        ];

        $users = db()->fetchAll(
            'SELECT id, full_name, username
               FROM users
              WHERE deleted_at IS NULL
              ORDER BY full_name ASC'
        );

        $modules = $svc->distinctModules();

        require BASE_PATH . '/views/audit/index.php';
        exit;
    }

    // ---------------------------------------------------------
    // 10d. Floors CRUD
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/floors') {
        require_permission('floors.view');

        $service = new \App\Services\FloorService();
        $floors  = $service->listFloors();

        $canCreate = \App\Core\Auth::can('floors.manage');
        $canEdit   = \App\Core\Auth::can('floors.manage');
        $canDelete = \App\Core\Auth::can('floors.manage');

        require BASE_PATH . '/views/floors/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/floors/new') {
        require_permission('floors.manage');

        $mode   = 'create';
        $floor  = null;
        $errors = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        $action = url('/floors');

        require BASE_PATH . '/views/floors/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/floors') {
        require_permission('floors.manage');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $service = new \App\Services\FloorService();
        $result  = $service->createFloor($_POST);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/floors/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);
        flash('success', t('floors.created'));
        redirect('/floors');
    }

    if ($method === 'GET') {
        $params = match_route('/floors/{id}/edit', $path);
        if ($params !== null) {
            require_permission('floors.manage');

            $id      = (int) $params['id'];
            $service = new \App\Services\FloorService();
            $floor   = $service->getFloor($id);

            if ($floor === null) { error_page(404); }

            $mode   = 'edit';
            $errors = $_SESSION['_form_errors'] ?? [];
            unset($_SESSION['_form_errors']);
            $action = url('/floors/' . $id);

            require BASE_PATH . '/views/floors/form.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/floors/{id}', $path);
        if ($params !== null) {
            require_permission('floors.manage');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\FloorService();
            $result  = $service->updateFloor($id, $_POST);

            if (!$result['ok']) {
                store_old($_POST);
                $_SESSION['_form_errors'] = $result['errors'];
                redirect('/floors/' . $id . '/edit');
            }

            clear_old();
            unset($_SESSION['_form_errors']);
            flash('success', t('floors.updated'));
            redirect('/floors');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/floors/{id}/delete', $path);
        if ($params !== null) {
            require_permission('floors.manage');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\FloorService();
            $result  = $service->deleteFloor($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('floors.deleted'));
            }
            redirect('/floors');
        }
    }

    // ---------------------------------------------------------
    // 10e. Room Types CRUD
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/room-types') {
        require_permission('room_types.view');

        $service   = new \App\Services\RoomTypeService();
        $roomTypes = $service->listRoomTypes();

        $canManage = \App\Core\Auth::can('room_types.create')
                  || \App\Core\Auth::can('room_types.update')
                  || \App\Core\Auth::can('room_types.delete');

        require BASE_PATH . '/views/room_types/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/room-types/new') {
        require_permission('room_types.create');

        $mode     = 'create';
        $roomType = null;
        $errors   = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        $action   = url('/room-types');

        require BASE_PATH . '/views/room_types/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/room-types') {
        require_permission('room_types.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $service = new \App\Services\RoomTypeService();
        $result  = $service->createRoomType($_POST);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/room-types/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);
        flash('success', t('room_types.created'));
        redirect('/room-types');
    }

    if ($method === 'GET') {
        $params = match_route('/room-types/{id}/edit', $path);
        if ($params !== null) {
            require_permission('room_types.update');

            $id       = (int) $params['id'];
            $service  = new \App\Services\RoomTypeService();
            $roomType = $service->getRoomType($id);

            if ($roomType === null) { error_page(404); }

            $mode   = 'edit';
            $errors = $_SESSION['_form_errors'] ?? [];
            unset($_SESSION['_form_errors']);
            $action = url('/room-types/' . $id);

            require BASE_PATH . '/views/room_types/form.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/room-types/{id}', $path);
        if ($params !== null) {
            require_permission('room_types.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\RoomTypeService();
            $result  = $service->updateRoomType($id, $_POST);

            if (!$result['ok']) {
                store_old($_POST);
                $_SESSION['_form_errors'] = $result['errors'];
                redirect('/room-types/' . $id . '/edit');
            }

            clear_old();
            unset($_SESSION['_form_errors']);
            flash('success', t('room_types.updated'));
            redirect('/room-types');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/room-types/{id}/delete', $path);
        if ($params !== null) {
            require_permission('room_types.delete');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\RoomTypeService();
            $result  = $service->deactivateRoomType($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('room_types.deleted'));
            }
            redirect('/room-types');
        }
    }

    // ---------------------------------------------------------
    // 10f. Rooms CRUD
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/rooms') {
        require_permission('rooms.view');

        $service = new \App\Services\RoomService();

        $filters = [
            'floor_id'     => (int) ($_GET['floor']  ?? 0),
            'room_type_id' => (int) ($_GET['type']   ?? 0),
            'status'       => (string) ($_GET['status'] ?? ''),
            'q'            => trim((string) ($_GET['q'] ?? '')),
        ];

        $rooms     = $service->listRooms($filters);
        $options   = $service->formOptions();
        $floors    = $options['floors'];
        $roomTypes = $options['roomTypes'];

        $statuses   = \App\Services\RoomService::STATUSES;
        $hkStatuses = \App\Services\RoomService::HK_STATUSES;

        $canCreate = \App\Core\Auth::can('rooms.create');
        $canEdit   = \App\Core\Auth::can('rooms.update');
        $canDelete = \App\Core\Auth::can('rooms.delete');

        require BASE_PATH . '/views/rooms/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/rooms/new') {
        require_permission('rooms.create');

        $service = new \App\Services\RoomService();
        $options = $service->formOptions();

        $mode       = 'create';
        $room       = null;
        $errors     = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        $action     = url('/rooms');
        $floors     = $options['floors'];
        $roomTypes  = $options['roomTypes'];
        $statuses   = \App\Services\RoomService::STATUSES;
        $hkStatuses = \App\Services\RoomService::HK_STATUSES;

        require BASE_PATH . '/views/rooms/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/rooms') {
        require_permission('rooms.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $service = new \App\Services\RoomService();
        $result  = $service->createRoom($_POST);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/rooms/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);
        flash('success', t('rooms.created'));
        redirect('/rooms');
    }

    if ($method === 'GET') {
        $params = match_route('/rooms/{id}/edit', $path);
        if ($params !== null) {
            require_permission('rooms.update');

            $id      = (int) $params['id'];
            $service = new \App\Services\RoomService();
            $room    = $service->getRoom($id);

            if ($room === null) { error_page(404); }

            $options    = $service->formOptions();
            $mode       = 'edit';
            $errors     = $_SESSION['_form_errors'] ?? [];
            unset($_SESSION['_form_errors']);
            $action     = url('/rooms/' . $id);
            $floors     = $options['floors'];
            $roomTypes  = $options['roomTypes'];
            $statuses   = \App\Services\RoomService::STATUSES;
            $hkStatuses = \App\Services\RoomService::HK_STATUSES;

            require BASE_PATH . '/views/rooms/form.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/rooms/{id}', $path);
        if ($params !== null) {
            require_permission('rooms.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\RoomService();
            $result  = $service->updateRoom($id, $_POST);

            if (!$result['ok']) {
                store_old($_POST);
                $_SESSION['_form_errors'] = $result['errors'];
                redirect('/rooms/' . $id . '/edit');
            }

            clear_old();
            unset($_SESSION['_form_errors']);
            flash('success', t('rooms.updated'));
            redirect('/rooms');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/rooms/{id}/delete', $path);
        if ($params !== null) {
            require_permission('rooms.delete');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $service = new \App\Services\RoomService();
            $result  = $service->deleteRoom($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } elseif ($result['deactivated']) {
                flash('success', t('rooms.deactivated'));
            } else {
                flash('success', t('rooms.deleted'));
            }
            redirect('/rooms');
        }
    }

    // ---------------------------------------------------------
    // 10g. Guests CRUD
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/guests') {
        require_permission('guests.view');

        $guestSvc = new \App\Services\GuestService();

        $filters = [
            'q'       => trim((string) ($_GET['q'] ?? '')),
            'country' => trim((string) ($_GET['country'] ?? '')),
            'id_type' => trim((string) ($_GET['id_type'] ?? '')),
        ];
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));

        $page = $guestSvc->listGuests($filters, $currentPage, 20);

        $canCreate = \App\Core\Auth::can('guests.create');
        $canEdit   = \App\Core\Auth::can('guests.update');
        $canDelete = \App\Core\Auth::can('guests.delete');

        require BASE_PATH . '/views/guests/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/guests/new') {
        require_permission('guests.create');

        $mode    = 'create';
        $guest   = null;
        $errors  = $_SESSION['_form_errors'] ?? [];
        $warning = $_SESSION['_form_warning'] ?? null;
        unset($_SESSION['_form_errors'], $_SESSION['_form_warning']);
        $action  = url('/guests');

        require BASE_PATH . '/views/guests/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/guests') {
        require_permission('guests.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $actorId  = (int) (\App\Core\Auth::id() ?? 0);
        $guestSvc = new \App\Services\GuestService();
        $result   = $guestSvc->createGuest($_POST, $actorId);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/guests/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);

        flash('success', t('guests.created', [
            'name' => $guestSvc->formatName($result['guest'] ?? []),
        ]));
        if (!empty($result['warning'])) {
            flash('warning', (string) $result['warning']);
        }

        redirect('/guests/' . (int) $result['id']);
    }

    if ($method === 'GET') {
        $params = match_route('/guests/{id}/edit', $path);
        if ($params !== null) {
            require_permission('guests.update');

            $id       = (int) $params['id'];
            $guestSvc = new \App\Services\GuestService();
            $guest    = $guestSvc->getGuest($id);

            if ($guest === null) { error_page(404); }

            $mode    = 'edit';
            $errors  = $_SESSION['_form_errors'] ?? [];
            $warning = $_SESSION['_form_warning'] ?? null;
            unset($_SESSION['_form_errors'], $_SESSION['_form_warning']);
            $action  = url('/guests/' . $id);

            require BASE_PATH . '/views/guests/form.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/guests/{id}', $path);
        if ($params !== null) {
            require_permission('guests.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id       = (int) $params['id'];
            $guestSvc = new \App\Services\GuestService();
            $result   = $guestSvc->updateGuest($id, $_POST);

            if (!$result['ok']) {
                store_old($_POST);
                $_SESSION['_form_errors'] = $result['errors'];
                redirect('/guests/' . $id . '/edit');
            }

            clear_old();
            unset($_SESSION['_form_errors']);

            flash('success', t('guests.updated', [
                'name' => $guestSvc->formatName($result['guest'] ?? []),
            ]));
            if (!empty($result['warning'])) {
                flash('warning', (string) $result['warning']);
            }
            redirect('/guests/' . $id);
        }
    }

    if ($method === 'POST') {
        $params = match_route('/guests/{id}/delete', $path);
        if ($params !== null) {
            require_permission('guests.delete');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id       = (int) $params['id'];
            $guestSvc = new \App\Services\GuestService();
            $result   = $guestSvc->deleteGuest($id);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('guests.deleted'));
            }
            redirect('/guests');
        }
    }

    if ($method === 'GET') {
        $params = match_route('/guests/{id}', $path);
        if ($params !== null) {
            require_permission('guests.view');

            $id       = (int) $params['id'];
            $guestSvc = new \App\Services\GuestService();
            $guest    = $guestSvc->getGuest($id);

            if ($guest === null) { error_page(404); }

            $canEdit   = \App\Core\Auth::can('guests.update');
            $canDelete = \App\Core\Auth::can('guests.delete');

            $reservations = [];

            require BASE_PATH . '/views/guests/show.php';
            exit;
        }
    }

    // ---------------------------------------------------------
    // 10h. Housekeeping routes
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/housekeeping') {
        require_permission('housekeeping.view');

        $svc   = new \App\Services\HousekeepingService();
        $board = $svc->getBoard();
        $stats = $svc->stats();

        $staff    = $svc->staffOptions();
        $activity = $svc->recentActivity(15);

        $canUpdate  = \App\Core\Auth::can('housekeeping.update');
        $canAssign  = \App\Core\Auth::can('housekeeping.update');
        $canReport  = \App\Core\Auth::can('maintenance.create');
        $canInspect = \App\Core\Auth::can('housekeeping.inspect');

        require BASE_PATH . '/views/housekeeping/board.php';
        exit;
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/{id}/status', $path);
        if ($params !== null) {
            require_permission('housekeeping.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $roomId  = (int) $params['id'];
            $status  = (string) ($_POST['status'] ?? '');
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\HousekeepingService();
            $result = $svc->changeStatus($roomId, $status, $actorId, $_POST['notes'] ?? null);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('housekeeping.status_updated', [
                    'room' => (string) ($result['room']['room_number'] ?? ''),
                ]));
            }
            redirect('/housekeeping');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/{id}/assign', $path);
        if ($params !== null) {
            require_permission('housekeeping.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $roomId     = (int) $params['id'];
            $assignedTo = (int) ($_POST['assigned_to'] ?? 0);
            $actorId    = (int) (\App\Core\Auth::id() ?? 0);

            $svc = new \App\Services\HousekeepingService();

            if ($assignedTo === 0) {
                $result = $svc->unassign($roomId);
                if ($result['ok']) {
                    flash('success', t('housekeeping.unassigned'));
                } else {
                    foreach ($result['errors'] as $msg) { flash('error', $msg); }
                }
            } else {
                $result = $svc->assignBatch([$roomId], $assignedTo, $actorId);
                if ($result['ok']) {
                    flash('success', t('housekeeping.assigned_ok'));
                } else {
                    foreach ($result['errors'] as $msg) { flash('error', $msg); }
                }
            }
            redirect('/housekeeping');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/{id}/unassign', $path);
        if ($params !== null) {
            require_permission('housekeeping.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $roomId = (int) $params['id'];

            $svc    = new \App\Services\HousekeepingService();
            $result = $svc->unassign($roomId);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('housekeeping.unassigned'));
            }
            redirect('/housekeeping');
        }
    }

    // ---------------------------------------------------------
    // 10i. Maintenance routes
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/maintenance') {
        require_permission('maintenance.view');

        $svc = new \App\Services\MaintenanceService();

        $filters = [
            'status'   => (string) ($_GET['status']   ?? ''),
            'priority' => (string) ($_GET['priority'] ?? ''),
            'room_id'  => (int)    ($_GET['room']     ?? 0),
            'q'        => trim((string) ($_GET['q']   ?? '')),
        ];

        $reports = $svc->listReports($filters);
        $stats   = $svc->stats();
        $rooms   = $svc->roomOptions();

        $canCreate = \App\Core\Auth::can('maintenance.create');
        $canManage = \App\Core\Auth::can('maintenance.resolve');

        require BASE_PATH . '/views/maintenance/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/maintenance/new') {
        require_permission('maintenance.create');

        $svc       = new \App\Services\MaintenanceService();
        $rooms     = $svc->roomOptions();
        $errors    = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        $preRoomId = (int) ($_GET['room'] ?? 0);
        $action    = url('/maintenance');

        require BASE_PATH . '/views/maintenance/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/maintenance') {
        require_permission('maintenance.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $svc     = new \App\Services\MaintenanceService();
        $result  = $svc->fileReport($_POST, $actorId);

        if (!$result['ok']) {
            store_old($_POST);
            $_SESSION['_form_errors'] = $result['errors'];
            redirect('/maintenance/new');
        }

        clear_old();
        unset($_SESSION['_form_errors']);
        flash('success', t('maintenance.created'));
        redirect('/maintenance');
    }

    if ($method === 'POST') {
        $params = match_route('/maintenance/{id}/start', $path);
        if ($params !== null) {
            require_permission('maintenance.resolve');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $svc     = new \App\Services\MaintenanceService();
            $result  = $svc->startProgress($id, $actorId);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('maintenance.started'));
            }
            redirect('/maintenance');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/maintenance/{id}/resolve', $path);
        if ($params !== null) {
            require_permission('maintenance.resolve');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\MaintenanceService();
            $result = $svc->resolve($id, $actorId);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('maintenance.resolved_ok'));
            }
            redirect('/maintenance');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/maintenance/{id}/cancel', $path);
        if ($params !== null) {
            require_permission('maintenance.resolve');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $reason  = (string) ($_POST['reason'] ?? '');
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc    = new \App\Services\MaintenanceService();
            $result = $svc->cancel($id, $actorId, $reason);

            if (!$result['ok']) {
                foreach ($result['errors'] as $msg) { flash('error', $msg); }
            } else {
                flash('success', t('maintenance.cancelled_ok'));
            }
            redirect('/maintenance');
        }
    }

    // ---------------------------------------------------------
    // 10m. Users & Roles (Phase 21)
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/users') {
        require_permission('users.view');

        $svc = new \App\Services\UserService();

        $filters = [
            'q'         => trim((string) ($_GET['q'] ?? '')),
            'role_id'   => (int) ($_GET['role_id'] ?? 0),
            'is_active' => isset($_GET['is_active']) && $_GET['is_active'] !== ''
                              ? (int) $_GET['is_active']
                              : null,
        ];

        $users = $svc->list($filters);
        $roles = $svc->allRoles();

        $canCreate     = \App\Core\Auth::can('users.create');
        $canUpdate     = \App\Core\Auth::can('users.update');
        $canDelete     = \App\Core\Auth::can('users.delete');
        $currentUserId = (int) (\App\Core\Auth::id() ?? 0);

        require BASE_PATH . '/views/users/index.php';
        exit;
    }

    if ($method === 'GET' && $path === '/users/new') {
        require_permission('users.create');

        $svc    = new \App\Services\UserService();
        $roles  = $svc->allRoles();
        $mode   = 'create';
        $user   = [];
        $isSelf = false;
        $action = url('/users');

        $errors = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);
        if (isset($errors['_reason'])) {
            $errors = ['_global' => t('users.err_' . $errors['_reason'])];
        } else {
            $errors = [];
        }

        require BASE_PATH . '/views/users/form.php';
        exit;
    }

    if ($method === 'POST' && $path === '/users') {
        require_permission('users.create');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $svc     = new \App\Services\UserService();

        try {
            $svc->create($_POST, $actorId);
            clear_old();
            unset($_SESSION['_form_errors']);
            flash('success', t('users.created'));
            redirect('/users');
        } catch (\App\Exceptions\UserException $e) {
            store_old($_POST);
            $_SESSION['_form_errors'] = ['_reason' => $e->reason];
            flash('error', t('users.err_' . $e->reason));
            redirect('/users/new');
        }
    }

    if ($method === 'GET') {
        $params = match_route('/users/{id}/edit', $path);
        if ($params !== null) {
            require_permission('users.update');

            $id   = (int) $params['id'];
            $svc  = new \App\Services\UserService();
            $user = $svc->find($id);
            if ($user === null) {
                flash('error', t('users.err_not_found'));
                redirect('/users');
            }

            $roles  = $svc->allRoles();
            $mode   = 'edit';
            $isSelf = ((int) (\App\Core\Auth::id() ?? 0) === $id);
            $action = url('/users/' . $id);

            $errors = $_SESSION['_form_errors'] ?? [];
            unset($_SESSION['_form_errors']);
            if (isset($errors['_reason'])) {
                $errors = ['_global' => t('users.err_' . $errors['_reason'])];
            } else {
                $errors = [];
            }

            require BASE_PATH . '/views/users/form.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/users/{id}', $path);
        if ($params !== null) {
            require_permission('users.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $svc     = new \App\Services\UserService();

            try {
                $svc->update($id, $_POST, $actorId);
                clear_old();
                unset($_SESSION['_form_errors']);
                flash('success', t('users.updated'));
                redirect('/users');
            } catch (\App\Exceptions\UserException $e) {
                store_old($_POST);
                $_SESSION['_form_errors'] = ['_reason' => $e->reason];
                flash('error', t('users.err_' . $e->reason));
                redirect('/users/' . $id . '/edit');
            }
        }
    }

    if ($method === 'POST') {
        $params = match_route('/users/{id}/toggle', $path);
        if ($params !== null) {
            require_permission('users.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $svc     = new \App\Services\UserService();

            try {
                $result = $svc->toggleActive($id, $actorId);
                flash('success', $result['is_active'] === 1 ? t('users.enabled') : t('users.disabled'));
            } catch (\App\Exceptions\UserException $e) {
                flash('error', t('users.err_' . $e->reason));
            }
            redirect('/users');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/users/{id}/delete', $path);
        if ($params !== null) {
            require_permission('users.delete');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $svc     = new \App\Services\UserService();

            try {
                $svc->delete($id, $actorId);
                flash('success', t('users.deleted'));
            } catch (\App\Exceptions\UserException $e) {
                flash('error', t('users.err_' . $e->reason));
            }
            redirect('/users');
        }
    }

    if ($method === 'GET' && $path === '/roles') {
        require_permission('roles.view');

        $svc       = new \App\Services\RoleService();
        $roles     = $svc->list();
        $canManage = \App\Core\Auth::can('roles.manage');

        require BASE_PATH . '/views/roles/index.php';
        exit;
    }

    if ($method === 'GET') {
        $params = match_route('/roles/{id}', $path);
        if ($params !== null) {
            require_permission('roles.view');

            $id  = (int) $params['id'];
            $svc = new \App\Services\RoleService();

            try {
                $matrix = $svc->matrix($id);
            } catch (\App\Exceptions\RoleException $e) {
                flash('error', t('roles.err_' . $e->reason));
                redirect('/roles');
            }

            $role      = $matrix['role'];
            $groups    = $matrix['groups'];
            $canManage = \App\Core\Auth::can('roles.manage');

            require BASE_PATH . '/views/roles/matrix.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/roles/{id}', $path);
        if ($params !== null) {
            require_permission('roles.manage');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $id      = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $codes   = isset($_POST['permissions']) && is_array($_POST['permissions'])
                          ? $_POST['permissions']
                          : [];

            $svc = new \App\Services\RoleService();
            try {
                $svc->syncPermissions($id, $codes, $actorId);
                flash('success', t('roles.saved'));
            } catch (\App\Exceptions\RoleException $e) {
                flash('error', t('roles.err_' . $e->reason));
            }
            redirect('/roles/' . $id);
        }
    }

    // ---------------------------------------------------------
    // 10n. Housekeeping workflow (Phase 22)
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/housekeeping/my') {
        require_permission('housekeeping.view');

        $currentUserId = (int) (\App\Core\Auth::id() ?? 0);
        $svc           = new \App\Services\HousekeepingService();
        $tasks         = $svc->myTasks($currentUserId);

        $canUpdate  = \App\Core\Auth::can('housekeeping.update');
        $canInspect = \App\Core\Auth::can('housekeeping.inspect');

        require BASE_PATH . '/views/housekeeping/my_tasks.php';
        exit;
    }

    if ($method === 'GET') {
        $params = match_route('/housekeeping/room/{id}', $path);
        if ($params !== null) {
            require_permission('housekeeping.view');

            $roomId = (int) $params['id'];
            $rooms  = new \App\Repositories\RoomRepository(db());
            $room   = $rooms->findByIdWithRelations($roomId);

            if ($room === null) { error_page(404); }

            $svc        = new \App\Services\HousekeepingService();
            $history    = $svc->roomHistory($roomId);
            $taskRepo   = new \App\Repositories\HousekeepingTaskRepository(db());
            $activeTask = $taskRepo->activeForRoom($roomId);

            $canUpdate  = \App\Core\Auth::can('housekeeping.update');
            $canInspect = \App\Core\Auth::can('housekeeping.inspect');

            require BASE_PATH . '/views/housekeeping/room_detail.php';
            exit;
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/task/{id}/start', $path);
        if ($params !== null) {
            require_permission('housekeeping.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $taskId  = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc = new \App\Services\HousekeepingService();
            try {
                $svc->startTask($taskId, $actorId);
                flash('success', t('housekeeping.action.started'));
            } catch (\App\Exceptions\HousekeepingException $e) {
                flash('error', t('housekeeping.err_' . $e->reason));
            }
            redirect($_SERVER['HTTP_REFERER'] ?? '/housekeeping');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/task/{id}/complete', $path);
        if ($params !== null) {
            require_permission('housekeeping.update');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $taskId  = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $notes   = trim((string) ($_POST['notes'] ?? ''));

            $svc = new \App\Services\HousekeepingService();
            try {
                $svc->completeCleaning($taskId, $actorId, $notes !== '' ? $notes : null);
                flash('success', t('housekeeping.action.completed'));
            } catch (\App\Exceptions\HousekeepingException $e) {
                flash('error', t('housekeeping.err_' . $e->reason));
            }
            redirect($_SERVER['HTTP_REFERER'] ?? '/housekeeping');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/task/{id}/inspect', $path);
        if ($params !== null) {
            require_permission('housekeeping.inspect');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $taskId  = (int) $params['id'];
            $actorId = (int) (\App\Core\Auth::id() ?? 0);
            $notes   = trim((string) ($_POST['notes'] ?? ''));

            $svc = new \App\Services\HousekeepingService();
            try {
                $svc->inspect($taskId, $actorId, $notes !== '' ? $notes : null);
                flash('success', t('housekeeping.action.inspected'));
            } catch (\App\Exceptions\HousekeepingException $e) {
                flash('error', t('housekeeping.err_' . $e->reason));
            }
            redirect($_SERVER['HTTP_REFERER'] ?? '/housekeeping');
        }
    }

    if ($method === 'POST') {
        $params = match_route('/housekeeping/task/{id}/reject', $path);
        if ($params !== null) {
            require_permission('housekeeping.inspect');

            $token = $_POST['_token'] ?? null;
            if (!verify_csrf(is_string($token) ? $token : null)) {
                error_page(419);
            }

            $taskId  = (int) $params['id'];
            $reason  = trim((string) ($_POST['reason'] ?? ''));
            $actorId = (int) (\App\Core\Auth::id() ?? 0);

            $svc = new \App\Services\HousekeepingService();
            try {
                $svc->rejectInspection($taskId, $actorId, $reason);
                flash('success', t('housekeeping.action.rejected'));
            } catch (\App\Exceptions\HousekeepingException $e) {
                flash('error', t('housekeeping.err_' . $e->reason));
            }
            redirect($_SERVER['HTTP_REFERER'] ?? '/housekeeping');
        }
    }

        // ---------------------------------------------------------
    // 10o. Settings (Phase 23)
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/settings') {
        require_permission('settings.view');

        $svc         = new \App\Services\SettingsService();
        $groups      = $svc->grouped();
        $canUpdate   = \App\Core\Auth::can('settings.update');

        $errors = $_SESSION['_form_errors'] ?? [];
        unset($_SESSION['_form_errors']);

        $errorGlobal = $_SESSION['_form_error_global'] ?? null;
        unset($_SESSION['_form_error_global']);

        require BASE_PATH . '/views/settings/index.php';
        exit;
    }

    if ($method === 'POST' && $path === '/settings') {
        require_permission('settings.update');

        $token = $_POST['_token'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            error_page(419);
        }

        $actorId = (int) (\App\Core\Auth::id() ?? 0);
        $svc     = new \App\Services\SettingsService();

        // Strip CSRF token from the payload we hand to the service
        $input = $_POST;
        unset($input['_token']);

        try {
            $svc->save($input, $actorId);
            clear_old();
            unset($_SESSION['_form_errors'], $_SESSION['_form_error_global']);
            flash('success', t('settings.saved'));
            redirect('/settings');
        } catch (\App\Exceptions\SettingsException $e) {
            store_old($_POST);

            // Translate every per-field error key into a message
            $translated = [];
            foreach ($e->fieldErrors as $field => $msgKey) {
                $translated[$field] = t($msgKey);
            }

            $_SESSION['_form_errors'] = $translated;
            $_SESSION['_form_error_global'] = t('settings.err_invalid_input');
            flash('error', t('settings.err_invalid_input'));
            redirect('/settings');
        }
    }

    // ---------------------------------------------------------
    // 10l. Language routes
    // ---------------------------------------------------------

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

    if ($method === 'GET' && $path === '/language') {
        require BASE_PATH . '/views/language/select.php';
        exit;
    }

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

    if ($method === 'GET' && $path === '/index.php') {
        redirect('/');
    }

    if ($method === 'GET' && $path === '/') {
        if (empty($_SESSION['lang_seen']) && empty($_COOKIE[Translator::cookieName()])) {
            redirect('/language');
        }
        redirect('/dashboard');
    }

    // ---------------------------------------------------------
    // 11. 404
    // ---------------------------------------------------------
    error_page(404);

} catch (\Throwable $e) {
    // ---------------------------------------------------------
    // 12. Uncaught exception handler
    // ---------------------------------------------------------
    $logDir = LOG_PATH;
    if (!is_dir($logDir)) { @mkdir($logDir, 0775, true); }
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
