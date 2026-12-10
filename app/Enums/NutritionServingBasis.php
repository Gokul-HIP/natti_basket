<?php

namespace App\Enums;

enum NutritionServingBasis: string
{
    case Per100G = 'per_100g';
    case Per100Ml = 'per_100ml';
    case PerServing = 'per_serving';
    case PerPiece = 'per_piece';
    case PerPack = 'per_pack';

    public function label(): string
    {
        return match ($this) {
            self::Per100G => 'Per 100 g',
            self::Per100Ml => 'Per 100 ml',
            self::PerServing => 'Per serving',
            self::PerPiece => 'Per piece',
            self::PerPack => 'Per pack',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Per100G->value => self::Per100G->label(),
            self::Per100Ml->value => self::Per100Ml->label(),
            self::PerServing->value => self::PerServing->label(),
            self::PerPiece->value => self::PerPiece->label(),
            self::PerPack->value => self::PerPack->label(),
        ];
    }
}
