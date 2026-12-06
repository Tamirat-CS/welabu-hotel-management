<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\SchemaBootstrap;
use App\Models\Customer;
use App\Models\HotelServiceItem;
use App\Models\RemoteOrder;
use App\Models\Room;
use App\Models\User;
use App\Repositories\DashboardRepository;
use App\Repositories\RemoteOrderRepository;
use App\Repositories\RoomRepository;
use App\Services\CustomerAuthService;
use App\Services\LocationService;
use App\Services\RemoteOrderService;

/**
 * ApiController
 * =========================================================
 * JSON REST API controller powering the Welabu Hotel
 * installable PWA mobile/desktop app shell.
 * Reuses existing Repositories, Services, and App\Models\*.
 * =========================================================
 */
final class ApiController
{
    public function bootstrap(): never
    {
        $locSvc      = new LocationService();
        $catalog     = [];
        $roomTypes   = [];
        $payments    = ['cbe' => '1000371325836', 'telebirr' => '0930909214'];
        $coords      = ['lat' => 8.6667, 'lng' => 38.2167];
        $actor       = null;
        $dbConnected = true;
        $dbDiag      = null;

        try {
            $cfg = require dirname(__DIR__, 2) . '/config/config.php';
            SchemaBootstrap::ensureReady(db(), is_array($cfg['db'] ?? null) ? $cfg['db'] : null);
            $orderSvc  = new RemoteOrderService();
            $dashRepo  = new DashboardRepository(db());
            $catalog   = HotelServiceItem::fromRows($orderSvc->catalog());
            $roomTypes = $dashRepo->availableRoomTypesCatalog();
            $payments  = $orderSvc->paymentAccounts();
            $coords    = $locSvc->hotelCoordinates();
            $actor     = $this->resolveCurrentActor();
        } catch (\Throwable) {
            $dbConnected = false;
            $dbDiag      = Database::connectionDiagnostic();
        }

        $hotelName = (string) setting('hotel.name', 'Welabu Motel');
        $hotelCity = (string) setting('hotel.city', 'Tulu Bolo');

        $this->json(200, [
            'ok'            => true,
            'db_ready'      => $dbConnected,
            'db_diagnostic' => $dbDiag,
            'hotel'         => [
                'name'        => $hotelName,
                'city'        => $hotelCity,
                'region'      => (string) setting('hotel.region', 'Oromia (South West Shewa)'),
                'phone'       => (string) setting('hotel.phone', '+251 93 090 9214'),
                'email'       => (string) setting('hotel.email', 'info@welabuhotel.et'),
                'coordinates' => $coords,
            ],
            'payments'    => $payments,
            'checkpoints' => LocationService::corridorCheckpoints(),
            'catalog'     => $catalog,
            'room_types'  => $roomTypes,
            'actor'       => $actor,
            'lang'        => function_exists('lang') ? lang() : 'en',
        ]);
    }

    public function dashboard(): never
    {
        if (Auth::check()) {
            $userRow  = Auth::user() ?? [];
            $user     = User::fromRow($userRow);
            $dashRepo = new DashboardRepository(db());
            $summary  = $dashRepo->summaryForRole($user->roleCode(), $user->id());
            $roRecent = is_array($summary['remote_orders']['recent'] ?? null)
                ? RemoteOrder::fromRows($summary['remote_orders']['recent'])
                : [];

            $this->json(200, [
                'ok'            => true,
                'actor'         => $user,
                'summary'       => $summary,
                'remote_orders' => $roRecent,
            ]);
        }

        $customerRow = (new CustomerAuthService())->currentCustomer();
        if ($customerRow !== null) {
            $customer  = Customer::fromRow($customerRow);
            $orderRepo = new RemoteOrderRepository(db());
            $myOrders  = RemoteOrder::fromRows(
                array_slice($orderRepo->listForCustomer($customer->id(), $customer->phone(), $customer->email()), 0, 30)
            );

            $this->json(200, [
                'ok'     => true,
                'actor'  => $customer,
                'orders' => $myOrders,
            ]);
        }

        $this->json(401, ['ok' => false, 'error' => 'Authentication required.']);
    }

    public function rooms(): never
    {
        if (Auth::check()) {
            if (!Auth::can('rooms.view')) {
                $this->json(403, ['ok' => false, 'error' => 'Insufficient permissions.']);
            }
            $repo  = new RoomRepository(db());
            $rooms = Room::fromRows($repo->listFiltered([]));
            $this->json(200, ['ok' => true, 'scope' => 'staff', 'rooms' => $rooms]);
        }

        $roomTypes = (new DashboardRepository(db()))->availableRoomTypesCatalog();
        $this->json(200, ['ok' => true, 'scope' => 'public', 'room_types' => $roomTypes]);
    }

    public function orders(): never
    {
        $orderRepo = new RemoteOrderRepository(db());

        if (Auth::check()) {
            if (!Auth::can('remote_orders.view')) {
                $this->json(403, ['ok' => false, 'error' => 'Insufficient permissions.']);
            }
            $summary = $orderRepo->dashboardSummary(30);
            $this->json(200, [
                'ok'      => true,
                'scope'   => 'staff',
                'metrics' => [
                    'total'           => $summary['total'],
                    'pending'         => $summary['pending'],
                    'active_delivery' => $summary['active_delivery'],
                    'delivered'       => $summary['delivered'],
                ],
                'orders'  => RemoteOrder::fromRows($summary['recent']),
            ]);
        }

        $customerRow = (new CustomerAuthService())->currentCustomer();
        if ($customerRow !== null) {
            $customer = Customer::fromRow($customerRow);
            $orders   = RemoteOrder::fromRows(
                $orderRepo->listForCustomer($customer->id(), $customer->phone(), $customer->email())
            );
            $this->json(200, ['ok' => true, 'scope' => 'customer', 'orders' => $orders]);
        }

        $this->json(401, ['ok' => false, 'error' => 'Authentication required.']);
    }

    public function trackOrder(): never
    {
        $orderNo = trim((string) ($_GET['order_no'] ?? ''));
        $phone   = trim((string) ($_GET['phone'] ?? ''));
        if ($orderNo === '' || $phone === '') {
            $this->json(422, ['ok' => false, 'error' => 'order_no and phone are required.']);
        }

        $row = (new RemoteOrderRepository(db()))->findByOrderNoAndPhone($orderNo, $phone);
        if ($row === null) {
            $this->json(404, ['ok' => false, 'error' => 'Order not found for that order number and phone.']);
        }

        $this->json(200, ['ok' => true, 'order' => RemoteOrder::fromRow($row)]);
    }

    private function resolveCurrentActor(): ?array
    {
        if (Auth::check()) {
            $u = Auth::user();
            return $u !== null ? User::fromRow($u)->toPublicArray() : null;
        }
        $c = (new CustomerAuthService())->currentCustomer();
        return $c !== null ? Customer::fromRow($c)->toPublicArray() : null;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function json(int $status, array $payload): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
}
