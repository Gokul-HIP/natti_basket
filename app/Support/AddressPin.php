<?php

namespace App\Support;

use App\Models\CustomerAddress;
use Illuminate\Validation\ValidationException;

/**
 * Shared validation, normalization, and snapshot helper for customer delivery address map pins.
 *
 * Coordinates are never logged by this helper.
 */
class AddressPin
{
    public const SOURCE_GPS = 'gps';

    public const SOURCE_PIN = 'pin';

    public const SOURCE_MANUAL = 'manual';

    /** @var list<string> */
    public const SOURCES = [
        self::SOURCE_GPS,
        self::SOURCE_PIN,
        self::SOURCE_MANUAL,
    ];

    public const INDIA_LAT_MIN = 6.0;

    public const INDIA_LAT_MAX = 37.5;

    public const INDIA_LNG_MIN = 68.0;

    public const INDIA_LNG_MAX = 98.0;

    /**
     * Shared validation rules for Livewire and /m API endpoints.
     *
     * @return array<string, list<string>>
     */
    public static function rules(bool $landmarkRequired = false): array
    {
        return [
            'landmark' => [$landmarkRequired ? 'required' : 'nullable', 'string', 'max:150'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location_source' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'landmark.required' => 'Please add a nearby landmark so our delivery partner can find your door.',
            'latitude.numeric' => 'Please select a valid pin location.',
            'longitude.numeric' => 'Please select a valid pin location.',
            'latitude.between' => 'Please drop the pin inside India.',
            'longitude.between' => 'Please drop the pin inside India.',
        ];
    }

    /**
     * Validate paired pin rules (both-or-neither, not 0,0, inside India bounding box)
     * and return normalized fields ready for persistence.
     *
     * @param  array<string, mixed>  $input
     * @return array{latitude: ?float, longitude: ?float, location_source: ?string, location_set_at: ?\Illuminate\Support\Carbon}
     *
     * @throws ValidationException
     */
    public static function normalize(array $input, ?CustomerAddress $existing = null): array
    {
        $rawLat = $input['latitude'] ?? null;
        $rawLng = $input['longitude'] ?? null;

        $hasLat = $rawLat !== null && $rawLat !== '';
        $hasLng = $rawLng !== null && $rawLng !== '';

        if ($hasLat !== $hasLng) {
            throw ValidationException::withMessages([
                'latitude' => 'Please provide both latitude and longitude for the map pin.',
            ]);
        }

        if (! $hasLat) {
            return [
                'latitude' => null,
                'longitude' => null,
                'location_source' => null,
                'location_set_at' => null,
            ];
        }

        if (! is_numeric($rawLat) || ! is_numeric($rawLng)) {
            throw ValidationException::withMessages([
                'latitude' => 'Please select a valid pin location.',
            ]);
        }

        $lat = round((float) $rawLat, 7);
        $lng = round((float) $rawLng, 7);

        if (! is_finite($lat) || ! is_finite($lng) || ($lat == 0.0 && $lng == 0.0)) {
            throw ValidationException::withMessages([
                'latitude' => 'Please drop the pin inside India.',
            ]);
        }

        if (
            $lat < self::INDIA_LAT_MIN || $lat > self::INDIA_LAT_MAX
            || $lng < self::INDIA_LNG_MIN || $lng > self::INDIA_LNG_MAX
        ) {
            throw ValidationException::withMessages([
                'latitude' => 'Please drop the pin inside India.',
            ]);
        }

        $rawSource = is_string($input['location_source'] ?? null)
            ? strtolower(trim($input['location_source']))
            : '';
        $source = in_array($rawSource, self::SOURCES, true) ? $rawSource : null;

        $sameAsExisting = $existing !== null
            && $existing->latitude !== null
            && $existing->longitude !== null
            && round((float) $existing->latitude, 7) === $lat
            && round((float) $existing->longitude, 7) === $lng;

        return [
            'latitude' => $lat,
            'longitude' => $lng,
            'location_source' => $source ?? ($sameAsExisting ? $existing->location_source : self::SOURCE_PIN),
            'location_set_at' => $sameAsExisting ? $existing->location_set_at : now(),
        ];
    }

    /**
     * Snapshot fields copied onto orders.delivery_address_snapshot at creation time.
     *
     * @return array{latitude: ?float, longitude: ?float, location_source: ?string}
     */
    public static function snapshotFields(CustomerAddress $address): array
    {
        if ($address->latitude === null || $address->longitude === null) {
            return [
                'latitude' => null,
                'longitude' => null,
                'location_source' => null,
            ];
        }

        return [
            'latitude' => round((float) $address->latitude, 7),
            'longitude' => round((float) $address->longitude, 7),
            'location_source' => is_string($address->location_source) && $address->location_source !== ''
                ? $address->location_source
                : null,
        ];
    }
}
