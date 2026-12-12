<?php

namespace App\Services\Auth;

class MobileNumberNormalizer
{
    /**
     * Normalize Indian mobile input to +91XXXXXXXXXX when possible.
     */
    public function normalize(string $raw): string
    {
        $trimmed = trim($raw);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (str_starts_with($digits, '91') && strlen($digits) === 12) {
            return '+'.$digits;
        }

        if (strlen($digits) === 10) {
            return '+91'.$digits;
        }

        if (str_starts_with($trimmed, '+') && strlen($digits) >= 10) {
            return '+'.$digits;
        }

        return $trimmed;
    }

    public function isValidIndianMobile(string $raw): bool
    {
        return (bool) preg_match('/^\+91[6-9]\d{9}$/', $this->normalize($raw));
    }

    public function looksLikeEmail(string $raw): bool
    {
        return str_contains(trim($raw), '@');
    }
}
