<?php

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::routes(['middleware' => ['web', 'auth']]);

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/*
| Support chat channels. Staff and customer channels are separate on purpose:
| internal notes are only broadcast on staff channels, and customers can only
| join the channel of a ticket they own.
*/
Broadcast::channel('support.tickets.{ticketId}.staff', function (User $user, $ticketId) {
    $ticket = SupportTicket::query()->find((int) $ticketId);

    return $ticket !== null && $user->can('subscribeAsStaff', $ticket);
});

Broadcast::channel('support.tickets.{ticketId}.customer', function (User $user, $ticketId) {
    $ticket = SupportTicket::query()->find((int) $ticketId);

    return $ticket !== null && $user->can('subscribeAsCustomer', $ticket);
});

Broadcast::channel('support.staff', function (User $user) {
    return $user->can('support.view');
});

Broadcast::channel('support.customers.{customerProfileId}', function (User $user, $customerProfileId) {
    $profileId = $user->customerProfile?->id;

    return $profileId !== null && (int) $profileId === (int) $customerProfileId;
});
