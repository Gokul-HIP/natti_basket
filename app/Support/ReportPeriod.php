<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

final readonly class ReportPeriod
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const MAX_CUSTOM_DAYS = 366;

    public const PRESET_TODAY = 'today';

    public const PRESET_YESTERDAY = 'yesterday';

    public const PRESET_LAST_7_DAYS = '7d';

    public const PRESET_LAST_30_DAYS = '30d';

    public const PRESET_THIS_MONTH = 'month';

    public const PRESET_PREVIOUS_MONTH = 'previous_month';

    public const PRESET_CURRENT_FY = 'current_fy';

    public const PRESET_PREVIOUS_FY = 'previous_fy';

    public const PRESET_CUSTOM = 'custom';

    public function __construct(
        public string $preset,
        public Carbon $start,
        public Carbon $end,
        public string $label,
    ) {}

    public static function fromPreset(
        string $preset,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?Carbon $now = null,
    ): self {
        $anchor = ($now ? $now->copy() : Carbon::now(self::TIMEZONE))->timezone(self::TIMEZONE);

        return match ($preset) {
            self::PRESET_TODAY => new self(
                preset: self::PRESET_TODAY,
                start: $anchor->copy()->startOfDay(),
                end: $anchor->copy()->addDay()->startOfDay(),
                label: 'Today ('.$anchor->format('d M').')',
            ),
            self::PRESET_YESTERDAY => (static function () use ($anchor): self {
                $yesterday = $anchor->copy()->subDay();

                return new self(
                    preset: self::PRESET_YESTERDAY,
                    start: $yesterday->copy()->startOfDay(),
                    end: $anchor->copy()->startOfDay(),
                    label: 'Yesterday ('.$yesterday->format('d M').')',
                );
            })(),
            self::PRESET_LAST_7_DAYS, 'last_7_days' => new self(
                preset: self::PRESET_LAST_7_DAYS,
                start: $anchor->copy()->subDays(6)->startOfDay(),
                end: $anchor->copy()->addDay()->startOfDay(),
                label: 'Last 7 Days',
            ),
            self::PRESET_LAST_30_DAYS, 'last_30_days' => new self(
                preset: self::PRESET_LAST_30_DAYS,
                start: $anchor->copy()->subDays(29)->startOfDay(),
                end: $anchor->copy()->addDay()->startOfDay(),
                label: 'Last 30 Days',
            ),
            self::PRESET_THIS_MONTH, 'this_month' => new self(
                preset: self::PRESET_THIS_MONTH,
                start: $anchor->copy()->startOfMonth(),
                end: $anchor->copy()->startOfMonth()->addMonthNoOverflow(),
                label: 'This Month ('.$anchor->format('M Y').')',
            ),
            self::PRESET_PREVIOUS_MONTH => (static function () use ($anchor): self {
                $prev = $anchor->copy()->startOfMonth()->subMonthNoOverflow();

                return new self(
                    preset: self::PRESET_PREVIOUS_MONTH,
                    start: $prev->copy()->startOfMonth(),
                    end: $anchor->copy()->startOfMonth(),
                    label: 'Previous Month ('.$prev->format('M Y').')',
                );
            })(),
            self::PRESET_CURRENT_FY => self::financialYear(self::financialYearKey($anchor), $anchor),
            self::PRESET_PREVIOUS_FY => self::financialYear(self::financialYearKey($anchor->copy()->subYear()), $anchor),
            self::PRESET_CUSTOM => self::custom($fromDate, $toDate),
            default => throw new InvalidArgumentException("Unsupported reporting period preset: {$preset}"),
        };
    }

    public static function custom(?string $fromDate, ?string $toDate): self
    {
        if (! is_string($fromDate) || trim($fromDate) === '' || ! is_string($toDate) || trim($toDate) === '') {
            throw new InvalidArgumentException('Custom reporting period requires both start and end dates.');
        }

        $fromTrim = trim($fromDate);
        $toTrim = trim($toDate);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromTrim) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $toTrim)) {
            throw new InvalidArgumentException('Custom reporting dates must use YYYY-MM-DD format.');
        }

        try {
            $start = Carbon::createFromFormat('!Y-m-d', $fromTrim, self::TIMEZONE);
            $end = Carbon::createFromFormat('!Y-m-d', $toTrim, self::TIMEZONE);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Custom reporting dates are invalid.', 0, $e);
        }

        if ($start === false || $end === false || $start->format('Y-m-d') !== $fromTrim || $end->format('Y-m-d') !== $toTrim) {
            throw new InvalidArgumentException('Custom reporting dates are invalid calendar dates.');
        }

        $start = $start->startOfDay();
        $endInclusive = $end->startOfDay();

        if ($start->gt($endInclusive)) {
            throw new InvalidArgumentException('Custom reporting start date must be on or before end date.');
        }

        $end = $endInclusive->copy()->addDay()->startOfDay();
        $days = (int) $start->diffInDays($end);
        if ($days > self::MAX_CUSTOM_DAYS) {
            throw new InvalidArgumentException('Custom reporting range cannot exceed '.self::MAX_CUSTOM_DAYS.' days.');
        }

        return new self(
            preset: self::PRESET_CUSTOM,
            start: $start,
            end: $end,
            label: $start->format('d M Y').' – '.$endInclusive->format('d M Y'),
        );
    }

    public static function financialYear(string $financialYear, ?Carbon $now = null): self
    {
        $anchor = ($now ? $now->copy() : Carbon::now(self::TIMEZONE))->timezone(self::TIMEZONE);

        if (! preg_match('/^(\d{4})-(\d{2})$/', $financialYear, $matches)) {
            $financialYear = self::financialYearKey($anchor);
            preg_match('/^(\d{4})-(\d{2})$/', $financialYear, $matches);
        }

        $startYear = (int) $matches[1];
        $start = Carbon::create($startYear, 4, 1, 0, 0, 0, self::TIMEZONE)->startOfDay();
        $end = Carbon::create($startYear + 1, 4, 1, 0, 0, 0, self::TIMEZONE)->startOfDay();

        return new self(
            preset: $financialYear === self::financialYearKey($anchor) ? self::PRESET_CURRENT_FY : self::PRESET_PREVIOUS_FY,
            start: $start,
            end: $end,
            label: 'FY '.$financialYear,
        );
    }

    public static function financialYearKey(Carbon $date): string
    {
        $ist = $date->copy()->timezone(self::TIMEZONE);
        $startYear = $ist->month >= 4 ? $ist->year : $ist->year - 1;
        $endYearShort = substr((string) ($startYear + 1), -2);

        return $startYear.'-'.$endYearShort;
    }

    /**
     * @return array<string, string>
     */
    public static function financialYearOptions(?Carbon $now = null): array
    {
        $anchor = ($now ? $now->copy() : Carbon::now(self::TIMEZONE))->timezone(self::TIMEZONE);
        $currentKey = self::financialYearKey($anchor);
        $previousKey = self::financialYearKey($anchor->copy()->subYear());

        return [
            $currentKey => 'FY '.$currentKey,
            $previousKey => 'FY '.$previousKey,
        ];
    }

    public function daysCount(): int
    {
        return (int) $this->start->copy()->startOfDay()->diffInDays($this->end->copy()->startOfDay());
    }
}
