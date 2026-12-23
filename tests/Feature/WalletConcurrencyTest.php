<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\WalletTransactionSource;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real parallel PHP processes against committed rows, so the wallet row lock is actually contended.
 * Every row created here is removed again in tearDown.
 */
class WalletConcurrencyTest extends TestCase
{
    /** @var array<string, int> */
    private array $maxIds = [];

    /** @var array<string, list<string>> */
    private array $stringIds = [];

    /** @var list<array<string, mixed>> */
    private array $sequenceSnapshot = [];

    /** @var array<string, int> */
    private array $otherTableCounts = [];

    private int $userMaxId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        Artisan::call('migrate', ['--force' => true]);

        $this->snapshotDatabase();
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        $this->restoreDatabase();
        parent::tearDown();
    }

    private function customer(): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'CUST-'.uniqid()]);

        return $user;
    }

    public function test_concurrent_debits_can_never_overspend_the_wallet(): void
    {
        $user = $this->customer();
        app(WalletService::class)->credit($user, 10000, WalletTransactionSource::AdminAdjustment, 'conc-seed-'.$user->id);

        // Four processes each try to spend 4000 of a 10000 balance with different keys: only two can win.
        $outcomes = $this->runParallel(4, fn (int $i): string => sprintf(
            '$r = $app->make(App\Services\WalletService::class)->debit(App\Models\User::findOrFail(%d), 4000, App\Enums\WalletTransactionSource::OrderPayment, "conc-spend-%d-%d"); echo "OK:" . $r->id;',
            $user->id,
            $user->id,
            $i,
        ));

        $wins = collect($outcomes)->filter(fn (string $o): bool => str_starts_with($o, 'OK:'))->count();
        $this->assertSame(2, $wins, implode(', ', $outcomes));
        $this->assertSame(2, collect($outcomes)->filter(fn (string $o): bool => $o === 'ERR:App\Exceptions\InsufficientWalletBalanceException')->count(), implode(', ', $outcomes));
        $this->assertSame(2000, (int) Wallet::query()->where('user_id', $user->id)->value('balance_paise'));
        $this->assertSame(2, WalletTransaction::query()->where('type', 'debit')->count());
    }

    public function test_concurrent_debits_with_the_same_key_spend_once(): void
    {
        $user = $this->customer();
        app(WalletService::class)->credit($user, 10000, WalletTransactionSource::AdminAdjustment, 'conc-seed-'.$user->id);

        $outcomes = $this->runParallel(4, fn (): string => sprintf(
            '$r = $app->make(App\Services\WalletService::class)->debit(App\Models\User::findOrFail(%d), 6000, App\Enums\WalletTransactionSource::OrderPayment, "conc-same-%d"); echo "OK:" . $r->id;',
            $user->id,
            $user->id,
        ));

        $this->assertCount(1, array_unique($outcomes), implode(', ', $outcomes));
        $this->assertStringStartsWith('OK:', $outcomes[0]);
        $this->assertSame(4000, (int) Wallet::query()->where('user_id', $user->id)->value('balance_paise'));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'debit')->count());
    }

    public function test_concurrent_first_use_creates_one_wallet(): void
    {
        $user = $this->customer();

        $outcomes = $this->runParallel(4, fn (): string => sprintf(
            '$w = $app->make(App\Services\WalletService::class)->walletFor(App\Models\User::findOrFail(%d)); echo "OK:" . $w->id;',
            $user->id,
        ));

        $this->assertCount(1, array_unique($outcomes), implode(', ', $outcomes));
        $this->assertSame(1, Wallet::query()->where('user_id', $user->id)->count());
    }

    /**
     * @param  callable(int): string  $bodyBuilder
     * @return list<string>
     */
    private function runParallel(int $count, callable $bodyBuilder): array
    {
        $bootstrap = 'putenv("APP_ENV=testing"); putenv("DB_DATABASE=naatibasket_test"); putenv("CACHE_STORE=array"); putenv("QUEUE_CONNECTION=sync"); putenv("MAIL_MAILER=array"); putenv("BROADCAST_CONNECTION=log");'
            .' require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'
            .' if (! $app->environment("testing") || Illuminate\Support\Facades\DB::selectOne("select database() as d")->d !== "naatibasket_test") { echo "ERR:unsafe-environment"; exit(0); }';

        $processes = [];
        $pipesList = [];

        for ($i = 0; $i < $count; $i++) {
            $script = $bootstrap.' try { '.$bodyBuilder($i).' } catch (Throwable $e) { echo "ERR:" . get_class($e); }';
            $proc = proc_open(['php', '-r', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $processes[] = $proc;
            $pipesList[] = $pipes;
        }

        $outputs = [];
        foreach ($processes as $index => $proc) {
            $stdout = trim((string) stream_get_contents($pipesList[$index][1]));
            $stderr = trim((string) stream_get_contents($pipesList[$index][2]));
            fclose($pipesList[$index][1]);
            fclose($pipesList[$index][2]);
            $this->assertSame(0, proc_close($proc), "Worker {$index} failed: {$stderr}");
            $outputs[] = $stdout;
        }

        $this->assertNotContains('ERR:unsafe-environment', $outputs);

        return $outputs;
    }

    private function snapshotDatabase(): void
    {
        $this->maxIds = [];
        $this->stringIds = [];

        foreach ($this->tablesWithIdColumn() as $table => $isInteger) {
            if ($isInteger) {
                $this->maxIds[$table] = (int) DB::table($table)->max('id');
            } else {
                $this->stringIds[$table] = DB::table($table)->pluck('id')->all();
            }
        }

        $this->otherTableCounts = [];
        foreach ($this->tablesWithoutIdColumn() as $table) {
            $this->otherTableCounts[$table] = DB::table($table)->count();
        }

        $this->userMaxId = $this->maxIds['users'] ?? 0;
        $this->sequenceSnapshot = DB::table('sequence_counters')->get()->map(fn ($row): array => (array) $row)->all();
    }

    private function restoreDatabase(): void
    {
        if ($this->maxIds === []) {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($this->maxIds as $table => $maxId) {
                DB::table($table)->where('id', '>', $maxId)->delete();
            }

            foreach ($this->stringIds as $table => $ids) {
                DB::table($table)->whereNotIn('id', $ids)->delete();
            }

            foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
                DB::table($pivot)->where('model_type', User::class)->where('model_id', '>', $this->userMaxId)->delete();
            }
            DB::table('role_has_permissions')->where('role_id', '>', $this->maxIds['roles'] ?? 0)->delete();

            DB::table('sequence_counters')->delete();
            foreach ($this->sequenceSnapshot as $row) {
                DB::table('sequence_counters')->insert($row);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $leftovers = [];
        foreach ($this->otherTableCounts as $table => $count) {
            if (DB::table($table)->count() !== $count) {
                $leftovers[] = $table;
            }
        }
        $this->assertSame([], $leftovers, 'Concurrency test left rows behind.');
    }

    /**
     * @return list<string>
     */
    private function tablesWithoutIdColumn(): array
    {
        return collect(DB::select(
            "select table_name as t from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"
        ))->pluck('t')->diff(array_keys($this->tablesWithIdColumn()))->diff(['migrations', 'sessions', 'cache', 'cache_locks'])->values()->all();
    }

    /**
     * @return array<string, bool> table name => whether the id column is an integer
     */
    private function tablesWithIdColumn(): array
    {
        return collect(DB::select(
            "select table_name as t, data_type as dt from information_schema.columns where table_schema = database() and column_name = 'id' and table_name <> 'migrations'"
        ))->mapWithKeys(fn (object $row): array => [$row->t => in_array($row->dt, ['int', 'bigint', 'smallint', 'mediumint', 'tinyint'], true)])->all();
    }
}
