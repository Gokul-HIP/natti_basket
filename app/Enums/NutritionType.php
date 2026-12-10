<?php

namespace App\Enums;

enum NutritionType: string
{
    case Calories = 'calories';
    case Protein = 'protein';
    case Carbohydrates = 'carbohydrates';
    case TotalFat = 'total_fat';
    case SaturatedFat = 'saturated_fat';
    case TransFat = 'trans_fat';
    case DietaryFibre = 'dietary_fibre';
    case Sugar = 'sugar';
    case Sodium = 'sodium';
    case Potassium = 'potassium';
    case Calcium = 'calcium';
    case Iron = 'iron';
    case VitaminA = 'vitamin_a';
    case VitaminC = 'vitamin_c';
    case VitaminD = 'vitamin_d';

    public function label(): string
    {
        return match ($this) {
            self::Calories => 'Calories',
            self::Protein => 'Protein',
            self::Carbohydrates => 'Carbohydrates',
            self::TotalFat => 'Total Fat',
            self::SaturatedFat => 'Saturated Fat',
            self::TransFat => 'Trans Fat',
            self::DietaryFibre => 'Dietary Fibre',
            self::Sugar => 'Sugar',
            self::Sodium => 'Sodium',
            self::Potassium => 'Potassium',
            self::Calcium => 'Calcium',
            self::Iron => 'Iron',
            self::VitaminA => 'Vitamin A',
            self::VitaminC => 'Vitamin C',
            self::VitaminD => 'Vitamin D',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::Calories => 'kcal',
            self::Protein,
            self::Carbohydrates,
            self::TotalFat,
            self::SaturatedFat,
            self::TransFat,
            self::DietaryFibre,
            self::Sugar => 'g',
            self::Sodium,
            self::Potassium,
            self::Calcium,
            self::Iron,
            self::VitaminC => 'mg',
            self::VitaminA,
            self::VitaminD => 'mcg',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function unitMap(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->unit();
        }

        return $out;
    }
}
