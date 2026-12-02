<?php

namespace App\Support;

use App\Models\Area;
use App\Models\City;
use App\Models\ServiceArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for City -> Area -> Service Area serviceability,
 * delivery-charge resolution, and capacity interpretation.
 */
class ServiceabilityQuery
{
    public const PINCODE_REGEX = '/^[1-9][0-9]{5}$/';

    /**
     * Apply the mandatory 3-tier active filter (service_area + area + city) to a ServiceArea query.
     */
    public static function applyServiceableFilter(Builder $query): Builder
    {
        return $query
            ->where('service_areas.is_active', true)
            ->whereHas('area', function (Builder $areaQuery): void {
                $areaQuery
                    ->where('areas.is_active', true)
                    ->whereHas('city', function (Builder $cityQuery): void {
                        $cityQuery->where('cities.is_active', true);
                    });
            });
    }

    /**
     * Filter cities that are active and contain at least one active area with an active service area.
     */
    public static function applyServiceableCityFilter(Builder $query): Builder
    {
        return $query
            ->where('cities.is_active', true)
            ->whereHas('areas', function (Builder $areaQuery): void {
                $areaQuery
                    ->where('areas.is_active', true)
                    ->whereHas('serviceAreas', function (Builder $serviceAreaQuery): void {
                        $serviceAreaQuery->where('service_areas.is_active', true);
                    });
            });
    }

    /**
     * Filter areas that are active, belong to an active city, and contain at least one active service area.
     */
    public static function applyServiceableAreaFilter(Builder $query): Builder
    {
        return $query
            ->where('areas.is_active', true)
            ->whereHas('city', function (Builder $cityQuery): void {
                $cityQuery->where('cities.is_active', true);
            })
            ->whereHas('serviceAreas', function (Builder $serviceAreaQuery): void {
                $serviceAreaQuery->where('service_areas.is_active', true);
            });
    }

    public static function serviceableCities(): Builder
    {
        return self::applyServiceableCityFilter(City::query())->orderBy('name');
    }

    public static function serviceableAreasForCity(int $cityId): Builder
    {
        return self::applyServiceableAreaFilter(Area::query())
            ->where('areas.city_id', $cityId)
            ->orderBy('name');
    }

    public static function serviceableServiceAreas(?int $areaId = null): Builder
    {
        return self::applyServiceableFilter(ServiceArea::query()->with(['area.city']))
            ->when($areaId !== null, fn (Builder $q): Builder => $q->where('service_areas.area_id', $areaId))
            ->orderBy('pincode');
    }

    public static function isServiceAreaServiceable(?ServiceArea $serviceArea): bool
    {
        if (! $serviceArea || ! $serviceArea->exists) {
            return false;
        }

        // Re-evaluate directly from database state so deactivated parent records invalidate cached models immediately.
        return self::applyServiceableFilter(ServiceArea::query())
            ->whereKey($serviceArea->id)
            ->exists();
    }

    /**
     * Return every configured area (active or inactive) matching a six-digit pincode,
     * evaluated through the shared 3-level serviceability hierarchy.
     *
     * @return Collection<int, array{
     *     service_area: ServiceArea,
     *     city_name: string,
     *     city_active: bool,
     *     area_name: string,
     *     area_name_kn: ?string,
     *     area_active: bool,
     *     pincode: string,
     *     service_area_active: bool,
     *     is_serviceable: bool,
     *     failure_reason: ?string,
     *     delivery_charge: array{amount_paise: ?int, is_free: bool, is_configured: bool, source: string, label: string},
     *     daily_capacity: ?int,
     *     capacity_label: string
     * }>
     */
    public static function testPincode(string $pincode): Collection
    {
        $normalized = trim($pincode);

        $records = ServiceArea::query()
            ->with(['area.city'])
            ->where('service_areas.pincode', $normalized)
            ->join('areas', 'areas.id', '=', 'service_areas.area_id')
            ->join('cities', 'cities.id', '=', 'areas.city_id')
            ->orderBy('cities.name')
            ->orderBy('areas.name')
            ->select('service_areas.*')
            ->get();

        $serviceableIds = self::applyServiceableFilter(ServiceArea::query())
            ->where('service_areas.pincode', $normalized)
            ->pluck('service_areas.id')
            ->flip();

        return $records->map(function (ServiceArea $serviceArea) use ($serviceableIds): array {
            $area = $serviceArea->area;
            $city = $area?->city;

            $cityActive = (bool) ($city?->is_active ?? false);
            $areaActive = (bool) ($area?->is_active ?? false);
            $serviceAreaActive = (bool) $serviceArea->is_active;
            $isServiceable = $serviceableIds->has($serviceArea->id);

            $inactiveReasons = [];
            if (! $cityActive) {
                $inactiveReasons[] = 'City is inactive';
            }
            if (! $areaActive) {
                $inactiveReasons[] = 'Area is inactive';
            }
            if (! $serviceAreaActive) {
                $inactiveReasons[] = 'Service area pincode is inactive';
            }

            return [
                'service_area' => $serviceArea,
                'city_name' => (string) ($city?->name ?? 'Unknown'),
                'city_active' => $cityActive,
                'area_name' => (string) ($area?->name ?? 'Unknown'),
                'area_name_kn' => $area?->name_kn,
                'area_active' => $areaActive,
                'pincode' => (string) $serviceArea->pincode,
                'service_area_active' => $serviceAreaActive,
                'is_serviceable' => $isServiceable,
                'failure_reason' => $inactiveReasons !== [] ? implode(' • ', $inactiveReasons) : null,
                'delivery_charge' => self::resolveDeliveryCharge($serviceArea),
                'daily_capacity' => $serviceArea->daily_capacity,
                'capacity_label' => $serviceArea->formattedCapacity(),
            ];
        });
    }

    /**
     * Resolve delivery charge semantics:
     * 1. Non-NULL integer >= 1 -> service-area charge in paise
     * 2. Explicit 0 -> Free Delivery
     * 3. NULL -> Uses Settings default (not configured yet; never treated as free)
     *
     * @return array{amount_paise: ?int, is_free: bool, is_configured: bool, source: string, label: string}
     */
    public static function resolveDeliveryCharge(ServiceArea $serviceArea): array
    {
        if ($serviceArea->delivery_charge_paise === 0) {
            return [
                'amount_paise' => 0,
                'is_free' => true,
                'is_configured' => true,
                'source' => 'Service Area (Explicit Free)',
                'label' => '₹0.00 (Free Delivery)',
            ];
        }

        if ($serviceArea->delivery_charge_paise !== null) {
            $rupees = number_format($serviceArea->delivery_charge_paise / 100, 2);

            return [
                'amount_paise' => $serviceArea->delivery_charge_paise,
                'is_free' => false,
                'is_configured' => true,
                'source' => 'Service Area Override',
                'label' => "₹{$rupees}",
            ];
        }

        return [
            'amount_paise' => null,
            'is_free' => false,
            'is_configured' => false,
            'source' => 'Settings Default (Unconfigured)',
            'label' => 'Uses Settings default (not configured yet)',
        ];
    }

    /**
     * Count customer addresses linked to the given service area IDs once Stage B linking exists.
     *
     * @param  list<int>  $serviceAreaIds
     */
    public static function countLinkedCustomerAddresses(array $serviceAreaIds): int
    {
        if ($serviceAreaIds === [] || ! Schema::hasColumn('customer_addresses', 'service_area_id')) {
            return 0;
        }

        return (int) DB::table('customer_addresses')
            ->whereIn('service_area_id', $serviceAreaIds)
            ->count();
    }
}
