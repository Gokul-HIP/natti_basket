<?php

namespace App\Support;

/**
 * Pure 12-hour <-> 24-hour ("HH:MM") time conversion helper for admin controls and display.
 */
final class Time12h
{
    public static function format(?string $hhmm): string
    {
        $parts = self::toParts($hhmm);
        if ($parts['hour'] === '' || $parts['minute'] === '' || $parts['meridiem'] === '') {
            return '';
        }

        return sprintf('%d:%s %s', (int) $parts['hour'], $parts['minute'], $parts['meridiem']);
    }

    /**
     * @return array{hour: string, minute: string, meridiem: string}
     */
    public static function toParts(?string $hhmm): array
    {
        $raw = substr(trim((string) ($hhmm ?? '')), 0, 5);
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw) !== 1) {
            return ['hour' => '', 'minute' => '', 'meridiem' => ''];
        }

        [$h24, $m] = explode(':', $raw);
        $hourInt = (int) $h24;
        $meridiem = $hourInt >= 12 ? 'PM' : 'AM';
        $hour12 = $hourInt % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        return [
            'hour' => (string) $hour12,
            'minute' => $m,
            'meridiem' => $meridiem,
        ];
    }

    /**
     * Convert 12-hour parts to 24-hour "HH:MM", or "" if blank/incomplete.
     */
    public static function fromParts(string|int|null $hour, string|int|null $minute, ?string $meridiem): string
    {
        $h = trim((string) ($hour ?? ''));
        $m = trim((string) ($minute ?? ''));
        $mer = strtoupper(trim((string) ($meridiem ?? '')));

        if ($h === '' || $m === '' || ! in_array($mer, ['AM', 'PM'], true)) {
            return '';
        }

        if (! is_numeric($h) || ! is_numeric($m)) {
            return '';
        }

        $hInt = (int) $h;
        $mInt = (int) $m;

        if ($hInt < 1 || $hInt > 12 || $mInt < 0 || $mInt > 59) {
            return '';
        }

        $h24 = $hInt % 12;
        if ($mer === 'PM') {
            $h24 += 12;
        }

        return sprintf('%02d:%02d', $h24, $mInt);
    }
}
