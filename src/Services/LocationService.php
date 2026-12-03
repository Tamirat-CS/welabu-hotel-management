<?php

declare(strict_types=1);

namespace App\Services;

/**
 * LocationService
 * =========================================================
 * Location-based services anchored at Welabu Hotel,
 * Tulu Bolo Town, Oromia (Addis-Jimma Corridor: Asgori <-> Waliso).
 * =========================================================
 */
final class LocationService
{
    public const DEFAULT_LAT = 8.6667;
    public const DEFAULT_LNG = 38.2167;
    public const MAX_CORRIDOR_KM = 45.0;
    public const TULU_BOLO_RADIUS_KM = 6.0;

    /**
     * Corridor checkpoints along Asgori <-> Tulu Bolo <-> Waliso.
     *
     * @return array<string,array{label:string,lat:float,lng:float,zone:string,eta_min:int,is_town_hub:bool}>
     */
    public static function corridorCheckpoints(): array
    {
        return [
            'tulu_bolo_center' => [
                'label'       => 'Tulu Bolo Town (Main Road / Center)',
                'lat'         => 8.6667,
                'lng'         => 38.2167,
                'zone'        => 'Tulu Bolo Town',
                'eta_min'     => 25,
                'is_town_hub' => true,
            ],
            'bantu' => [
                'label'       => 'Bantu (Tulu Bolo - Asgori Corridor)',
                'lat'         => 8.7200,
                'lng'         => 38.2730,
                'zone'        => 'Asgori - Tulu Bolo Corridor',
                'eta_min'     => 40,
                'is_town_hub' => false,
            ],
            'asgori' => [
                'label'       => 'Asgori Town',
                'lat'         => 8.7860,
                'lng'         => 38.3340,
                'zone'        => 'Asgori - Tulu Bolo Corridor',
                'eta_min'     => 55,
                'is_town_hub' => false,
            ],
            'dillela' => [
                'label'       => 'Dillela / Roge (Tulu Bolo - Waliso Corridor)',
                'lat'         => 8.6100,
                'lng'         => 38.1200,
                'zone'        => 'Tulu Bolo - Waliso Corridor',
                'eta_min'     => 45,
                'is_town_hub' => false,
            ],
            'chitu' => [
                'label'       => 'Chitu (Tulu Bolo - Waliso Corridor)',
                'lat'         => 8.5750,
                'lng'         => 38.0450,
                'zone'        => 'Tulu Bolo - Waliso Corridor',
                'eta_min'     => 60,
                'is_town_hub' => false,
            ],
            'waliso' => [
                'label'       => 'Waliso Town',
                'lat'         => 8.5340,
                'lng'         => 37.9650,
                'zone'        => 'Tulu Bolo - Waliso Corridor',
                'eta_min'     => 75,
                'is_town_hub' => false,
            ],
        ];
    }

