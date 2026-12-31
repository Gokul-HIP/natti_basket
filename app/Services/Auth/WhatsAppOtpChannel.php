<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\WhatsJetClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppOtpChannel implements OtpChannelInterface
{
    public function __construct(
        private readonly WhatsJetClient $whatsJet,
        private readonly MobileNumberNormalizer $mobileNormalizer,
    ) {}

    public function name(): string
    {
        return OtpSettings::CHANNEL_WHATSAPP;
    }

    public function send(User $user, string $code, string $purpose, int $expiryMinutes): bool
    {
        $templateName = OtpSettings::whatsappTemplateName();
        if ($templateName === '' || blank($user->mobile_number)) {
            return false;
        }

        $digits = $this->mobileNormalizer->toWhatsappDigits((string) $user->mobile_number);
        if ($digits === null) {
            return false;
        }

        try {
            $outcome = $this->whatsJet->sendOtpTemplate(
                $digits,
                $templateName,
                OtpSettings::whatsappTemplateLanguage(),
                $code,
            );

            return $outcome === WhatsJetClient::OUTCOME_SENT;
        } catch (Throwable $e) {
            Log::error('WhatsApp OTP delivery failed.', [
                'channel' => $this->name(),
                'purpose' => $purpose,
                'identifier_hash' => hash('sha256', $digits),
                'exception' => $e::class,
                'message' => mb_substr($e->getMessage(), 0, 200),
            ]);

            return false;
        }
    }
}
