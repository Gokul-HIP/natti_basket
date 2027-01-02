<?php

namespace App\Enums;

enum AdminNotificationType: string
{
    case OrderPlaced = 'order.placed';
    case PaymentCaptured = 'payment.captured';
    case PaymentFailed = 'payment.failed';
    case PaymentAmountMismatch = 'payment.amount_mismatch';
    case RefundReservationFailure = 'refund.reservation_failure';
    case RefundUncertain = 'refund.uncertain';
    case OrderCancelled = 'order.cancelled';
    case DeliveryFailed = 'delivery.failed';
    case AgronomistDecisionSubmitted = 'agronomist.decision_submitted';
    case StoreOrderAssigned = 'store.order_assigned';
    case DeliveryAssigned = 'delivery.assigned';
    case DeliveryOutForDelivery = 'delivery.out_for_delivery';
    case DeliveryReattempt = 'delivery.reattempt';
    case DeliveryReturnToStore = 'delivery.return_to_store';
    case TicketCreated = 'ticket.created';
    case TicketCustomerReplied = 'ticket.customer_replied';
    case TicketAssigned = 'ticket.assigned';
    case SubscriptionActivated = 'subscription.activated';
    case SubscriptionNeedsStore = 'subscription.needs_store';
    case SubscriptionVacationAdded = 'subscription.vacation_added';
    case SubscriptionVacationCancelled = 'subscription.vacation_cancelled';
    case SubscriptionPackOrdersCreated = 'subscription.pack_orders_created';
    case SubscriptionWaitingForStock = 'subscription.waiting_for_stock';
    case SubscriptionDeliveryMissedStock = 'subscription.delivery_missed_stock';
    case SubscriptionSlotChanged = 'subscription.slot_changed';
    case SubscriptionOrdersMissing = 'subscription.orders_missing';
    case SubscriptionOrdersRunSummary = 'subscription.orders_run_summary';

    public function label(): string
    {
        return match ($this) {
            self::OrderPlaced => 'New Order Placed',
            self::PaymentCaptured => 'Payment Captured',
            self::PaymentFailed => 'Payment Failed',
            self::PaymentAmountMismatch => 'Payment Amount Mismatch',
            self::RefundReservationFailure => 'Reservation Failure Refund',
            self::RefundUncertain => 'Uncertain Refund Status',
            self::OrderCancelled => 'Order Cancelled',
            self::DeliveryFailed => 'Delivery Failed',
            self::AgronomistDecisionSubmitted => 'Agronomist Decision Submitted',
            self::StoreOrderAssigned => 'Order Assigned to Local Store',
            self::DeliveryAssigned => 'Delivery Assigned',
            self::DeliveryOutForDelivery => 'Out for Delivery',
            self::DeliveryReattempt => 'Delivery Reattempt',
            self::DeliveryReturnToStore => 'Return to Store',
            self::TicketCreated => 'Support Ticket Created',
            self::TicketCustomerReplied => 'Customer Replied to Ticket',
            self::TicketAssigned => 'Support Ticket Assigned',
            self::SubscriptionActivated => 'New Subscription Activated',
            self::SubscriptionNeedsStore => 'Subscription Needs a Store',
            self::SubscriptionVacationAdded => 'Subscription Vacation Added',
            self::SubscriptionVacationCancelled => 'Subscription Vacation Cancelled',
            self::SubscriptionPackOrdersCreated => 'Daily Pack Orders Created',
            self::SubscriptionWaitingForStock => 'Subscription Orders Waiting for Stock',
            self::SubscriptionDeliveryMissedStock => 'Subscription Delivery Missed (Stock)',
            self::SubscriptionSlotChanged => 'Subscription Slot Changed',
            self::SubscriptionOrdersMissing => 'Subscription orders missing',
            self::SubscriptionOrdersRunSummary => 'Subscription orders created',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OrderPlaced => 'A new storefront order has been placed. This notification is for operational order visibility and is not a store or delivery assignment notification.',
            self::PaymentCaptured => 'A Razorpay or sandbox capture was verified for an order.',
            self::PaymentFailed => 'A payment attempt failed at the provider.',
            self::PaymentAmountMismatch => 'Captured amount did not match the order payable.',
            self::RefundReservationFailure => 'Automatic refund requested after post-payment inventory reservation failure.',
            self::RefundUncertain => 'Gateway refund status is uncertain and needs reconciliation.',
            self::OrderCancelled => 'An order was cancelled by staff.',
            self::DeliveryFailed => 'A delivery attempt was marked failed.',
            self::AgronomistDecisionSubmitted => 'An agronomist submitted a verification decision for admin review.',
            self::StoreOrderAssigned => 'Sent only to the manager/users of the specific local store assigned to this order. Other stores do not receive this notification.',
            self::DeliveryAssigned => 'Sent only to the delivery partner specifically assigned to this order. Other delivery partners do not receive this notification.',
            self::DeliveryOutForDelivery => 'Sent only to the assigned delivery partner when an order is dispatched and out for delivery.',
            self::DeliveryReattempt => 'Sent only to the assigned delivery partner when a failed delivery is put back out for reattempt.',
            self::DeliveryReturnToStore => 'Sent only to the assigned delivery partner when a failed delivery is marked for return to store.',
            self::TicketCreated => 'A customer opened a new support ticket.',
            self::TicketCustomerReplied => 'A customer replied on a support ticket. Targets the assignee when set; otherwise Support Staff and Admin roles.',
            self::TicketAssigned => 'Sent only to the staff member assigned to the ticket.',
            self::SubscriptionActivated => 'A customer paid for and activated a daily subscription.',
            self::SubscriptionNeedsStore => 'An activated subscription could not be auto-assigned to any covering local store.',
            self::SubscriptionVacationAdded => 'A customer scheduled a vacation pause on their subscription.',
            self::SubscriptionVacationCancelled => 'A customer cancelled a scheduled vacation pause.',
            self::SubscriptionPackOrdersCreated => 'A daily subscription pack order generation run finished.',
            self::SubscriptionWaitingForStock => 'One or more subscription orders are waiting for stock.',
            self::SubscriptionDeliveryMissedStock => 'A past-date subscription delivery was missed due to out of stock.',
            self::SubscriptionSlotChanged => 'A customer or admin changed a subscription delivery time slot.',
            self::SubscriptionOrdersMissing => 'One or more due or overdue subscription deliveries have no order or failed generation.',
            self::SubscriptionOrdersRunSummary => 'Summary of daily subscription orders created or failed in an automatic run.',
        };
    }

