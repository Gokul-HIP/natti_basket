<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Livewire\Storefront\Login;
use App\Livewire\Storefront\Register;
use App\Models\AdminAuditLog;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\WhatsappInboundMessage;
use App\Models\WhatsappOrderLink;
use App\Services\Auth\PasswordLoginService;
use App\Services\WhatsappInboundMessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\RemovesCommittedTestRows;
use Tests\TestCase;

/**
 * Rows in the legacy formats (10-digit, 91XXXXXXXXXX) can only exist while the canonical CHECK constraint is
 * absent, which is exactly the state of a database that has not been cleaned up yet. These tests drop the
 * constraint (DDL commits, so they cannot use RefreshDatabase), clean up everything they commit, and put the
 * constraint back.
 */
class LegacyMobileNumberFormatsTest extends TestCase
{
    use RemovesCommittedTestRows;

    private const CONSTRAINT = 'users_mobile_number_canonical_check';

    private const MIGRATION = 'database/migrations/2026_12_21_182518_add_canonical_mobile_check_to_users_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('naatibasket_test', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);

        $this->snapshotCommittedRows();
        $this->dropCanonicalCheck();
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        try {
            $this->removeRowsCommittedSinceSnapshot();
        } finally {
            try {
                $this->addCanonicalCheck();
            } finally {
                parent::tearDown();
            }
        }
    }

    private function checkExists(): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('table_schema', 'naatibasket_test')
            ->where('table_name', 'users')
            ->where('constraint_name', self::CONSTRAINT)
            ->where('constraint_type', 'CHECK')
            ->exists();
    }

    private function dropCanonicalCheck(): void
    {
        if ($this->checkExists()) {
            DB::statement('ALTER TABLE users DROP CONSTRAINT '.self::CONSTRAINT);
        }
    }

    private function addCanonicalCheck(): void
    {
        if (! $this->checkExists()) {
            (require base_path(self::MIGRATION))->up();
        }
    }

    /**
     * Writes straight through the query builder, which is how legacy rows got into the database.
     */
    private function legacyUser(string $storedMobile, string $name, ?AdminRole $staffRole = null, array $attributes = []): User
    {
        $user = User::factory()->create(['name' => $name, ...$attributes]);
        DB::table('users')->where('id', $user->id)->update(['mobile_number' => $storedMobile]);

        if ($staffRole !== null) {
            $user->assignRole($staffRole->value);
        } else {
            $user->assignRole(CustomerRole::Customer->value);
            CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'NB-CUS-LG'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT)]);
        }

        return $user->fresh();
    }

    public function test_lookups_find_a_legacy_row_by_every_format(): void
    {
        $bare = $this->legacyUser('6381987483', 'Bare Ten');
        $countryCode = $this->legacyUser('919845011111', 'Country Code');
        $plus = $this->legacyUser('+919845022222', 'Plus');

        $this->assertSame('6381987483', $bare->mobile_number);

        foreach (['6381987483', '+91 63819 87483', '916381987483', '06381987483'] as $input) {
            $this->assertSame($bare->id, User::whereMobileNumber($input)->value('id'), $input);
            $this->assertSame($bare->id, app(PasswordLoginService::class)->findByIdentifier($input)?->id, $input);
        }

        $this->assertSame($countryCode->id, User::whereMobileNumber('9845011111')->value('id'));
        $this->assertSame($plus->id, User::whereMobileNumber('9845022222')->value('id'));
        $this->assertNull(User::whereMobileNumber('not a number')->first());
    }

    public function test_password_login_works_with_a_legacy_stored_number(): void
    {
        $user = $this->legacyUser('6381987483', 'Legacy Login', attributes: ['password' => 'SecretPass123!']);

        Livewire::test(Login::class)
            ->set('identifier', '+91 63819 87483')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_is_rejected_when_a_legacy_row_holds_the_number(): void
    {
        $this->legacyUser('6381987483', 'Existing Legacy');

        Livewire::test(Register::class)
            ->set('name', 'New Person')
            ->set('mobile_number', '+91 63819 87483')
            ->set('email', 'newperson@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors('mobile_number');

        $this->assertDatabaseMissing('users', ['email' => 'newperson@example.com']);
    }

    public function test_admin_searches_match_a_pasted_number_against_legacy_rows(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        $this->legacyUser('6381987483', 'Legacy Customer Lakshmi');
        $this->legacyUser('6381987484', 'Legacy Staff Mohan', AdminRole::OrderManager);

        Livewire::actingAs($admin)->test(CustomersIndex::class)
            ->set('search', '+91 63819 87483')
            ->assertSee('Legacy Customer Lakshmi');

        Livewire::actingAs($admin)->test(StaffIndex::class)
            ->set('search', '+91 63819 87484')
            ->assertSee('Legacy Staff Mohan');
    }

    public function test_whatsapp_greeting_reuses_a_legacy_customer_and_never_links_a_staff_number(): void
    {
        config([
            'whatsjet.base_url' => 'https://wa.codebliss.in/api',
            'whatsjet.vendor_uid' => 'vendor-uid-1',
            'whatsjet.token' => 'test-whatsjet-token',
        ]);
        Http::fake(['wa.codebliss.in/*' => Http::response(['result' => 'success'], 200)]);

        $customer = $this->legacyUser('6381987483', 'Legacy WhatsApp Customer');
        $staff = $this->legacyUser('9845011111', 'Staff On WhatsApp', AdminRole::OrderManager);
        $usersBefore = User::query()->count();
        $service = app(WhatsappInboundMessageService::class);

        $service->process($this->inbound('916381987483', 'wamid.LEGACY1'));
        $service->process($this->inbound('919845011111', 'wamid.STAFF1'));

        $this->assertSame($usersBefore, User::query()->count(), 'No duplicate account may be created for an existing number.');
        $this->assertSame(0, WhatsappOrderLink::query()->count(), 'Stateless /m links never write whatsapp_order_links.');

        Http::assertSent(fn ($request): bool => ($request['phone_number'] ?? null) === '916381987483'
            && str_contains((string) ($request['cta_url']['url'] ?? ''), '/m/'));
        Http::assertNotSent(fn ($request): bool => ($request['phone_number'] ?? null) === '919845011111');
    }

    public function test_dry_run_reports_everything_and_changes_nothing(): void
    {
        $legacy = $this->legacyUser('6381987483', 'Needs Fix');
        $first = $this->legacyUser('9845011111', 'Dup One');
        $second = $this->legacyUser('+919845011111', 'Dup Two');
        $this->legacyUser('+919845033333', 'Already Fine');
        $auditBefore = AdminAuditLog::query()->count();

        $this->artisan('users:normalize-mobile-numbers')
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('Needs Fix')
            ->expectsOutputToContain('Duplicate accounts for +919845011111')
            ->expectsOutputToContain('Dup One')
            ->expectsOutputToContain('Dup Two')
            ->assertFailed();

        $this->assertSame('6381987483', $legacy->fresh()->mobile_number);
        $this->assertSame('9845011111', $first->fresh()->mobile_number);
        $this->assertSame('+919845011111', $second->fresh()->mobile_number);
        $this->assertSame($auditBefore, AdminAuditLog::query()->count());
    }

    public function test_force_normalizes_only_rows_that_are_not_duplicated_and_audits_each_change(): void
    {
        $legacy = $this->legacyUser('6381987483', 'Needs Fix');
        $countryCode = $this->legacyUser('919845022222', 'Needs Fix Too');
        $first = $this->legacyUser('9845011111', 'Dup One');
        $second = $this->legacyUser('+919845011111', 'Dup Two');
        $fine = $this->legacyUser('+919845033333', 'Already Fine');
        DB::table('customer_profiles')->where('user_id', $legacy->id)->update(['alternate_mobile_number' => '9845044444']);

        $this->artisan('users:normalize-mobile-numbers', ['--force' => true])
            ->expectsOutputToContain('Normalized 2 user mobile number(s).')
            ->assertFailed();

        $this->assertSame('+916381987483', $legacy->fresh()->mobile_number);
        $this->assertSame('+919845022222', $countryCode->fresh()->mobile_number);
        $this->assertSame('9845011111', $first->fresh()->mobile_number, 'Duplicates must be left for a human to resolve.');
        $this->assertSame('+919845011111', $second->fresh()->mobile_number);
        $this->assertSame('+919845033333', $fine->fresh()->mobile_number);
        $this->assertSame('+919845044444', DB::table('customer_profiles')->where('user_id', $legacy->id)->value('alternate_mobile_number'));

        $audit = AdminAuditLog::query()->where('action', 'user.mobile_number_normalized')->where('subject_id', $legacy->id)->sole();
        $this->assertSame(['mobile_number' => '6381987483'], $audit->previous_state);
        $this->assertSame('+916381987483', $audit->new_state['mobile_number']);
        $this->assertSame(2, AdminAuditLog::query()->where('action', 'user.mobile_number_normalized')->count());
    }

    public function test_force_succeeds_and_the_migration_then_locks_the_format_in_when_there_are_no_duplicates(): void
    {
        $legacy = $this->legacyUser('6381987483', 'Needs Fix');

        $this->artisan('users:normalize-mobile-numbers', ['--force' => true])->assertSuccessful();
        $this->assertSame('+916381987483', $legacy->fresh()->mobile_number);

        (require base_path(self::MIGRATION))->up();
        $this->assertTrue($this->checkExists());

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $legacy->id)->update(['mobile_number' => '6381987483']);
    }

    public function test_migration_refuses_to_run_while_legacy_or_duplicate_rows_exist(): void
    {
        $this->legacyUser('6381987483', 'Needs Fix');
        $this->legacyUser('9845011111', 'Dup One');
        $this->legacyUser('+919845011111', 'Dup Two');

        try {
            (require base_path(self::MIGRATION))->up();
            $this->fail('The migration must fail while the data is not clean.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("'6381987483' is not stored as +916381987483", $exception->getMessage());
            $this->assertStringContainsString('Duplicate accounts for +919845011111', $exception->getMessage());
            $this->assertStringContainsString('users:normalize-mobile-numbers', $exception->getMessage());
        }

        $this->assertFalse($this->checkExists());
    }

    private function inbound(string $phone, string $messageId): WhatsappInboundMessage
    {
        return WhatsappInboundMessage::create([
            'whatsapp_message_id' => $messageId,
            'phone' => $phone,
            'body' => 'hi',
            'payload' => ['contact' => ['phone_number' => $phone, 'first_name' => 'Test', 'last_name' => 'Sender'], 'message' => []],
        ]);
    }
}
