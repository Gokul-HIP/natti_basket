<?php

namespace App\Services\Auth;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingValueStore;
use Illuminate\Validation\ValidationException;

class OtpSettings
{
    public const KEY_CHANNEL = 'auth.otp_channel';

    public const KEY_WHATSAPP_TEMPLATE_NAME = 'auth.whatsapp_template_name';

    public const KEY_WHATSAPP_TEMPLATE_LANGUAGE = 'auth.whatsapp_template_language';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_BOTH = 'both';

    public static function channel(): string
    {
        $val = mb_strtolower(trim((string) app(SettingValueStore::class)->get(self::KEY_CHANNEL)));

        return in_array($val, [self::CHANNEL_EMAIL, self::CHANNEL_WHATSAPP, self::CHANNEL_BOTH], true)
            ? $val
            : self::CHANNEL_EMAIL;
    }

    public static function whatsappTemplateName(): string
    {
        return trim((string) app(SettingValueStore::class)->get(self::KEY_WHATSAPP_TEMPLATE_NAME));
    }

    public static function whatsappTemplateLanguage(): string
    {
        $val = trim((string) app(SettingValueStore::class)->get(self::KEY_WHATSAPP_TEMPLATE_LANGUAGE));

        return $val !== '' ? $val : 'en';
    }

    public static function isEmailConfigured(): bool
    {
        return filled(config('mail.mailers.smtp.host') ?: env('MAIL_HOST'))
            && filled(config('mail.from.address') ?: env('MAIL_FROM_ADDRESS'));
    }

    public static function isWhatsappTemplateSet(): bool
    {
        return self::whatsappTemplateName() !== '';
    }

    /**
     * @param  array{otp_channel: string, whatsapp_template_name?: ?string, whatsapp_template_language?: ?string}  $data
     */
    public function update(User $actor, array $data): void
    {
        $channel = mb_strtolower(trim((string) ($data['otp_channel'] ?? self::CHANNEL_EMAIL)));
        if (! in_array($channel, [self::CHANNEL_EMAIL, self::CHANNEL_WHATSAPP, self::CHANNEL_BOTH], true)) {
            throw ValidationException::withMessages([
                'otp_channel' => 'Select Email, WhatsApp, or Both.',
            ]);
        }

        $templateName = trim((string) ($data['whatsapp_template_name'] ?? ''));
        $templateLang = trim((string) ($data['whatsapp_template_language'] ?? 'en')) ?: 'en';

        $values = [
            self::KEY_CHANNEL => $channel,
            self::KEY_WHATSAPP_TEMPLATE_NAME => $templateName,
            self::KEY_WHATSAPP_TEMPLATE_LANGUAGE => $templateLang,
        ];

        $store = app(SettingValueStore::class);
        foreach ($values as $key => $val) {
            SystemSetting::query()->updateOrCreate(['key' => $key], ['value' => $val]);
            $store->forget($key);
        }

        app(AuditLogger::class)->log(
            action: 'settings.otp_channel_updated',
            targetLabel: 'auth.otp_channel',
            newState: [
                'channel' => $channel,
                'whatsapp_template_set' => $templateName !== '',
                'whatsapp_template_language' => $templateLang,
            ],
        );
    }
}
