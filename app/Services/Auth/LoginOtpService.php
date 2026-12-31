<?php

namespace App\Services\Auth;

use App\Models\LoginOtp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginOtpService
{
    public const PURPOSE_LOGIN = 'login';

    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_SMS = 'sms';

    public const EXPIRY_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const RESEND_COOLDOWN_STEP_SECONDS = 120;

    public const MAX_SENDS_PER_HOUR_IP = 60;

    public static function cooldownForPriorSends(int $priorSends): int
    {
        return $priorSends <= 0
            ? self::RESEND_COOLDOWN_SECONDS
            : $priorSends * self::RESEND_COOLDOWN_STEP_SECONDS;
    }

    /**
     * Reset all progressive OTP & password-reset cooldowns/counters for a user
     * (called on login and logout so the next request starts fresh from 1 minute).
     */
    public static function clearCooldownForUser(?User $user): void
    {
        if ($user === null) {
            return;
        }

        $identifiers = array_filter([
            filled($user->email) ? mb_strtolower(trim((string) $user->email)) : null,
            filled($user->mobile_number) ? trim((string) $user->mobile_number) : null,
        ]);

        foreach ($identifiers as $id) {
            $hash = hash('sha256', $id);
            foreach ([self::PURPOSE_LOGIN, self::PURPOSE_PASSWORD_RESET] as $purpose) {
                RateLimiter::clear("otp-cooldown:{$purpose}:{$hash}");
                RateLimiter::clear("otp-send-count:{$purpose}:{$hash}");
            }
            RateLimiter::clear("reset-link-cooldown:{$hash}");
            RateLimiter::clear("reset-link-count:{$hash}");
        }

        // Also clear national 10-digit variant if user has a +91 mobile number.
        if (filled($user->mobile_number)) {
            $digits = preg_replace('/\D+/', '', (string) $user->mobile_number) ?? '';
            if (strlen($digits) >= 10) {
                $local = substr($digits, -10);
                $hash = hash('sha256', $local);
                foreach ([self::PURPOSE_LOGIN, self::PURPOSE_PASSWORD_RESET] as $purpose) {
                    RateLimiter::clear("otp-cooldown:{$purpose}:{$hash}");
                    RateLimiter::clear("otp-send-count:{$purpose}:{$hash}");
                }
                RateLimiter::clear("reset-link-cooldown:{$hash}");
                RateLimiter::clear("reset-link-count:{$hash}");
            }
        }
    }

    public const GENERIC_SENT_MESSAGE = "If an account exists, we've sent a code to its registered contact. It expires in 10 minutes.";

    public const GENERIC_INVALID_CODE_MESSAGE = 'Invalid or expired code';

    public function __construct(
        private readonly PasswordLoginService $passwordLoginService,
        private readonly MobileNumberNormalizer $mobileNormalizer,
        private readonly EmailOtpChannel $emailChannel,
        private readonly WhatsAppOtpChannel $whatsappChannel,
    ) {}

    public function smsConfigured(): bool
    {
        return filled(config('services.sms.driver'))
            && filled(config('services.sms.key'));
    }

    public function activeChannelSetting(): string
    {
        return OtpSettings::channel();
    }

    /**
     * Issue a 6-digit OTP without revealing whether the account exists.
     * Supports email OR 10-digit mobile identifier; chooses channel via OtpSettings
     * with automatic fallback from WhatsApp to registered email.
     *
     * @return array{status: string, channel: string, message: string, cooldown: int}
     *
     * @throws ValidationException
     */
    public function request(
        string $identifier,
        string $purpose = self::PURPOSE_LOGIN,
        ?string $preferredChannel = null,
    ): array {
        $identifier = trim($identifier);
        $normIdHash = hash('sha256', mb_strtolower($identifier));
        $ip = (string) (request()->ip() ?? 'cli');

        // Progressive resend cooldown: 1st send -> 1 min, 2nd -> 2 min, 3rd -> 4 min, 4th -> 6 min (+2 min per attempt).
        $cooldownKey = "otp-cooldown:{$purpose}:{$normIdHash}";
        $sendCountKey = "otp-send-count:{$purpose}:{$normIdHash}";
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $wait = RateLimiter::availableIn($cooldownKey);
            throw ValidationException::withMessages([
                'identifier' => ["Please wait {$wait} seconds before requesting another code."],
            ]);
        }

        // Generous per-IP abuse cap (60/hour).
        $ipHourKey = 'otp-send-ip:'.sha1($ip);
        if (RateLimiter::tooManyAttempts($ipHourKey, self::MAX_SENDS_PER_HOUR_IP)) {
            throw ValidationException::withMessages([
                'identifier' => ['Too many OTP requests from this network. Please try again later.'],
            ]);
        }

        $priorSends = (int) RateLimiter::attempts($sendCountKey);
        $cooldownSeconds = self::cooldownForPriorSends($priorSends);

        RateLimiter::hit($sendCountKey, 86400);
        RateLimiter::hit($cooldownKey, $cooldownSeconds);
        RateLimiter::hit($ipHourKey, 3600);

        $chosenChannel = $this->resolveChannel($identifier, $preferredChannel);

        $generic = [
            'status' => 'sent',
            'channel' => $chosenChannel,
            'message' => self::GENERIC_SENT_MESSAGE,
            'cooldown' => $cooldownSeconds,
        ];

        $user = $this->passwordLoginService->findByIdentifier($identifier);
        if ($user === null) {
            return $generic;
        }

        try {
            $this->passwordLoginService->assertAccountMayAuthenticate($user);
        } catch (ValidationException) {
            return $generic;
        }

        $code = (string) random_int(100000, 999999);
        $destination = $chosenChannel === self::CHANNEL_WHATSAPP && filled($user->mobile_number)
            ? $this->mobileNormalizer->normalize((string) $user->mobile_number)
            : mb_strtolower((string) ($user->email ?: $user->mobile_number));

        DB::transaction(function () use ($user, $chosenChannel, $destination, $code, $purpose): void {
            LoginOtp::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            LoginOtp::query()->create([
                'user_id' => $user->id,
                'channel' => $chosenChannel,
                'destination_hash' => hash('sha256', $destination),
                'code_hash' => Hash::make($code),
                'purpose' => $purpose,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
            ]);
        });

        $delivered = false;
        if ($chosenChannel === self::CHANNEL_WHATSAPP) {
            $delivered = $this->whatsappChannel->send($user, $code, $purpose, self::EXPIRY_MINUTES);
            if (! $delivered && filled($user->email)) {
                $delivered = $this->emailChannel->send($user, $code, $purpose, self::EXPIRY_MINUTES);
                if ($delivered) {
                    $chosenChannel = self::CHANNEL_EMAIL;
                }
            }
        } else {
            $delivered = $this->emailChannel->send($user, $code, $purpose, self::EXPIRY_MINUTES);
        }

        if (! $delivered) {
            Log::warning('OTP could not be delivered on any channel.', [
                'purpose' => $purpose,
                'identifier_hash' => $normIdHash,
                'preferred_channel' => $chosenChannel,
            ]);
        }

        return [
            'status' => 'sent',
            'channel' => $chosenChannel,
            'message' => self::GENERIC_SENT_MESSAGE,
            'cooldown' => $cooldownSeconds,
        ];
    }

    /**
     * @throws ValidationException
     */
    public function verify(string $identifier, string $code, string $purpose = self::PURPOSE_LOGIN): User
    {
        $throttleKey = 'otp-verify:'.$purpose.':'.sha1(mb_strtolower(trim($identifier)).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            throw ValidationException::withMessages([
                'code' => [self::GENERIC_INVALID_CODE_MESSAGE],
            ]);
        }
        RateLimiter::hit($throttleKey, 300);

        $user = $this->passwordLoginService->findByIdentifier($identifier);
        if ($user === null) {
            throw ValidationException::withMessages([
                'code' => [self::GENERIC_INVALID_CODE_MESSAGE],
            ]);
        }

        $otp = LoginOtp::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($otp === null || $otp->isExpired()) {
            throw ValidationException::withMessages([
                'code' => [self::GENERIC_INVALID_CODE_MESSAGE],
            ]);
        }

        if ($otp->attempts >= 5) {
            $otp->forceFill(['consumed_at' => now()])->save();
            throw ValidationException::withMessages([
                'code' => [self::GENERIC_INVALID_CODE_MESSAGE],
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $newAttempts = $otp->attempts + 1;
            $update = ['attempts' => $newAttempts];
            if ($newAttempts >= 5) {
                $update['consumed_at'] = now();
            }
            $otp->forceFill($update)->save();

            throw ValidationException::withMessages([
                'code' => [self::GENERIC_INVALID_CODE_MESSAGE],
            ]);
        }

        $otp->forceFill(['consumed_at' => now()])->save();
        $this->passwordLoginService->assertAccountMayAuthenticate($user);

        return $user;
    }

    public function resolveChannel(string $identifier, ?string $preferredChannel = null): string
    {
        $setting = OtpSettings::channel();

        if ($this->mobileNormalizer->looksLikeEmail($identifier)) {
            return self::CHANNEL_EMAIL;
        }

        if ($setting === OtpSettings::CHANNEL_WHATSAPP) {
            return OtpSettings::isWhatsappTemplateSet()
                ? self::CHANNEL_WHATSAPP
                : self::CHANNEL_EMAIL;
        }

        if ($setting === OtpSettings::CHANNEL_BOTH) {
            $pref = mb_strtolower(trim((string) ($preferredChannel ?? self::CHANNEL_WHATSAPP)));
            if ($pref === self::CHANNEL_EMAIL) {
                return self::CHANNEL_EMAIL;
            }

            return OtpSettings::isWhatsappTemplateSet()
                ? self::CHANNEL_WHATSAPP
                : self::CHANNEL_EMAIL;
        }

        return self::CHANNEL_EMAIL;
    }
}
