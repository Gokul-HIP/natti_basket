<?php

namespace App\Livewire\Storefront;

use App\Models\Subscription;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SubscriptionConfirmed extends Component
{
    public ?Subscription $subscription = null;

    public function mount(): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.profile')]), navigate: false);

            return;
        }

        $id = session()->get('storefront.confirmed_subscription_id');
        if ($id !== null) {
            $this->subscription = Subscription::query()
                ->with('slot')
                ->where('id', (int) $id)
                ->where('user_id', $user->id)
                ->first();
        }

        if ($this->subscription === null) {
            $this->subscription = Subscription::query()
                ->with('slot')
                ->where('user_id', $user->id)
                ->whereIn('status', ['upcoming', 'active', 'paused'])
                ->latest('id')
                ->first();
        }
    }

    public function render(): View
    {
        return view('storefrontend.pages.subscription-confirmed', [
            'subscription' => $this->subscription,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Subscription Confirmed — '.brand()->name(),
            'description' => 'Your daily fresh basket subscription is confirmed.',
            'bodyClass' => 'page-body page-subscribe',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'subscribe'],
            'robots' => 'noindex',
        ]);
    }
}
