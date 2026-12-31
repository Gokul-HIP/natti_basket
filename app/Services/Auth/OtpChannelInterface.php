<?php

namespace App\Services\Auth;

use App\Models\User;

interface OtpChannelInterface
{
    public function name(): string;

    /**
     * Deliver a 6-digit OTP code synchronously to the user.
     * Implementations MUST never log or expose the code value.
     */
    public function send(User $user, string $code, string $purpose, int $expiryMinutes): bool;
}
