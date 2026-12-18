<div class="space-y-6" data-support-realtime-channels="{{ $realtimeChannel }}">
    <x-admin.page-header
        title="Support Tickets"
        subtitle="Customer support queue, assignment, and resolution."
        :breadcrumbs="[['label' => 'Support'], ['label' => 'Tickets']]"
    />

    <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
            <div class="xl:col-span-2">
                <x-admin.input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="Search ticket code or subject..."
                    aria-label="Search tickets"
                />
            </div>
            <x-admin.select
                wire:model.live="statusFilter"
                :options="$statusOptions"
                placeholder="All Statuses"
                aria-label="Filter by status"
            />
            <x-admin.select
                wire:model.live="priorityFilter"
                :options="$priorityOptions"
                placeholder="All Priorities"
                aria-label="Filter by priority"
            />
            <x-admin.select
                wire:model.live="assignedFilter"
                :options="$assignedOptions"
                placeholder="All Assignees"
                aria-label="Filter by assignee"
            />
        </div>
        <div class="flex justify-end">
            <x-admin.button variant="ghost" size="sm" wire:click="resetFilters" icon="filter_alt_off">
                Reset filters
            </x-admin.button>
        </div>
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <x-admin.table>
            <x-slot:head>
                <th class="py-2.5 px-2 xl:px-2.5">Ticket</th>
                <th class="py-2.5 px-2 xl:px-2.5">Customer</th>
                <th class="py-2.5 px-2 xl:px-2.5">Category</th>
                <th class="py-2.5 px-2 xl:px-2.5">Priority</th>
                <th class="py-2.5 px-2 xl:px-2.5">Status</th>
                <th class="py-2.5 px-2 xl:px-2.5">Assignee</th>
                <th class="py-2.5 px-2 xl:px-2.5">Updated</th>
                <th class="py-2.5 px-2 xl:px-2.5 text-right">Actions</th>
            </x-slot:head>

            @forelse ($tickets as $ticket)
                <tr wire:key="admin-ticket-{{ $ticket->id }}" class="hover:bg-surface transition-colors">
                    <td class="py-3 px-2 xl:px-2.5">
                        <div class="flex items-start gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('admin.support-tickets.show', $ticket) }}" wire:navigate class="font-data-mono font-bold text-primary">
                                    {{ $ticket->ticket_code }}
                                </a>
                                <p class="text-body-sm text-outline truncate max-w-[220px]">{{ $ticket->subject }}</p>
                                @if (
                                    ! in_array($ticket->status->value, ['resolved', 'closed'], true)
                                    && $ticket->last_customer_reply_at !== null
                                    && ($ticket->last_staff_reply_at === null || $ticket->last_customer_reply_at->gt($ticket->last_staff_reply_at))
                                )
                                    <span class="inline-flex items-center gap-1 rounded-full bg-warning-bg px-2 py-0.5 text-[11px] font-semibold text-warning-text" data-testid="admin-ticket-awaiting-reply">
                                        <span class="h-1.5 w-1.5 rounded-full bg-warning-text"></span>Awaiting reply
                                    </span>
                                @endif
                            </div>
                            @if (($ticket->attachments_count ?? 0) > 0)
                                <span class="material-symbols-outlined text-[16px] text-outline mt-0.5" title="Has attachments">attach_file</span>
                            @endif
                        </div>
                    </td>
                    <td class="py-3 px-2 xl:px-2.5">
                        <span class="font-semibold">{{ $ticket->customerProfile?->user?->name ?? '—' }}</span>
                        <p class="text-body-sm text-outline">{{ $ticket->customerProfile?->customer_code }}</p>
                    </td>
                    <td class="py-3 px-2 xl:px-2.5 whitespace-nowrap">{{ $ticket->category->label() }}</td>
                    <td class="py-3 px-2 xl:px-2.5">
                        <x-support.priority-pill :priority="$ticket->priority" skin="admin" />
                    </td>
                    <td class="py-3 px-2 xl:px-2.5">
                        <x-support.status-pill :status="$ticket->status" skin="admin" />
                    </td>
                    <td class="py-3 px-2 xl:px-2.5 whitespace-nowrap">
                        <div class="inline-flex items-center gap-2">
                            @if ($ticket->assignee)
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-surface-container-low text-xs font-bold text-primary">
                                    {{ $ticket->assignee->initials() }}
                                </span>
                                <span>{{ $ticket->assignee->name }}</span>
                            @else
                                <span class="text-outline">Unassigned</span>
                            @endif
                        </div>
                    </td>
                    <td class="py-3 px-2 xl:px-2.5 font-data-mono text-body-sm whitespace-nowrap">
                        {{ $ticket->updated_at?->format('d M Y H:i') }}
                    </td>
                    <td class="py-3 px-2 xl:px-2.5 text-right">
                        <x-admin.button variant="ghost" size="xs" icon="visibility" :href="route('admin.support-tickets.show', $ticket)" wire:navigate title="View ticket" />
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="py-8 text-center text-outline">No support tickets match these filters.</td>
                </tr>
            @endforelse
        </x-admin.table>
    </div>

    <x-admin.pagination :paginator="$tickets" />
</div>
