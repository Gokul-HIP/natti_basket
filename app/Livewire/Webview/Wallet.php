<?php

namespace App\Livewire\Webview;

use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\OrderCashbackService;
use App\Services\ReferralSettings;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Read-only wallet for the webview: balance and ledger of the customer behind the webview session only.
 */
class Wallet extends Component
{
    use InteractsWithWebview;

    private const PER_PAGE = 15;

    #[Url(as: 'filter', history: false, except: 'all')]
    public string $filter = 'all';

    public int $loadedPages = 1;

    public function mount(): void
    {
        $this->webviewUser();
        $this->filter = $this->normalizeFilter($this->filter);
    }

    public function updatedFilter(string $value): void
    {
        $this->webviewUser();
        $this->filter = $this->normalizeFilter($value);
        $this->loadedPages = 1;
    }

    public function setFilter(string $filter): void
    {
        $this->webviewUser();
        $this->filter = $this->normalizeFilter($filter);
        $this->loadedPages = 1;
    }

    public function loadMore(): void
    {
        $this->webviewUser();
        $this->loadedPages = min(50, $this->loadedPages + 1);
    }

    public function render(WalletService $wallets, CartService $carts, OrderCashbackService $cashback): View
    {
        $user = $this->webviewUser();
        $this->filter = $this->normalizeFilter($this->filter);
        $limit = self::PER_PAGE * max(1, $this->loadedPages);
        $ledger = $wallets->customerLedgerViewData($user, $this->filter, $limit);

        return view('webview.pages.wallet', [
            'balancePaise' => $wallets->balancePaise($user),
            'transactions' => $ledger['transactions'],
            'hasMoreTransactions' => $ledger['has_more'],
            'filter' => $ledger['filter'],
            'hasAnyTransactions' => $ledger['has_any_transactions'],
            'stats' => $ledger['stats'],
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

    private function normalizeFilter(string $filter): string
    {
        return in_array($filter, ['all', 'earned', 'spent', 'refunds'], true) ? $filter : 'all';
    }
}
