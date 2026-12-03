<?php

namespace App\Enums;

enum VehicleType: string
{
    case Bicycle = 'bicycle';
    case Scooter = 'scooter';
    case Motorcycle = 'motorcycle';
    case EvVan = 'ev_van';
    case MiniTruck = 'mini_truck';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Bicycle->value => 'Bicycle',
            self::Scooter->value => 'Scooter',
            self::Motorcycle->value => 'Motorcycle',
            self::EvVan->value => 'EV Van',
            self::MiniTruck->value => 'Mini Truck',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
