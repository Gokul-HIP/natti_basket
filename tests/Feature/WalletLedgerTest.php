<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\AdminAuditLog;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\CustomerPortalService;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class WalletLedgerTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $wallets;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->wallets = app(WalletService::class);
    }

    private function customer(): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'CUST-'.uniqid()]);

        return $user;
    }

    public function test_a_wallet_is_created_lazily_once_per_customer_including_whatsapp_accounts(): void
    {
        $user = $this->customer();
        $this->assertSame(0, Wallet::query()->count());
        $this->assertSame(0, $this->wallets->balancePaise($user));
        $this->assertSame(0, Wallet::query()->count(), 'Reading a balance does not create a wallet.');

        $first = $this->wallets->walletFor($user);
        $second = $this->wallets->walletFor($user);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Wallet::query()->count());

        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Wallet Whats', '+919876543210');
        $whatsappWallet = $this->wallets->walletFor($profile->user);
        $this->assertSame(0, (int) $whatsappWallet->balance_paise);
        $this->assertSame($profile->user->id, (int) $whatsappWallet->user_id);
        $this->assertSame(2, Wallet::query()->count());
    }

    public function test_credits_and_debits_keep_a_running_balance_and_the_cached_balance_matches_the_ledger(): void
    {
        $user = $this->customer();

        $credit = $this->wallets->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'ledger-credit-1', 'Welcome');
        $debit = $this->wallets->debit($user, 12000, WalletTransactionSource::OrderPayment, 'ledger-debit-1');

        $this->assertSame(WalletTransactionType::Credit, $credit->type);
        $this->assertSame(50000, $credit->balance_after_paise);
        $this->assertSame(WalletTransactionType::Debit, $debit->type);
        $this->assertSame(38000, $debit->balance_after_paise);
        $this->assertSame(38000, $this->wallets->balancePaise($user));

        $wallet = $this->wallets->walletFor($user);
        $ledger = (int) $wallet->transactions()->where('type', 'credit')->sum('amount_paise')
            - (int) $wallet->transactions()->where('type', 'debit')->sum('amount_paise');
        $this->assertSame($ledger, (int) $wallet->balance_paise);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.credit')->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.debit')->count());
    }

    public function test_the_same_key_is_a_no_op_that_returns_the_original_row(): void
    {
        $user = $this->customer();

        $first = $this->wallets->credit($user, 10000, WalletTransactionSource::Cashback, 'same-key');
        $again = $this->wallets->credit($user, 10000, WalletTransactionSource::Cashback, 'same-key');
        $debit = $this->wallets->debit($user, 4000, WalletTransactionSource::OrderPayment, 'same-debit');
        $debitAgain = $this->wallets->debit($user, 4000, WalletTransactionSource::OrderPayment, 'same-debit');

        $this->assertSame($first->id, $again->id);
        $this->assertSame($debit->id, $debitAgain->id);
        $this->assertSame(2, WalletTransaction::query()->count());
        $this->assertSame(6000, $this->wallets->balancePaise($user));

        // A key reused for a different amount is a programming error, never a silent second movement.
        $this->expectException(LogicException::class);
        $this->wallets->credit($user, 99, WalletTransactionSource::Cashback, 'same-key');
    }

    public function test_a_debit_can_never_take_the_balance_below_zero(): void
    {
        $user = $this->customer();
        $this->wallets->credit($user, 5000, WalletTransactionSource::AdminAdjustment, 'neg-credit');

        try {
            $this->wallets->debit($user, 5001, WalletTransactionSource::OrderPayment, 'neg-debit');
            $this->fail('Expected an insufficient balance error.');
        } catch (InsufficientWalletBalanceException $exception) {
            $this->assertSame(5001, $exception->requestedPaise);
            $this->assertSame(5000, $exception->balancePaise);
            $this->assertArrayHasKey('wallet', $exception->errors());
        }

        $this->assertSame(5000, $this->wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->count(), 'A failed debit leaves no ledger row.');

        // The database itself also refuses a negative cached balance.
        $this->expectException(QueryException::class);
        DB::table('wallets')->where('user_id', $user->id)->update(['balance_paise' => DB::raw('balance_paise - 6000')]);
    }

    public function test_zero_and_negative_amounts_are_rejected(): void
    {
        $user = $this->customer();

        foreach ([0, -5] as $amount) {
            try {
                $this->wallets->credit($user, $amount, WalletTransactionSource::AdminAdjustment, 'bad-'.$amount);
                $this->fail('Expected a validation error.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('amount_paise', $exception->errors());
            }
        }

        $this->assertSame(0, WalletTransaction::query()->count());
    }

    public function test_ledger_rows_are_immutable_and_corrections_are_new_rows(): void
    {
        $user = $this->customer();
        $credit = $this->wallets->credit($user, 7000, WalletTransactionSource::AdminAdjustment, 'imm-credit');

        try {
            $credit->update(['note' => 'edited']);
            $this->fail('Ledger rows must not be updated.');
        } catch (LogicException) {
            $this->assertNull($credit->fresh()->note);
        }

        try {
            $credit->delete();
            $this->fail('Ledger rows must not be deleted.');
        } catch (LogicException) {
            $this->assertSame(1, WalletTransaction::query()->count());
        }

        $correction = $this->wallets->debit($user, 7000, WalletTransactionSource::AdminAdjustment, 'imm-correction', 'Correction');
        $this->assertSame(2, WalletTransaction::query()->count());
        $this->assertSame(0, $correction->balance_after_paise);
    }

    public function test_reverse_takes_back_what_is_left_and_logs_the_shortfall(): void
    {
        $user = $this->customer();
        $this->wallets->credit($user, 3000, WalletTransactionSource::Cashback, 'rev-credit');

        $full = $this->wallets->reverse($user, 2000, 'rev-1');
        $this->assertSame(2000, $full['reversed_paise']);
        $this->assertSame(0, $full['shortfall_paise']);
        $this->assertSame(WalletTransactionSource::Reversal, $full['transaction']->source);
        $this->assertSame(1000, $this->wallets->balancePaise($user));

        // Only 1000 is left, so a 5000 reversal takes 1000 and records a 4000 shortfall.
        $partial = $this->wallets->reverse($user, 5000, 'rev-2');
        $this->assertSame(1000, $partial['reversed_paise']);
        $this->assertSame(4000, $partial['shortfall_paise']);
        $this->assertSame(0, $this->wallets->balancePaise($user));
        $log = AdminAuditLog::query()->where('action', 'wallet.reversal_shortfall')->sole();
        $this->assertSame(4000, $log->new_state['shortfall_paise']);

        // Nothing left: no ledger row, only the audit entry; and a replay of the first key changes nothing.
        $empty = $this->wallets->reverse($user, 700, 'rev-3');
        $this->assertNull($empty['transaction']);
        $this->assertSame(700, $empty['shortfall_paise']);
        $replay = $this->wallets->reverse($user, 2000, 'rev-1');
        $this->assertSame($full['transaction']->id, $replay['transaction']->id);
        $this->assertSame(0, $this->wallets->balancePaise($user));
        $this->assertSame(3, WalletTransaction::query()->count());
    }
}
