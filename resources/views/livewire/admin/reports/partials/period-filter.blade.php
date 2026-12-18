<div class="bg-card rounded-card border border-card-border p-4 sm:p-5 shadow-card space-y-3">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 flex-1">
            <x-admin.select
                label="Reporting Period (IST)"
                name="preset"
                icon="date_range"
                wire:model.live="preset"
                :options="$this->presetOptions()"
            />

            @if ($preset === \App\Support\ReportPeriod::PRESET_CUSTOM)
                <x-admin.input
                    type="date"
                    label="From Date"
                    name="fromDate"
                    wire:model.defer="fromDate"
                />
                <x-admin.input
                    type="date"
                    label="To Date"
                    name="toDate"
                    wire:model.defer="toDate"
                />
                <div class="flex items-end">
                    <x-admin.button type="button" variant="primary" icon="filter_alt" wire:click="applyCustomRange" wire:loading.attr="disabled">
                        Apply Range
                    </x-admin.button>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 text-body-sm text-on-surface-variant">
            <x-admin.badge variant="neutral" class="font-data-mono">
                {{ $period->label }} ({{ $period->daysCount() }} {{ $period->daysCount() === 1 ? 'day' : 'days' }})
            </x-admin.badge>
            <span class="text-outline font-data-mono text-[12px]" title="Half-open Asia/Kolkata interval">
                [{{ $period->start->format('d M Y H:i') }}, {{ $period->end->format('d M Y H:i') }}) IST
            </span>
        </div>
    </div>

    @if ($periodError)
        <x-admin.alert variant="danger" title="Invalid Custom Date Range">
            {{ $periodError }} Showing Last 7 Days until a valid range (max {{ \App\Support\ReportPeriod::MAX_CUSTOM_DAYS }} days) is applied.
        </x-admin.alert>
    @endif
</div>
