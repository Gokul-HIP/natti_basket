<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LoginOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly string $purpose,
        public readonly int $expiryMinutes = 10,
    ) {}

    public function build(): self
    {
        $brandName = brand()->name();
        $subject = $this->purpose === 'password_reset'
            ? "Your {$brandName} password reset code"
            : "Your {$brandName} sign-in code";

        return $this->subject($subject)
            ->view('emails.login-otp', [
                'brandName' => $brandName,
                'code' => $this->code,
                'purpose' => $this->purpose,
                'expiryMinutes' => $this->expiryMinutes,
            ]);
    }
}
