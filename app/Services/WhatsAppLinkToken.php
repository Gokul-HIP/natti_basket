<?php

namespace App\Services;

use App\Services\Auth\MobileNumberNormalizer;
use InvalidArgumentException;
use RuntimeException;

/**
 * Stateless, authenticated WhatsApp order link tokens using libsodium XChaCha20-Poly1305.
 *
 * Payload format (21 bytes binary):
 *   - bytes 0..12: canonical phone (+91XXXXXXXXXX, 13 ASCII bytes)
 *   - bytes 13..20: unsigned 64-bit big-endian UTC expiry timestamp (unix seconds)
 *
 * Token encoding: base64url(24-byte random nonce . ciphertext+16-byte tag), no padding.
 */
class WhatsAppLinkToken
{
    private const PAYLOAD_LENGTH = 21;

    private const PHONE_LENGTH = 13;

    private const MAX_TOKEN_LENGTH = 128;

    public function __construct(
        private readonly MobileNumberNormalizer $mobileNormalizer,
    ) {}

    /**
     * Issue a new stateless token for a phone number using config('whatsapp.link_ttl_minutes').
     */
    public function issue(string $phone, ?int $ttlMinutes = null): string
    {
        $key = $this->key();
        $canonical = $this->mobileNormalizer->canonical($phone);

        if ($canonical === null || strlen($canonical) !== self::PHONE_LENGTH) {
            throw new InvalidArgumentException('Cannot issue a WhatsApp link token for an invalid phone number.');
        }

        $minutes = $ttlMinutes ?? (int) config('whatsapp.link_ttl_minutes', 120);
        if ($minutes < 1) {
            throw new InvalidArgumentException('WhatsApp link TTL must be at least 1 minute.');
        }

        $expiresAt = now()->getTimestamp() + ($minutes * 60);
        $plaintext = $canonical.pack('J', $expiresAt);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, '', $nonce, $key);

        return rtrim(strtr(base64_encode($nonce.$ciphertext), '+/', '-_'), '=');
    }

    /**
     * Verify a token and return the canonical phone (+91XXXXXXXXXX), or null for any
     * invalid, tampered, truncated, expired, or wrong-key token.
     *
     * A missing or malformed WHATSAPP_LINK_KEY always throws loudly.
     */
    public function verify(string $token): ?string
    {
        $key = $this->key();

        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            return null;
        }

        $decoded = base64_decode(strtr($token, '-_', '+/'), true);
        if ($decoded === false || rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') !== $token) {
            return null;
        }

        $nonceLength = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $minLength = $nonceLength + self::PAYLOAD_LENGTH + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES;
        if (strlen($decoded) !== $minLength) {
            return null;
        }

        $nonce = substr($decoded, 0, $nonceLength);
        $ciphertext = substr($decoded, $nonceLength);

        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, '', $nonce, $key);
        if ($plaintext === false || strlen($plaintext) !== self::PAYLOAD_LENGTH) {
            return null;
        }

        $phone = substr($plaintext, 0, self::PHONE_LENGTH);
        $unpacked = unpack('Jexpires_at', substr($plaintext, self::PHONE_LENGTH, 8));

        if (! is_array($unpacked) || ! isset($unpacked['expires_at'])) {
            return null;
        }

        $expiresAt = (int) $unpacked['expires_at'];
        if ($expiresAt <= now()->getTimestamp()) {
            return null;
        }

        return $this->mobileNormalizer->canonical($phone);
    }

    /**
     * Mask a token for logs and error context (first 6 characters followed by "...").
     */
    public static function mask(string $token): string
    {
        if ($token === '') {
            return '';
        }

        return substr($token, 0, 6).'...';
    }

    /**
     * Replace any /m/{token} segment inside a URL or log string with /m/{first6}...
     */
    public static function maskUrls(string $value): string
    {
        return (string) preg_replace_callback(
            '#/m/([A-Za-z0-9_-]{7,})#',
            static fn (array $matches): string => '/m/'.self::mask($matches[1]),
            $value,
        );
    }

    /**
     * Decode and validate config('whatsapp.link_key'). Never falls back to APP_KEY.
     */
    private function key(): string
    {
        $configured = config('whatsapp.link_key');

        if (! is_string($configured) || trim($configured) === '') {
            throw new RuntimeException('WHATSAPP_LINK_KEY is not configured. Generate one with: php artisan whatsapp:make-link-key');
        }

        $raw = base64_decode(trim($configured), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new RuntimeException('WHATSAPP_LINK_KEY must be base64-encoded 32 random bytes. Generate one with: php artisan whatsapp:make-link-key');
        }

        return $raw;
    }
}
