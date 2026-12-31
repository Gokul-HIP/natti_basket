<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outbound WhatsApp messages through the WhatsJet vendor API.
 *
 * WhatsJet answers HTTP 200 with result "failed" on errors, so only
 * result === "success" counts as a delivered request.
 */
class WhatsJetClient
{
    public const OUTCOME_SENT = 'sent';

    public const OUTCOME_REJECTED = 'rejected';

    public const OUTCOME_UNREACHABLE = 'unreachable';

    /**
     * Send an interactive call-to-action URL button message.
     */
    public function sendCtaUrlMessage(
        string $phone,
        string $bodyText,
        string $buttonText,
        string $url,
        ?string $headerText = null,
        ?string $footerText = null,
    ): bool {
        $payload = array_filter([
            'phone_number' => $phone,
            'interactive_type' => 'cta_url',
            'header_text' => $headerText,
            'body_text' => $bodyText,
            'footer_text' => $footerText,
            'cta_url' => [
                'display_text' => $buttonText,
                'url' => $url,
            ],
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return $this->post('contact/send-interactive-message', $payload, 'cta_url');
    }

    /**
     * Send a plain text message.
     */
    public function sendText(string $phone, string $text): bool
    {
        return $this->sendTextWithOutcome($phone, $text) === self::OUTCOME_SENT;
    }

    /**
     * Send a plain text (24h session) message and say what happened: OUTCOME_SENT, OUTCOME_REJECTED
     * (WhatsJet answered "failed" or refused the request: retrying will not help) or OUTCOME_UNREACHABLE
     * (not configured, network error or 5xx: worth retrying later).
     */
    public function sendTextWithOutcome(string $phone, string $text): string
    {
        return $this->deliver('contact/send-message', [
            'phone_number' => $phone,
            'message_body' => $text,
        ], 'text');
    }

    /**
     * Send an approved WhatsApp Authentication / OTP template message.
     * Works even outside the 24h customer-service window. Never logs parameter values (codes).
     */
    public function sendOtpTemplate(
        string $phone,
        string $templateName,
        string $language,
        string $code,
    ): string {
        return $this->deliver('contact/send-template-message', [
            'phone_number' => $phone,
            'template_name' => $templateName,
            'template_language' => $language,
            'field_1' => $code,
            'button_0' => $code,
        ], 'otp_template');
    }

    public function isConfigured(): bool
    {
        return (string) config('whatsjet.vendor_uid') !== ''
            && (string) config('whatsjet.token') !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $path, array $payload, string $messageType): bool
    {
        return $this->deliver($path, $payload, $messageType) === self::OUTCOME_SENT;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliver(string $path, array $payload, string $messageType): string
    {
        if (! $this->isConfigured()) {
            Log::warning('WhatsJet message skipped: client is not configured.', [
                'message_type' => $messageType,
            ]);

            return self::OUTCOME_UNREACHABLE;
        }

        $endpoint = sprintf(
            '%s/%s/%s',
            rtrim((string) config('whatsjet.base_url'), '/'),
            rawurlencode((string) config('whatsjet.vendor_uid')),
            $path,
        );

        try {
            $response = $this->http()->post($endpoint, $payload);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('WhatsJet request could not be completed.', [
                'message_type' => $messageType,
                'phone' => $this->maskPhone((string) ($payload['phone_number'] ?? '')),
                'error' => class_basename($exception),
            ]);

            return self::OUTCOME_UNREACHABLE;
        }

        $result = $response->json('result');

        if ($response->successful() && $result === 'success') {
            return self::OUTCOME_SENT;
        }

        Log::warning('WhatsJet rejected the message.', [
            'message_type' => $messageType,
            'phone' => $this->maskPhone((string) ($payload['phone_number'] ?? '')),
            'http_status' => $response->status(),
            'result' => is_scalar($result) ? (string) $result : null,
            'message' => is_scalar($response->json('message')) ? mb_substr((string) $response->json('message'), 0, 200) : null,
        ]);

        return $response->serverError() ? self::OUTCOME_UNREACHABLE : self::OUTCOME_REJECTED;
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) config('whatsjet.token'))
            ->connectTimeout(3)
            ->timeout((int) config('whatsjet.timeout_seconds', 10))
            ->acceptJson()
            ->asJson();
    }

    private function maskPhone(string $phone): string
    {
        return strlen($phone) > 4 ? str_repeat('*', strlen($phone) - 4).substr($phone, -4) : $phone;
    }
}
