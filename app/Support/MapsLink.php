<?php

namespace App\Support;

class MapsLink
{
    /**
     * Single precedence resolver for order delivery locations.
     *
     * Priority order:
     * 0. TODO (DP-UI7): WhatsApp-received location pin for this order (top priority when present).
     * 1. Order's own delivery_address_snapshot coordinates.
     * 2. Linked customerAddress current pin (ONLY when the order is not yet delivered/cancelled/failed).
     * 3. None -> text query / approximate.
     *
     * @return array{navigate: string, view: string, approximate: bool, has_exact_pin: bool, display: string}
     */
    public static function resolveForOrder(\App\Models\Order $order): array
    {
        $snapshot = is_array($order->delivery_address_snapshot) ? $order->delivery_address_snapshot : [];
        $coords = self::extractCoordinates($snapshot);

        $addressForLinks = $snapshot;
        if ($coords === null && ! self::isTerminalOrder($order)) {
            $linked = $order->customerAddress;
            if ($linked !== null) {
                $linkedCoords = self::extractCoordinates([
                    'latitude' => $linked->latitude,
                    'longitude' => $linked->longitude,
                ]);
                if ($linkedCoords !== null) {
                    $coords = $linkedCoords;
                    $addressForLinks['latitude'] = $linkedCoords[0];
                    $addressForLinks['longitude'] = $linkedCoords[1];
                }
            }
        }

        $result = self::forAddress($addressForLinks);
        $result['has_exact_pin'] = $coords !== null;

        return $result;
    }

    private static function isTerminalOrder(\App\Models\Order $order): bool
    {
        $deliveryStatus = $order->delivery_status instanceof \App\Enums\OrderDeliveryStatus
            ? $order->delivery_status
            : (is_string($order->delivery_status) ? \App\Enums\OrderDeliveryStatus::tryFrom($order->delivery_status) : null);

        if (in_array($deliveryStatus, [
            \App\Enums\OrderDeliveryStatus::Delivered,
            \App\Enums\OrderDeliveryStatus::Cancelled,
            \App\Enums\OrderDeliveryStatus::DeliveryFailed,
            \App\Enums\OrderDeliveryStatus::ReturnedToStore,
        ], true)) {
            return true;
        }

        $orderStatus = $order->order_status instanceof \App\Enums\OrderStatus
            ? $order->order_status
            : (is_string($order->order_status) ? \App\Enums\OrderStatus::tryFrom($order->order_status) : null);

        return in_array($orderStatus, [
            \App\Enums\OrderStatus::Completed,
            \App\Enums\OrderStatus::Cancelled,
            \App\Enums\OrderStatus::ReturnedToStore,
        ], true);
    }

    /**
     * Build Google Maps Navigate (two-wheeler), View, display string, and approximate flag
     * from an order delivery_address_snapshot or customer address array.
     *
     * @param  array<string, mixed>  $address
     * @return array{navigate: string, view: string, approximate: bool, display: string}
     */
    public static function forAddress(array $address): array
    {
        $line1 = self::cleanPart((string) ($address['address_line_1'] ?? $address['line1'] ?? ''));
        $line2 = self::cleanPart((string) ($address['address_line_2'] ?? $address['line2'] ?? ''));
        $landmark = self::cleanPart((string) ($address['landmark'] ?? ''));
        $area = self::cleanPart((string) ($address['area_name'] ?? $address['area'] ?? ''));
        $city = self::cleanPart((string) ($address['city_name'] ?? $address['city'] ?? ''));
        $state = self::cleanPart((string) ($address['state'] ?? ''));
        $pincode = self::cleanPart((string) ($address['pincode'] ?? ''));

        $displayParts = self::dedupeParts(array_filter([
            $line1,
            $line2,
            $landmark,
            $area,
            $city,
            $state,
            $pincode,
        ], static fn (string $v): bool => $v !== ''));
        $display = implode(', ', $displayParts);

        $coords = self::extractCoordinates($address);
        if ($coords !== null) {
            [$lat, $lng] = $coords;
            $dest = self::formatCoord($lat).','.self::formatCoord($lng);

            return [
                'navigate' => 'https://www.google.com/maps/dir/?api=1&destination='.$dest.'&travelmode=two-wheeler',
                'view' => 'https://www.google.com/maps/search/?api=1&query='.$dest,
                'approximate' => false,
                'display' => $display,
            ];
        }

        $line1Len = mb_strlen($line1);
        $hasAreaOrPin = $area !== '' || $pincode !== '';
        $approximate = $line1Len < 5 || ! $hasAreaOrPin;

        $queryParts = $approximate
            ? self::dedupeParts(array_filter([$area, $city, $state, $pincode, 'India'], static fn (string $v): bool => $v !== ''))
            : self::dedupeParts(array_filter([$line1, $line2, $landmark, $area, $city, $state, $pincode, 'India'], static fn (string $v): bool => $v !== ''));

        $queryText = implode(', ', $queryParts);
        if ($queryText === '') {
            return [
                'navigate' => '',
                'view' => '',
                'approximate' => true,
                'display' => $display,
            ];
        }

        $encoded = rawurlencode($queryText);

        return [
            'navigate' => 'https://www.google.com/maps/dir/?api=1&destination='.$encoded.'&travelmode=two-wheeler',
            'view' => 'https://www.google.com/maps/search/?api=1&query='.$encoded,
            'approximate' => $approximate,
            'display' => $display,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{0: float, 1: float}|null
     */
    private static function extractCoordinates(array $address): ?array
    {
        $rawLat = $address['latitude'] ?? $address['lat'] ?? null;
        $rawLng = $address['longitude'] ?? $address['lng'] ?? null;

        if (! is_numeric($rawLat) || ! is_numeric($rawLng)) {
            return null;
        }

        $lat = (float) $rawLat;
        $lng = (float) $rawLng;

        if (! is_finite($lat) || ! is_finite($lng)) {
            return null;
        }

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return null;
        }

        return [$lat, $lng];
    }

    private static function formatCoord(float $value): string
    {
        $formatted = number_format($value, 6, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    private static function cleanPart(string $value): string
    {
        $normalized = str_replace(['—', '–'], ', ', $value);
        $normalized = preg_replace('/\s*,\s*/u', ', ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
        $normalized = trim($normalized, " \t\n\r\0\x0B,");

        return $normalized;
    }

    /**
     * @param  list<string>  $parts
     * @return list<string>
     */
    private static function dedupeParts(array $parts): array
    {
        $result = [];
        $haystack = '';

        foreach ($parts as $part) {
            $needle = mb_strtolower($part);
            if ($needle === '') {
                continue;
            }
            if ($haystack !== '' && str_contains($haystack, $needle)) {
                continue;
            }
            $result[] = $part;
            $haystack = mb_strtolower(implode(', ', $result));
        }

        return $result;
    }
}
