<?php

namespace App\Enums;

enum ContactChannel: string
{
    case Whatsapp = 'whatsapp';
    case Phone = 'phone';
    case Email = 'email';
    case Sms = 'sms';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $channel): string => $channel->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $channel) {
            $options[$channel->value] = $channel->label();
        }

        return $options;
    }

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Phone => 'Phone Call',
            self::Email => 'Email',
            self::Sms => 'SMS',
        };
    }
}
