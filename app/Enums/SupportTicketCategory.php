<?php

namespace App\Enums;

enum SupportTicketCategory: string
{
    case OrderIssue = 'order_issue';
    case Delivery = 'delivery';
    case PaymentRefund = 'payment_refund';
    case ProductQuality = 'product_quality';
    case Account = 'account';
    case Other = 'other';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::OrderIssue->value => 'Order Issue',
            self::Delivery->value => 'Delivery',
            self::PaymentRefund->value => 'Payment / Refund',
            self::ProductQuality->value => 'Product Quality',
            self::Account->value => 'Account',
            self::Other->value => 'Other',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
