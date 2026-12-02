<?php

namespace App\Enums;

enum RegistrationSource: string
{
    case Website = 'website';
    case Admin = 'admin';
    case Whatsapp = 'whatsapp';
    case Phone = 'phone';
    case Api = 'api';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $source): string => $source->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $source) {
            $options[$source->value] = $source->label();
        }

        return $options;
    }

    public function label(): string
    {
        return match ($this) {
            self::Website => 'Website',
            self::Admin => 'Admin Created',
            self::Whatsapp => 'WhatsApp',
            self::Phone => 'Phone Desk',
            self::Api => 'API / Integration',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Website => 'language',
            self::Admin => 'admin_panel_settings',
            self::Whatsapp => 'chat',
            self::Phone => 'call',
            self::Api => 'api',
        };
    }
}
