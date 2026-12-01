<?php

namespace App\Livewire\Admin\AuditLogs;

use App\Models\AdminAuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $actionFilter = '';

    public function mount(): void
    {
        Gate::authorize('audit-logs.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActionFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $logs = AdminAuditLog::query()
            ->with('actor')
            ->when($this->search !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('action', 'like', $term)
                        ->orWhere('target_label', 'like', $term)
                        ->orWhere('reason', 'like', $term)
                        ->orWhereHas('actor', fn ($actorQuery) => $actorQuery->where('name', 'like', $term));
                });
            })
            ->when($this->actionFilter !== '', fn ($q) => $q->where('action', $this->actionFilter))
            ->latest('created_at')
            ->paginate(20);

        $actionOptions = AdminAuditLog::query()
            ->distinct()
            ->orderBy('action')
            ->pluck('action', 'action')
            ->all();

        return view('livewire.admin.audit-logs.index', [
            'logs' => $logs,
            'actionOptions' => $actionOptions,
        ])->layout('layouts.admin', [
            'title' => 'Activity Logs',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Activity Logs'],
            ],
        ]);
    }
}
