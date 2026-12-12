<?php

namespace App\Services\Auth;

use App\Models\LoginOtp;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginOtpService
{
    public const PURPOSE_LOGIN = 'login';

    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_SMS = 'sms';

    public function __construct(
        private readonly PasswordLoginService $passwordLoginService,
        private readonly MobileNumberNormalizer $mobileNormalizer,
    ) {}

    public function smsConfigured(): bool
    {
        return filled(config('services.sms.driver'))
            && filled(config('services.sms.key'));
    }

    /**
     * Issue an OTP without revealing whether the account exists.
     *
     * @return array{status: string, channel?: string, destination?: string}
     *
     * @throws ValidationException
     */
    public function request(string $identifier, string $purpose = self::PURPOSE_LOGIN): array
    {
        $identifier = trim($identifier);
        $channel = $this->resolveChannel($identifier);

        if ($channel === self::CHANNEL_SMS && ! $this->smsConfigured()) {
            throw ValidationException::withMessages([
                'identifier' => ['SMS delivery is not configured. Sign in with email OTP or password instead.'],
            ]);
        }

        $throttleKey = 'otp-request:'.$purpose.':'.sha1(mb_strtolower($identifier).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            throw ValidationException::withMessages([
                'identifier' => ['Too many OTP requests. Please wait a minute and try again.'],
            ]);
        }
        RateLimiter::hit($throttleKey, 60);

        $user = $this->passwordLoginService->findByIdentifier($identifier);

        // Uniform success response to avoid account enumeration.
        $generic = [
            'status' => 'sent',
            'channel' => $channel,
        ];

        if ($user === null) {
            return $generic;
        }

        try {
            $this->passwordLoginService->assertAccountMayAuthenticate($user);
        } catch (ValidationException) {
            return $generic;
        }

        if ($channel === self::CHANNEL_EMAIL && blank($user->email)) {
            return $generic;
        }

        $code = (string) random_int(100000, 999999);
        $destination = $channel === self::CHANNEL_EMAIL
            ? mb_strtolower((string) $user->email)
            : $this->mobileNormalizer->normalize((string) $user->mobile_number);

        DB::transaction(function () use ($user, $channel, $destination, $code, $purpose): void {
            LoginOtp::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            LoginOtp::query()->create([
                'user_id' => $user->id,
                'channel' => $channel,
                'destination_hash' => hash('sha256', $destination),
                'code_hash' => Hash::make($code),
                'purpose' => $purpose,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(10),
            ]);
        });

        if ($channel === self::CHANNEL_EMAIL) {
            $user->notify(new LoginOtpNotification($code, $purpose, 10));
        }

        // SMS path reserved until a provider is configured and tested.
        return [
            'status' => 'sent',
            'channel' => $channel,
            'destination' => $this->maskDestination($destination, $channel),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function verify(string $identifier, string $code, string $purpose = self::PURPOSE_LOGIN): User
    {
        $throttleKey = 'otp-verify:'.$purpose.':'.sha1(mb_strtolower(trim($identifier)).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'code' => ['Too many verification attempts. Please request a new code.'],
            ]);
        }
        RateLimiter::hit($throttleKey, 300);

        $user = $this->passwordLoginService->findByIdentifier($identifier);
        if ($user === null) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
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
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        if ($otp->attempts >= 5) {
            $otp->forceFill(['consumed_at' => now()])->save();
            throw ValidationException::withMessages([
                'code' => ['Too many verification attempts. Please request a new code.'],
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        $otp->forceFill(['consumed_at' => now()])->save();
        $this->passwordLoginService->assertAccountMayAuthenticate($user);

        return $user;
    }

    private function resolveChannel(string $identifier): string
    {
        return $this->mobileNormalizer->looksLikeEmail($identifier)
            ? self::CHANNEL_EMAIL
            : self::CHANNEL_SMS;
    }

    private function maskDestination(string $destination, string $channel): string
    {
        if ($channel === self::CHANNEL_EMAIL) {
            [$local, $domain] = array_pad(explode('@', $destination, 2), 2, '');

            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        $digits = preg_replace('/\D+/', '', $destination) ?? '';

        return '+** ******'.mb_substr($digits, -4);
    }
}
