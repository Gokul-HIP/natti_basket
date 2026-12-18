<?php

namespace App\Livewire\Admin\SupportTickets;

use App\Enums\AccountStatus;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Events\SupportMessagePosted;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $priorityFilter = '';

    public string $assignedFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', SupportTicket::class);
        abort_unless(auth()->user()?->can('support.view'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPriorityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAssignedFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'priorityFilter', 'assignedFilter']);
        $this->resetPage();
    }

    /**
     * Realtime pointer from support-realtime.js: re-render from the database, nothing else.
     */
    public function receiveRealtime(): void
    {
        abort_unless(auth()->user()?->can('support.view'), 403);
    }

    public function render(SupportTicketService $tickets): View
    {
        $assignees = User::query()
            ->permission('support.respond')
            ->where('account_status', AccountStatus::Active)
            ->orderBy('name')
            ->get(['id', 'name']);

        $assignedOptions = ['unassigned' => 'Unassigned'];
        foreach ($assignees as $assignee) {
            $assignedOptions[(string) $assignee->id] = $assignee->name;
        }

        return view('livewire.admin.support-tickets.index', [
            'tickets' => $tickets->paginateForAdmin([
                'search' => $this->search,
                'status' => $this->statusFilter !== '' ? $this->statusFilter : null,
                'priority' => $this->priorityFilter !== '' ? $this->priorityFilter : null,
                'assigned_to' => $this->assignedFilter !== '' ? $this->assignedFilter : null,
            ]),
            'statusOptions' => SupportTicketStatus::options(),
            'priorityOptions' => SupportTicketPriority::options(),
            'assignedOptions' => $assignedOptions,
            'realtimeChannel' => SupportMessagePosted::staffListChannel(),
        ])->layout('layouts.admin', [
            'title' => 'Support Tickets',
            'breadcrumbs' => [
                ['label' => 'Support'],
                ['label' => 'Tickets'],
            ],
        ]);
    }
}
