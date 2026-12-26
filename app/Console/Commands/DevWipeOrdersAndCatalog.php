<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DevWipeOrdersAndCatalog extends Command
{
    /**
     * @var string
     */
    protected $signature = 'dev:wipe-orders-and-catalog
                            {--force : Required flag to execute this destructive wipe}';

    /**
     * @var string
     */
    protected $description = 'Wipe all orders, inventory history, and catalogue data in FK-safe order (dev only).';

    /**
     * Order-scoped, inventory-scoped, and catalogue-scoped tables to empty completely.
     * Any tables not present in the current database are skipped automatically.
     *
     * @var list<string>
     */
    private const TABLES_TO_CLEAR = [
        // Order & payment/refund/return lifecycle
        'order_return_inspection_lines',
        'order_return_receipt_lines',
        'order_return_items',
        'order_return_operations',
        'order_returns',
        'order_admin_adjustment_allocations',
        'order_admin_adjustments',
        'order_refund_allocations',
        'order_refund_events',
        'order_refunds',
        'order_payment_events',
        'razorpay_payments',
        'order_payments',
        'checkout_payment_attempts',
        'order_assignment_histories',
        'order_delivery_histories',
        'order_status_histories',
        'coupon_redemptions',
        'coupon_customer_daily_redemptions',
        'invoices',
        'whatsapp_order_confirmations',
        'whatsapp_order_links',
        'order_items',
        'orders',

        // Inventory & merchandising links
        'inventory_transfer_receipts',
        'inventory_transfer_reconciliations',
        'inventory_transfer_items',
        'inventory_reservation_events',
        'inventory_reservations',
        'inventory_movements',
        'store_inventories',
        'cart_gift_claims',
        'cart_gift_rules',
        'coupon_product_eligibilities',
        'coupon_category_eligibilities',

        // Cart, wishlist, baskets, deals, LMA & product dependents
        'cart_weekly_basket_lines',
        'cart_items',
        'wishlists',
        'weekly_basket_items',
        'deal_campaign_products',
        'last_minute_additions',
        'product_highlights',
        'product_images',
        'product_nutrition_facts',
        'product_packages',
        'product_recipe',
        'product_verifications',

        // Catalogue roots
        'products',
        'categories',
    ];

    /**
     * Sequence counters tied to wiped orders/payments/refunds/returns/invoices.
     *
     * @var list<string>
     */
    private const ORDER_SEQUENCE_KEYS = [
        'order_code',
        'payment_reference',
        'refund_reference',
        'order_return_code',
        'invoice_number',
        'checkout_payment_attempt',
    ];

    /**
     * Soft-reference columns pointing to orders that should be nulled instead of deleting parent rows.
     *
     * @var list<array{table: string, column: string}>
     */
    private const ORDER_SOFT_REFS = [
        ['table' => 'referrals', 'column' => 'first_order_id'],
        ['table' => 'support_tickets', 'column' => 'order_id'],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run dev:wipe-orders-and-catalog in production environment.');

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $this->error('This command is destructive. Pass --force to confirm intent.');

            return self::FAILURE;
        }

        $confirmation = (string) $this->ask('Type WIPE to confirm deleting all orders, inventory history, and catalogue data');
        if ($confirmation !== 'WIPE') {
            $this->warn('Confirmation did not match WIPE. Aborting without changes.');

            return self::FAILURE;
        }

        $dbName = DB::connection()->getDatabaseName();
        $existingTables = array_values(array_filter(
            self::TABLES_TO_CLEAR,
            static fn (string $table): bool => Schema::hasTable($table),
        ));

        $orderedTables = $this->resolveDeleteOrderFromForeignKeys($dbName, $existingTables);

        $beforeCounts = [];
        foreach ($orderedTables as $table) {
            $beforeCounts[$table] = DB::table($table)->count();
        }

        $hasWalletTx = Schema::hasTable('wallet_transactions');
        $walletTxOrderCount = $hasWalletTx
            ? DB::table('wallet_transactions')
                ->where(static function ($q): void {
                    $q->whereNotNull('order_id')->orWhereNotNull('order_refund_id');
                })
                ->count()
            : 0;

        $hasRecipes = Schema::hasTable('recipes');
        $recipesBefore = $hasRecipes ? DB::table('recipes')->count() : 0;

        $this->info("Database: {$dbName}");
        $this->info('Counts BEFORE wipe:');
        $rows = [];
        foreach ($orderedTables as $table) {
            $rows[] = [$table, $beforeCounts[$table]];
        }
        if ($hasWalletTx) {
            $rows[] = ['wallet_transactions (order-linked only)', $walletTxOrderCount];
        }
        if ($hasRecipes) {
            $rows[] = ['recipes (unused after clearing product_recipe)', $recipesBefore];
        }
        $this->table(['Table', 'Rows'], $rows);

        $changedWallets = [];
        $resetSequences = [];
        $deletedWalletTx = 0;
        $deletedRecipes = 0;
        $currentTable = 'initialization';

        try {
            DB::transaction(function () use (
                $orderedTables,
                $hasWalletTx,
                $hasRecipes,
                &$changedWallets,
                &$resetSequences,
                &$deletedWalletTx,
                &$deletedRecipes,
                &$currentTable,
            ): void {
                // 1. Null out soft references to orders (keeps referrals and support tickets intact)
                foreach (self::ORDER_SOFT_REFS as $ref) {
                    if (Schema::hasTable($ref['table']) && Schema::hasColumn($ref['table'], $ref['column'])) {
                        $currentTable = "{$ref['table']}.{$ref['column']} (null soft ref)";
                        DB::table($ref['table'])->whereNotNull($ref['column'])->update([$ref['column'] => null]);
                    }
                }

                // 2. Delete only order-linked wallet transactions before clearing orders/refunds
                if ($hasWalletTx) {
                    $currentTable = 'wallet_transactions (order-linked)';
                    $deletedWalletTx = DB::table('wallet_transactions')
                        ->where(static function ($q): void {
                            $q->whereNotNull('order_id')->orWhereNotNull('order_refund_id');
                        })
                        ->delete();
                }

                // 3. Delete tables in FK-derived child-first order
                foreach ($orderedTables as $table) {
                    $currentTable = $table;
                    if ($table === 'categories' && Schema::hasColumn('categories', 'parent_id')) {
                        DB::table('categories')->whereNotNull('parent_id')->update(['parent_id' => null]);
                    }
                    DB::table($table)->delete();
                }

                // 4. Delete recipes only if no other product_recipe rows reference them
                if ($hasRecipes) {
                    $currentTable = 'recipes (orphans)';
                    $referencedRecipeIds = Schema::hasTable('product_recipe')
                        ? DB::table('product_recipe')->distinct()->pluck('recipe_id')->all()
                        : [];

                    $recipeQuery = DB::table('recipes');
                    if ($referencedRecipeIds !== []) {
                        $recipeQuery->whereNotIn('id', $referencedRecipeIds);
                    }
                    $deletedRecipes = $recipeQuery->delete();
                }

                // 5. Recompute wallet balances from remaining ledger rows
                if (Schema::hasTable('wallets') && $hasWalletTx) {
                    $currentTable = 'wallets (recompute balance)';
                    $wallets = DB::table('wallets')->get(['id', 'user_id', 'balance_paise']);
                    foreach ($wallets as $wallet) {
                        $recomputed = (int) DB::table('wallet_transactions')
                            ->where('wallet_id', $wallet->id)
                            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'credit' THEN amount_paise ELSE -amount_paise END), 0) AS total")
                            ->value('total');

                        $newBalance = max(0, $recomputed);
                        $oldBalance = (int) $wallet->balance_paise;
                        if ($newBalance !== $oldBalance) {
                            DB::table('wallets')->where('id', $wallet->id)->update([
                                'balance_paise' => $newBalance,
                                'updated_at' => now(),
                            ]);
                            $changedWallets[] = [
                                'wallet_id' => $wallet->id,
                                'user_id' => $wallet->user_id,
                                'old_paise' => $oldBalance,
                                'new_paise' => $newBalance,
                            ];
                        }
                    }
                }

                // 6. Reset order-related sequence counters
                if (Schema::hasTable('sequence_counters')) {
                    $currentTable = 'sequence_counters';
                    $existingKeys = DB::table('sequence_counters')
                        ->whereIn('sequence_key', self::ORDER_SEQUENCE_KEYS)
                        ->pluck('current_value', 'sequence_key');

                    foreach ($existingKeys as $key => $oldValue) {
                        DB::table('sequence_counters')
                            ->where('sequence_key', $key)
                            ->update([
                                'current_value' => 0,
                                'updated_at' => now(),
                            ]);
                        $resetSequences[] = [
                            'key' => $key,
                            'old' => (int) $oldValue,
                            'new' => 0,
                        ];
                    }
                }
            }, 5);
        } catch (QueryException $e) {
            $this->error("Wipe stopped and rolled back while clearing [{$currentTable}].");
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Counts AFTER wipe:');
        $afterRows = [];
        foreach ($orderedTables as $table) {
            $afterRows[] = [$table, DB::table($table)->count()];
        }
        if ($hasWalletTx) {
            $remainingOrderTx = DB::table('wallet_transactions')
                ->where(static function ($q): void {
                    $q->whereNotNull('order_id')->orWhereNotNull('order_refund_id');
                })
                ->count();
            $afterRows[] = ['wallet_transactions (order-linked remaining / deleted)', "{$remainingOrderTx} / {$deletedWalletTx}"];
        }
        if ($hasRecipes) {
            $afterRows[] = ['recipes (remaining / deleted)', DB::table('recipes')->count()." / {$deletedRecipes}"];
        }
        $this->table(['Table', 'Rows'], $afterRows);

        if ($changedWallets !== []) {
            $this->info('Wallet balances recomputed:');
            $this->table(
                ['Wallet ID', 'User ID', 'Old (paise)', 'New (paise)'],
                array_map(static fn (array $w): array => [$w['wallet_id'], $w['user_id'], $w['old_paise'], $w['new_paise']], $changedWallets),
            );
        } else {
            $this->info('Wallet balances: all consistent (no changes required).');
        }

        if ($resetSequences !== []) {
            $this->info('Sequence counters reset:');
            $this->table(
                ['Sequence Key', 'Old Value', 'New Value'],
                array_map(static fn (array $s): array => [$s['key'], $s['old'], $s['new']], $resetSequences),
            );
        }

        $this->info('Done. Kept intact: customers, staff/roles, system settings, coupons, agronomists, delivery partners, stores, and service areas.');

        return self::SUCCESS;
    }

    /**
     * Topologically sort tables using information_schema foreign keys so child tables
     * are always deleted before the parent tables they reference.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function resolveDeleteOrderFromForeignKeys(string $dbName, array $tables): array
    {
        $tableSet = array_fill_keys($tables, true);

        $edges = DB::select(
            'SELECT DISTINCT k.TABLE_NAME AS child_table, k.REFERENCED_TABLE_NAME AS parent_table
             FROM information_schema.KEY_COLUMN_USAGE k
             WHERE k.TABLE_SCHEMA = ?
               AND k.REFERENCED_TABLE_NAME IS NOT NULL
               AND k.TABLE_NAME <> k.REFERENCED_TABLE_NAME',
            [$dbName],
        );

        /** @var array<string, int> $remainingChildren */
        $remainingChildren = array_fill_keys($tables, 0);
        /** @var array<string, list<string>> $parentsByChild */
        $parentsByChild = [];

        foreach ($edges as $edge) {
            $child = $edge->child_table;
            $parent = $edge->parent_table;
            if (isset($tableSet[$child], $tableSet[$parent])) {
                $parentsByChild[$child][] = $parent;
                $remainingChildren[$parent]++;
            }
        }

        $queue = [];
        foreach ($tables as $table) {
            if ($remainingChildren[$table] === 0) {
                $queue[] = $table;
            }
        }

        $ordered = [];
        while ($queue !== []) {
            $current = array_shift($queue);
            $ordered[] = $current;

            foreach ($parentsByChild[$current] ?? [] as $parent) {
                $remainingChildren[$parent]--;
                if ($remainingChildren[$parent] === 0) {
                    $queue[] = $parent;
                }
            }
        }

        // Append any remaining tables (only possible in a cycle) so errors surface transparently.
        foreach ($tables as $table) {
            if (! in_array($table, $ordered, true)) {
                $ordered[] = $table;
            }
        }

        return $ordered;
    }
}
