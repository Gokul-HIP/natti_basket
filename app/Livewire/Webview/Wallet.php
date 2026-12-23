<?php

namespace App\Livewire\Webview;

use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\WalletTransaction;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\OrderCashbackService;
use App\Services\ReferralSettings;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Read-only wallet for the webview: balance and ledger of the customer behind the webview session only.
 */
class Wallet extends Component
{
    use InteractsWithWebview;
    use WithPagination;

    private const PER_PAGE = 15;

    public function render(WalletService $wallets, CartService $carts, OrderCashbackService $cashback): View
    {
        $user = $this->webviewUser();

        $transactions = WalletTransaction::query()
            ->with('order:id,order_code')
            ->whereHas('wallet', static fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('webview.pages.wallet', [
            'balancePaise' => $wallets->balancePaise($user),
            'transactions' => $transactions,
            'cashbackEnabled' => CashbackSettings::enabled(),
            'referralEnabled' => ReferralSettings::enabled(),
            'pendingCashback' => $cashback->pendingCashbackFor($user),
        ])->layout('webview.layouts.app', [
            'title' => 'My Wallet — '.brand()->name(),
            'bodyClass' => 'page-wallet',
            'styles' => ['pages', 'account-hub', 'wallet'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
        ]);
    }
}
