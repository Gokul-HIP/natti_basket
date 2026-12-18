<?php

namespace App\Policies;

use App\Models\SupportTicket;
use App\Models\User;

class SupportTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('support.view') || $user->customerProfile !== null;
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        if ($this->owns($user, $ticket)) {
            return true;
        }

        return $user->can('support.view');
    }

    public function create(User $user): bool
    {
        return $user->customerProfile !== null;
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        if ($this->owns($user, $ticket)) {
            return $ticket->status->allowsCustomerReply();
        }

        return $user->can('support.respond');
    }

    public function respond(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.respond');
    }

    /**
     * Extending or reopening a chat session needs the same permission as replying as staff.
     * Customers never hold support.* permissions, so they can never extend their own session.
     */
    public function extendSession(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.respond');
    }

    /**
     * Staff-side realtime channels carry internal notes, so they require the staff view permission
     * (a customer who owns a ticket is not allowed on them).
     */
    public function subscribeAsStaff(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.view');
    }

    /**
     * Customer-side realtime channel: only the ticket's owner.
     */
    public function subscribeAsCustomer(User $user, SupportTicket $ticket): bool
    {
        return $this->owns($user, $ticket);
    }

    public function assign(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.assign');
    }

    public function resolve(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.resolve');
    }

    public function updateStatus(User $user, SupportTicket $ticket): bool
    {
        return $user->can('support.resolve') || $user->can('support.respond');
    }

    public function downloadAttachment(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    private function owns(User $user, SupportTicket $ticket): bool
    {
        $profileId = $user->customerProfile?->id;

        return $profileId !== null && (int) $ticket->customer_profile_id === (int) $profileId;
    }
}
