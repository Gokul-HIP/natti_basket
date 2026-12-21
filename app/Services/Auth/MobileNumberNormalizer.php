<?php

namespace App\Services\Auth;

/**
 * The single place that knows how an Indian mobile number is written.
 *
 * Canonical storage format everywhere: +91XXXXXXXXXX (E.164). Accepted input: 10 digits, 91XXXXXXXXXX,
 * +91XXXXXXXXXX, with spaces, dashes or brackets and an optional leading 0.
 */
class MobileNumberNormalizer
{
    public const INVALID_MESSAGE = 'Enter a valid 10-digit Indian mobile number (for example 98765 43210).';

    public const ALREADY_REGISTERED_MESSAGE = 'This mobile number is already registered. Please log in.';

    /**
     * Strict canonical form (+91XXXXXXXXXX) or null when the input is not a valid Indian mobile number.
     */
    public function canonical(?string $raw): ?string
    {
        $national = $this->nationalNumber($raw);

        return $national === null ? null : '+91'.$national;
    }

    /**
     * The 10-digit national number of a valid Indian mobile, or null.
     */
    public function nationalNumber(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $raw)) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 13 && str_starts_with($digits, '091')) {
            $digits = substr($digits, 3);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * Canonical form when valid, otherwise the trimmed input unchanged. Used by writers that have
     * already validated (or by legacy callers that must not lose data); validators use canonical().
     */
    public function normalize(string $raw): string
    {
        $trimmed = trim($raw);
        $canonical = $this->canonical($trimmed);

        if ($canonical !== null) {
            return $canonical;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (str_starts_with($trimmed, '+') && strlen($digits) >= 10) {
            return '+'.$digits;
        }

        return $trimmed;
    }

    /**
     * LIKE pattern for admin search boxes: a pasted full number in any format ("+91 63819 87483",
     * "063819 87483") becomes %6381987483%, which matches canonical and legacy stored rows alike.
     * Null when the term is not a full valid number (partial digits already match with a plain LIKE).
     */
    public function searchPattern(string $term): ?string
    {
        $national = $this->nationalNumber($term);

        return $national === null ? null : '%'.$national.'%';
    }

    /**
     * The value to persist for a mobile column: canonical when valid, null/blank left as they are, and
     * anything else kept trimmed (validation, not storage, is responsible for rejecting it).
     * Model mutators call this so no write path can forget to normalize.
     */
    public function forStorage(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? '' : $this->normalize($string);
    }

    /**
     * Digits-only Indian mobile with country code (91XXXXXXXXXX), as WhatsApp uses it.
     */
    public function toWhatsappDigits(string $raw): ?string
    {
        $national = $this->nationalNumber($raw);

        return $national === null ? null : '91'.$national;
    }

    /**
     * Every stored form an Indian mobile may have in a legacy row: +91XXXXXXXXXX, 91XXXXXXXXXX, XXXXXXXXXX.
     *
     * @return list<string>
     */
    public function storedVariants(string $whatsappDigits): array
    {
        $local = substr($whatsappDigits, 2);

        return ['+'.$whatsappDigits, $whatsappDigits, $local];
    }

    /**
     * Every form a row for this number may be stored in (canonical first), or [] when the input is not a
     * valid Indian mobile number. Lookups match against all of them until legacy rows are cleaned up.
     *
     * @return list<string>
     */
    public function lookupVariants(?string $raw): array
    {
        $national = $this->nationalNumber($raw);

        return $national === null ? [] : $this->storedVariants('91'.$national);
    }

    public function isValidIndianMobile(string $raw): bool
    {
        return $this->canonical($raw) !== null;
    }

    public function looksLikeEmail(string $raw): bool
    {
        return str_contains(trim($raw), '@');
    }
}
