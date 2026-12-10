<?php

namespace App\Livewire\AgronomistPortal;

use App\Models\Agronomist;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Profile extends Component
{
    public function mount(): void
    {
        Gate::authorize('agronomist.portal');
    }

    public function render(): View
    {
        /** @var Agronomist $agronomist */
        $agronomist = auth()->user()->agronomistProfile()->with('user')->firstOrFail();

        return view('livewire.agronomist-portal.profile', [
            'agronomist' => $agronomist,
        ])->layout('layouts.admin', [
            'title' => 'My Agronomist Profile',
            'breadcrumbs' => [
                ['label' => 'Agronomist Portal', 'url' => route('agronomist.dashboard')],
                ['label' => 'My Profile'],
            ],
        ]);
    }
}
