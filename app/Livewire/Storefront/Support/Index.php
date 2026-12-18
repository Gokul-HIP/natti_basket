<?php

namespace App\Livewire\Storefront\Support;

use App\Events\SupportMessagePosted;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public function mount(): void
    {
        if (! Auth::check() || Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.support.index')]), navigate: false);

            return;
        }

        Gate::authorize('viewAny', SupportTicket::class);
    }

    public function setStatusFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'open', 'resolved', 'closed'], true)) {
            return;
        }

        $this->statusFilter = $filter;
        $this->resetPage();
    }

    /**
     * Realtime pointer from support-realtime.js: re-render from the database, nothing else.
     */
    public function receiveRealtime(): void
    {
        abort_unless(Auth::user()?->customerProfile !== null, 403);
    }

    public function render(SupportTicketService $tickets): View
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->customerProfile !== null, 403);

        return view('livewire.storefront.support.index', [
            'tickets' => $tickets->paginateForCustomer($user, 10, $this->statusFilter),
            'statusCounts' => $tickets->customerStatusCounts($user),
            'realtimeChannel' => SupportMessagePosted::customerListChannel((int) $user->customerProfile->id),
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Support — '.brand()->name(),
            'description' => 'View and manage your support tickets.',
            'bodyClass' => 'page-body page-account page-support',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
                6 => 'support',
            ],
            'robots' => 'noindex',
            'realtime' => true,
        ]);
    }
}
