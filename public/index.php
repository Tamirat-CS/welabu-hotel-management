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

        $board = [];
        if ($role === 'housekeeping') {
            $board = $dashRepo->housekeepingBoard();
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
    // 10c. Floors CRUD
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
    // 10d. Room Types CRUD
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
    // 10e. Rooms CRUD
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
    // 10f. Guests CRUD
    // ---------------------------------------------------------

    // --- GET /guests — list with filters ----------------------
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

    // --- GET /guests/new — registration form ------------------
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

    // --- POST /guests — create --------------------------------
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

    // --- GET /guests/{id}/edit — edit form --------------------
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

    // --- POST /guests/{id} — update ---------------------------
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

    // --- POST /guests/{id}/delete — soft delete ---------------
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

    // --- GET /guests/{id} — show detail ------------------------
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

            // Reservations placeholder — will be wired in Phase 11
            $reservations = [];

            require BASE_PATH . '/views/guests/show.php';
            exit;
        }
    }

    // ---------------------------------------------------------
    // 10g. Housekeeping routes
    // ---------------------------------------------------------

    if ($method === 'GET' && $path === '/housekeeping') {
        require_permission('housekeeping.view');

        $svc   = new \App\Services\HousekeepingService();
        $board = $svc->getBoard();
        $stats = $svc->stats();

        $staff    = $svc->staffOptions();
        $activity = $svc->recentActivity(15);

        $canUpdate = \App\Core\Auth::can('housekeeping.update');
        $canAssign = \App\Core\Auth::can('housekeeping.update');
        $canReport = \App\Core\Auth::can('maintenance.create');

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
    // 10h. Maintenance routes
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

            $id  = (int) $params['id'];
            $svc = new \App\Services\MaintenanceService();
            $result = $svc->startProgress($id);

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
    // 10i. Language routes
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
