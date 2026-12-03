<?php

namespace App\Enums;

enum UnitOfMeasure: string
{
    case Kilogram = 'kg';
    case Gram = 'g';
    case Bunch = 'bunch';
    case Piece = 'piece';
    case Pack = 'pack';
    case Dozen = 'dozen';
    case Millilitre = 'ml';
    case Litre = 'litre';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Kilogram->value => 'Kilogram (kg)',
            self::Gram->value => 'Gram (g)',
            self::Bunch->value => 'Bunch',
            self::Piece->value => 'Piece',
            self::Pack->value => 'Pack',
            self::Dozen->value => 'Dozen',
            self::Millilitre->value => 'Millilitre (ml)',
            self::Litre->value => 'Litre (litre)',
        ];
    }

    public function shortLabel(): string
    {
        return $this->value;
    }
}
