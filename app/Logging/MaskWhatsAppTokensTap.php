<?php

namespace App\Logging;

use App\Services\WhatsAppLinkToken;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Ensures /m/{token} never lands in logs unmasked (first 6 characters followed by "...").
 */
class MaskWhatsAppTokensTap
{
    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(static function (LogRecord $record): LogRecord {
            $message = WhatsAppLinkToken::maskUrls($record->message);
            $context = self::maskArray($record->context);
            $extra = self::maskArray($record->extra);

            return $record->with(
                message: $message,
                context: $context,
                extra: $extra,
            );
        });
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function maskArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = WhatsAppLinkToken::maskUrls($value);
            } elseif (is_array($value)) {
                $data[$key] = self::maskArray($value);
            }
        }

        return $data;
    }
}
