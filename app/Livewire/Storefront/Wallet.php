<?php

namespace App\Livewire\Storefront;

use App\Services\CashbackSettings;
use App\Services\OrderCashbackService;
use App\Services\ReferralSettings;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class Wallet extends Component
{
    private const PER_PAGE = 15;

    #[Url(as: 'filter', history: false, except: 'all')]
    public string $filter = 'all';

    public int $loadedPages = 1;

    public function mount(): void
    {
        if (Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.wallet')]), navigate: false);
        }

        $this->filter = $this->normalizeFilter($this->filter);
    }

    public function updatedFilter(string $value): void
    {
        $this->filter = $this->normalizeFilter($value);
        $this->loadedPages = 1;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $this->normalizeFilter($filter);
        $this->loadedPages = 1;
    }

    public function loadMore(): void
    {
        $this->loadedPages = min(50, $this->loadedPages + 1);
    }

    public function render(WalletService $wallets, OrderCashbackService $cashback): View
    {
        $user = Auth::user();
        $isCustomer = $user?->customerProfile !== null;
        $this->filter = $this->normalizeFilter($this->filter);
        $limit = self::PER_PAGE * max(1, $this->loadedPages);

        $ledger = $isCustomer
            ? $wallets->customerLedgerViewData($user, $this->filter, $limit)
            : [
                'filter' => 'all',
                'transactions' => collect(),
                'has_more' => false,
                'has_any_transactions' => false,
                'stats' => ['cashback_earned_paise' => 0, 'referral_earned_paise' => 0, 'used_on_orders_paise' => 0],
            ];

        return view('storefrontend.pages.wallet', [
            'balancePaise' => $isCustomer ? $wallets->balancePaise($user) : 0,
            'transactions' => $ledger['transactions'],
            'hasMoreTransactions' => $ledger['has_more'],
            'filter' => $ledger['filter'],
            'hasAnyTransactions' => $ledger['has_any_transactions'],
            'stats' => $ledger['stats'],
            'cashbackEnabled' => CashbackSettings::enabled(),
            'referralEnabled' => ReferralSettings::enabled(),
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
                6 => 'wallet',
            ],
            'pageScript' => 'wallet',
            'robots' => 'noindex',
        ]);
    }

    private function normalizeFilter(string $filter): string
    {
        return in_array($filter, ['all', 'earned', 'spent', 'refunds'], true) ? $filter : 'all';
    }
}
