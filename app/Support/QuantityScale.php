<?php

namespace App\Support;

use App\Enums\UnitOfMeasure;
use Illuminate\Validation\ValidationException;

final class QuantityScale
{
    public const SCALE = 1000;

    /**
     * Units that only accept whole integer quantities (no fractional values).
     *
     * @var list<UnitOfMeasure>
     */
    private const WHOLE_UNITS = [
        UnitOfMeasure::Piece,
        UnitOfMeasure::Pack,
        UnitOfMeasure::Bunch,
        UnitOfMeasure::Dozen,
    ];

    public static function isWholeUnit(UnitOfMeasure $unit): bool
    {
        return in_array($unit, self::WHOLE_UNITS, true);
    }

    /**
     * Parse a user-supplied quantity string into exact integer milli-units (scale 1000).
     * Never uses floating-point math.
     *
     * @throws ValidationException
     */
    public static function parseToMilli(
        string|int|float $raw,
        UnitOfMeasure $unit,
        string $field = 'quantity',
        bool $allowZero = false,
    ): int {
        $value = trim((string) $raw);

        if ($value === '' || ! preg_match('/^\d+(?:\.(\d+))?$/', $value, $matches)) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid non-negative quantity.',
            ]);
        }

        $fraction = $matches[1] ?? '';

        if (self::isWholeUnit($unit) && $fraction !== '' && preg_match('/[1-9]/', $fraction)) {
            throw ValidationException::withMessages([
                $field => "Whole-count unit ({$unit->shortLabel()}) does not allow fractional quantities.",
            ]);
        }

        if (strlen($fraction) > 3) {
            throw ValidationException::withMessages([
                $field => 'Quantity may not have more than 3 decimal places.',
            ]);
        }

        $parts = explode('.', $value, 2);
        $wholePart = (int) $parts[0];
        $fracPart = isset($parts[1]) ? (int) str_pad($parts[1], 3, '0', STR_PAD_RIGHT) : 0;
        $milli = ($wholePart * self::SCALE) + $fracPart;

        if (! $allowZero && $milli <= 0) {
            throw ValidationException::withMessages([
                $field => 'Quantity must be greater than zero.',
            ]);
        }

        return $milli;
    }

    /**
     * Convert a persisted decimal(12,3) string or integer into exact integer milli-units.
     */
    public static function fromDb(string|int|null $raw): int
    {
        if ($raw === null) {
            return 0;
        }

        $value = trim((string) $raw);
        if ($value === '') {
            return 0;
        }

        $negative = str_starts_with($value, '-');
        if ($negative) {
            $value = substr($value, 1);
        }

        $parts = explode('.', $value, 2);
        $wholePart = (int) $parts[0];
        $fracStr = isset($parts[1]) ? substr(str_pad($parts[1], 3, '0', STR_PAD_RIGHT), 0, 3) : '000';
        $milli = ($wholePart * self::SCALE) + (int) $fracStr;

        return $negative ? -$milli : $milli;
    }

    /**
     * Format exact integer milli-units to decimal(12,3) string for database storage.
     */
    public static function toDbString(int $milli): string
    {
        $negative = $milli < 0;
        $abs = abs($milli);
        $whole = intdiv($abs, self::SCALE);
        $frac = str_pad((string) ($abs % self::SCALE), 3, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '')."{$whole}.{$frac}";
    }

    /**
     * Format exact integer milli-units cleanly for human display.
     */
    public static function formatDisplay(int $milli, ?UnitOfMeasure $unit = null): string
    {
        $negative = $milli < 0;
        $abs = abs($milli);
        $whole = intdiv($abs, self::SCALE);
        $frac = $abs % self::SCALE;

        if ($frac === 0 || ($unit !== null && self::isWholeUnit($unit))) {
            return ($negative ? '-' : '').(string) $whole;
        }

        $fracTrimmed = rtrim(str_pad((string) $frac, 3, '0', STR_PAD_LEFT), '0');

        return ($negative ? '-' : '')."{$whole}.{$fracTrimmed}";
    }
}