    /**
     * Hotel GPS center from service_config or Tulu Bolo defaults.
     *
     * @return array{lat:float,lng:float}
     */
    public function hotelCoordinates(): array
    {
        $lat = function_exists('service_config')
            ? (float) service_config('hotel.lat', self::DEFAULT_LAT)
            : self::DEFAULT_LAT;
        $lng = function_exists('service_config')
            ? (float) service_config('hotel.lng', self::DEFAULT_LNG)
            : self::DEFAULT_LNG;

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0 || ($lat === 0.0 && $lng === 0.0)) {
            return ['lat' => self::DEFAULT_LAT, 'lng' => self::DEFAULT_LNG];
        }
        return ['lat' => $lat, 'lng' => $lng];
    }

    /**
     * Haversine great-circle distance in kilometers.
     */
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
        return round($earthKm * $c, 2);
    }

    /**
     * Evaluate delivery zone, distance, and fee for an order.
     *
     * @return array{
     *   ok:bool,
     *   reason:?string,
     *   service_mode:string,
     *   corridor_point:string,
     *   delivery_zone:string,
     *   distance_km:float,
     *   delivery_fee:float,
     *   eta_minutes:int,
     *   lat:?float,
     *   lng:?float
     * }
     */
    public function evaluateDelivery(
        string $serviceMode,
        string $corridorKey,
        ?float $lat = null,
        ?float $lng = null
    ): array {
        $hotel       = $this->hotelCoordinates();
        $checkpoints = self::corridorCheckpoints();
        $townFee     = function_exists('service_config') ? (float) service_config('delivery.tulu_bolo_fee', 50.0) : 50.0;
        $corridorFee = function_exists('service_config') ? (float) service_config('delivery.corridor_fee', 150.0) : 150.0;

        if ($serviceMode === 'pickup') {
            return [
                'ok'             => true,
                'reason'         => null,
                'service_mode'   => 'pickup',
                'corridor_point' => 'Welabu Hotel, Tulu Bolo',
                'delivery_zone'  => 'Hotel Pickup / Dine-In (Tulu Bolo)',
                'distance_km'    => 0.0,
                'delivery_fee'   => 0.0,
                'eta_minutes'    => 20,
                'lat'            => $hotel['lat'],
                'lng'            => $hotel['lng'],
            ];
        }

        $hasGps = $lat !== null && $lng !== null
            && $lat >= -90.0 && $lat <= 90.0
            && $lng >= -180.0 && $lng <= 180.0
            && !($lat === 0.0 && $lng === 0.0);

        $cp = $checkpoints[$corridorKey] ?? $checkpoints['tulu_bolo_center'];
        if (!$hasGps) {
            $lat = $cp['lat'];
            $lng = $cp['lng'];
        }

        $dist = $this->distanceKm($hotel['lat'], $hotel['lng'], (float) $lat, (float) $lng);

        if ($dist > self::MAX_CORRIDOR_KM) {
            return [
                'ok'             => false,
                'reason'         => 'outside_corridor',
                'service_mode'   => $serviceMode,
                'corridor_point' => $cp['label'],
                'delivery_zone'  => 'Outside Asgori - Tulu Bolo - Waliso Corridor',
                'distance_km'    => $dist,
                'delivery_fee'   => $corridorFee,
                'eta_minutes'    => 90,
                'lat'            => (float) $lat,
                'lng'            => (float) $lng,
            ];
        }

        if ($serviceMode === 'tulu_bolo_delivery' && $dist <= self::TULU_BOLO_RADIUS_KM) {
            return [
                'ok'             => true,
                'reason'         => null,
                'service_mode'   => 'tulu_bolo_delivery',
                'corridor_point' => $cp['label'],
                'delivery_zone'  => 'Tulu Bolo Town',
                'distance_km'    => $dist,
                'delivery_fee'   => round($townFee, 2),
                'eta_minutes'    => max(20, (int) round(15 + ($dist * 3))),
                'lat'            => (float) $lat,
                'lng'            => (float) $lng,
            ];
        }

        // Otherwise classify along the Asgori <-> Tulu Bolo <-> Waliso corridor
        $zone = $cp['zone'];
        if ($hasGps) {
            if ($dist <= self::TULU_BOLO_RADIUS_KM) {
                $zone = 'Tulu Bolo Town';
            } elseif ((float) $lat >= $hotel['lat'] && (float) $lng >= $hotel['lng']) {
                $zone = 'Asgori - Tulu Bolo Corridor';
            } else {
                $zone = 'Tulu Bolo - Waliso Corridor';
            }
        }

        $effectiveMode = $dist <= self::TULU_BOLO_RADIUS_KM ? 'tulu_bolo_delivery' : 'corridor_delivery';
        $fee           = $dist <= self::TULU_BOLO_RADIUS_KM ? $townFee : $corridorFee;

        return [
            'ok'             => true,
            'reason'         => null,
            'service_mode'   => $effectiveMode,
            'corridor_point' => $cp['label'],
            'delivery_zone'  => $zone,
            'distance_km'    => $dist,
            'delivery_fee'   => round($fee, 2),
            'eta_minutes'    => max(25, (int) round(20 + ($dist * 1.8))),
            'lat'            => (float) $lat,
            'lng'            => (float) $lng,
        ];
    }
}
