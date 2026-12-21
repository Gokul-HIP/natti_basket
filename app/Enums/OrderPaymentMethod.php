<?php

namespace App\Enums;

enum OrderPaymentMethod: string
{
    case Upi = 'upi';
    case Card = 'card';
    case Netbanking = 'netbanking';
    case Wallet = 'wallet';
    case Online = 'online';

    /**
     * Methods a shopper or admin can pick in a form. Wallet and Online are only ever recorded from
     * what the gateway reports, so they are deliberately not selectable.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Upi->value => 'UPI',
            self::Card->value => 'Card',
            self::Netbanking->value => 'Netbanking',
        ];
    }

    /**
     * Every method the system can display, including the gateway-reported ones.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            ...self::options(),
            self::Wallet->value => 'Wallet',
            self::Online->value => 'Online payment',
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value] ?? $this->value;
    }

    /**
     * Map the `method` field of a verified Razorpay payment entity. Anything else (emi, paylater,
     * bank_transfer, missing or unknown) is recorded as Online.
     */
    public static function fromRazorpay(mixed $razorpayMethod): self
    {
        if (! is_string($razorpayMethod)) {
            return self::Online;
        }

        return match (strtolower(trim($razorpayMethod))) {
            'upi' => self::Upi,
            'card' => self::Card,
            'netbanking' => self::Netbanking,
            'wallet' => self::Wallet,
            default => self::Online,
        };
    }
}
