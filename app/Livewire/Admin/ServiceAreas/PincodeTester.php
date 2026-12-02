<?php

namespace App\Livewire\Admin\ServiceAreas;

use App\Models\ServiceArea;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PincodeTester extends Component
{
    public string $pincode = '';

    public bool $hasSearched = false;

    public string $testedPincode = '';

    public function mount(): void
    {
        Gate::authorize('testPincode', ServiceArea::class);
    }

    public function runTest(): void
    {
        Gate::authorize('testPincode', ServiceArea::class);

        $validated = $this->validate([
            'pincode' => ['required', 'string', 'regex:'.ServiceabilityQuery::PINCODE_REGEX],
        ], [
            'pincode.regex' => 'Enter a valid 6-digit Indian pincode (cannot begin with 0).',
        ]);

        $this->testedPincode = trim($validated['pincode']);
        $this->hasSearched = true;
    }

    public function clearTest(): void
    {
        $this->reset(['pincode', 'hasSearched', 'testedPincode']);
        $this->resetValidation();
    }

    public function render(): View
    {
        /** @var Collection<int, array<string, mixed>> $results */
        $results = $this->hasSearched
            ? ServiceabilityQuery::testPincode($this->testedPincode)
            : collect();

        return view('livewire.admin.service-areas.pincode-tester', [
            'results' => $results,
        ])->layout('layouts.admin', [
            'title' => 'Pincode Test Tool — Service Areas',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
                ['label' => 'Pincode Test Tool'],
            ],
        ]);
    }
}
