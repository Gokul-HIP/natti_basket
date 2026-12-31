<?php

namespace App\Services\Auth;

use App\Mail\LoginOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailOtpChannel implements OtpChannelInterface
{
    public function name(): string
    {
        return OtpSettings::CHANNEL_EMAIL;
    }

    public function send(User $user, string $code, string $purpose, int $expiryMinutes): bool
    {
        if (blank($user->email)) {
            return false;
        }

        try {
            Mail::to((string) $user->email)->send(new LoginOtpMail($code, $purpose, $expiryMinutes));

            return true;
        } catch (Throwable $e) {
            Log::error('Email OTP delivery failed.', [
                'channel' => $this->name(),
                'purpose' => $purpose,
                'identifier_hash' => hash('sha256', mb_strtolower((string) $user->email)),
                'exception' => $e::class,
                'message' => mb_substr($e->getMessage(), 0, 200),
            ]);

            return false;
        }
    }
}