    public function usesAssignmentRecipients(): bool
    {
        return match ($this) {
            self::StoreOrderAssigned, self::DeliveryAssigned, self::DeliveryOutForDelivery, self::DeliveryReattempt, self::DeliveryReturnToStore, self::TicketAssigned => true,
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    public function defaultChannels(): array
    {
        return match ($this) {
            self::PaymentFailed,
            self::PaymentAmountMismatch,
            self::RefundReservationFailure,
            self::RefundUncertain,
            self::AgronomistDecisionSubmitted,
            self::TicketCreated,
            self::TicketCustomerReplied => ['database', 'mail'],
            default => ['database'],
        };
    }

    /**
     * Role defaults for non-assignment types. Assignment types ignore role fan-out.
     *
     * @return list<AdminRole>
     */
    public function defaultRecipientRoles(): array
    {
        return match ($this) {
            self::OrderPlaced => [AdminRole::OrderManager, AdminRole::Admin],
            self::PaymentCaptured => [AdminRole::OrderManager],
            self::PaymentFailed => [AdminRole::AccountsStaff, AdminRole::OrderManager],
            self::PaymentAmountMismatch => [AdminRole::AccountsStaff],
            self::RefundReservationFailure => [AdminRole::AccountsStaff, AdminRole::OrderManager, AdminRole::LocalStoreManager],
            self::RefundUncertain => [AdminRole::AccountsStaff, AdminRole::Admin],
            self::OrderCancelled => [AdminRole::OrderManager, AdminRole::AccountsStaff],
            self::DeliveryFailed => [AdminRole::DeliveryManager, AdminRole::OrderManager, AdminRole::SupportStaff],
            self::AgronomistDecisionSubmitted => [AdminRole::Admin],
            self::StoreOrderAssigned => [AdminRole::LocalStoreManager],
            self::DeliveryAssigned => [AdminRole::DeliveryPartner],
            self::DeliveryOutForDelivery => [AdminRole::DeliveryPartner],
            self::DeliveryReattempt => [AdminRole::DeliveryPartner],
            self::DeliveryReturnToStore => [AdminRole::DeliveryPartner],
            self::TicketCreated => [AdminRole::SupportStaff, AdminRole::Admin],
            self::TicketCustomerReplied => [AdminRole::SupportStaff, AdminRole::Admin],
            self::TicketAssigned => [AdminRole::SupportStaff],
            self::SubscriptionActivated => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionNeedsStore => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionVacationAdded => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionVacationCancelled => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionPackOrdersCreated => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionWaitingForStock => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionDeliveryMissedStock => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionSlotChanged => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionOrdersMissing => [AdminRole::OrderManager, AdminRole::Admin],
            self::SubscriptionOrdersRunSummary => [AdminRole::OrderManager, AdminRole::Admin],
        };
    }
}
