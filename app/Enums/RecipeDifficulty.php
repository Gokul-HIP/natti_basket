<?php

namespace App\Enums;

enum RecipeDifficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function label(): string
    {
        return match ($this) {
            self::Easy => 'Easy',
            self::Medium => 'Medium',
            self::Hard => 'Hard',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Easy->value => self::Easy->label(),
            self::Medium->value => self::Medium->label(),
            self::Hard->value => self::Hard->label(),
        ];
    }
}
