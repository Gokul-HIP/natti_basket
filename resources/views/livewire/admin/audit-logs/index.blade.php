<div class="space-y-6">
    <x-admin.page-header
        title="Administrative Activity Logs"
        subtitle="Immutable security and operations audit trail for staff lifecycle, role, and permission updates."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'Activity Logs']]"
    />

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-2xl">
            <x-admin.input
                wire:model.live.debounce.300ms="search"
                icon="search"
                placeholder="Search target, actor, action, reason..."
                aria-label="Search audit logs"
            />
            <x-admin.select
                wire:model.live="actionFilter"
                :options="$actionOptions"
                placeholder="All Action Types"
                icon="filter_list"
                aria-label="Filter audit actions"
            />
        </div>
    </div>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($logs->count() > 0)
            <x-admin.table :headers="['Timestamp', 'Actor', 'Action', 'Target', 'Details / Reason', 'IP']">
                @foreach ($logs as $entry)
                    <tr wire:key="audit-log-{{ $entry->id }}" class="hover:bg-surface transition-colors">
                        <td class="py-3 px-3 font-data-mono text-xs text-outline whitespace-nowrap">
                            {{ $entry->created_at?->format('d M Y H:i:s') }}
                        </td>
                        <td class="py-3 px-3 font-semibold text-primary whitespace-nowrap">
                            {{ $entry->actor?->name ?? 'System' }}
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <x-admin.badge variant="assigned">{{ $entry->action }}</x-admin.badge>
                        </td>
                        <td class="py-3 px-3 text-on-surface">
                            {{ $entry->target_label ?? '—' }}
                        </td>
                        <td class="py-3 px-3 text-xs text-on-surface-variant">
                            @if ($entry->reason)
                                <span class="font-semibold">{{ $entry->reason }}</span>
                            @elseif ($entry->new_state)
                                <span class="font-data-mono">{{ json_encode($entry->new_state) }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="py-3 px-3 font-data-mono text-xs text-outline whitespace-nowrap">
                            {{ $entry->ip_address ?? '—' }}
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$logs" />
        @else
            <x-admin.empty-state
                icon="history"
                title="No Activity Recorded Yet"
                description="Administrative operations such as staff creation, status changes, and permission updates will appear here."
            />
        @endif
    </div>
</div>
