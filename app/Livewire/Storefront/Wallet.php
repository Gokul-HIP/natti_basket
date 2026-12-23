<?php

namespace App\Livewire\Storefront;

use App\Models\WalletTransaction;
use App\Services\CashbackSettings;
use App\Services\OrderCashbackService;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Wallet extends Component
{
    use WithPagination;

    private const PER_PAGE = 15;

    public function mount(): void
    {
        if (Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.wallet')]), navigate: false);
        }
    }

    public function render(WalletService $wallets, OrderCashbackService $cashback): View
    {
        $user = Auth::user();
        $isCustomer = $user?->customerProfile !== null;

        $transactions = $isCustomer
            ? WalletTransaction::query()
                ->with('order:id,order_code')
                ->whereHas('wallet', static fn ($query) => $query->where('user_id', $user->id))
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)
            : WalletTransaction::query()->whereRaw('1 = 0')->paginate(self::PER_PAGE);

        return view('storefrontend.pages.wallet', [
            'balancePaise' => $isCustomer ? $wallets->balancePaise($user) : 0,
            'transactions' => $transactions,
            'cashbackEnabled' => CashbackSettings::enabled(),
            'pendingCashback' => $isCustomer ? $cashback->pendingCashbackFor($user) : null,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Wallet — '.brand()->name(),
            'description' => 'View your '.brand()->name().' wallet balance and history.',
            'bodyClass' => 'page-body page-wallet',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
            ],
            'robots' => 'noindex',
        ]);
    }
}
