<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NormalizeUserMobileNumbers extends Command
{
    /**
     * Non-account mobile columns that are only reformatted (never deduplicated): table => columns.
     *
     * @var array<string, list<string>>
     */
    private const FORMAT_ONLY_COLUMNS = [
        'customer_profiles' => ['alternate_mobile_number'],
        'customer_addresses' => ['recipient_mobile', 'alternate_mobile'],
        'local_stores' => ['mobile_number'],
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:normalize-mobile-numbers
        {--force : Apply the changes. Without it the command only reports (dry run)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Report (default) or fix (--force) mobile numbers stored outside the canonical +91XXXXXXXXXX form, without touching duplicate accounts';

    public function handle(MobileNumberNormalizer $normalizer, AuditLogger $auditLogger): int
    {
        $apply = (bool) $this->option('force');

        $this->info($apply ? 'Applying mobile number normalization (--force).' : 'DRY RUN: nothing will be changed. Re-run with --force to apply.');

        $users = User::query()
            ->with('roles:id,name')
            ->whereNotNull('mobile_number')
            ->where('mobile_number', '!=', '')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'mobile_number', 'last_login_at']);

        $invalid = $users->filter(fn (User $user): bool => $normalizer->canonical($user->mobile_number) === null);
        $valid = $users->reject(fn (User $user): bool => $normalizer->canonical($user->mobile_number) === null);

        $groups = $valid->groupBy(fn (User $user): string => (string) $normalizer->canonical($user->mobile_number));
        $duplicateGroups = $groups->filter(fn (Collection $group): bool => $group->count() > 1);

        $needsFix = $valid->filter(fn (User $user): bool => $user->mobile_number !== $normalizer->canonical($user->mobile_number));
        $fixable = $needsFix->filter(fn (User $user): bool => $groups[$normalizer->canonical($user->mobile_number)]->count() === 1);

        $this->line(sprintf(
            'Users with a mobile number: %d | already canonical: %d | to normalize: %d | invalid (left untouched): %d | duplicate groups: %d',
            $users->count(),
            $valid->count() - $needsFix->count(),
            $fixable->count(),
            $invalid->count(),
            $duplicateGroups->count(),
        ));

        $this->reportNormalizations($normalizer, $fixable);
        $this->reportInvalid($invalid);
        $this->reportDuplicates($duplicateGroups);

        if ($apply) {
            $this->applyUserFixes($normalizer, $auditLogger, $fixable);
        }

        $this->normalizeFormatOnlyColumns($normalizer, $apply);

        if ($duplicateGroups->isNotEmpty()) {
            $this->warn('Duplicate accounts were NOT merged, changed or deleted. Resolve them manually, then re-run this command.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, User>  $fixable
     */
    private function reportNormalizations(MobileNumberNormalizer $normalizer, Collection $fixable): void
    {
        if ($fixable->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->line('Users to normalize:');
        $this->table(
            ['ID', 'Name', 'Stored', 'Becomes'],
            $fixable->map(fn (User $user): array => [$user->id, $user->name, $user->mobile_number, $normalizer->canonical($user->mobile_number)])->all(),
        );
    }

    /**
     * @param  Collection<int, User>  $invalid
     */
    private function reportInvalid(Collection $invalid): void
    {
        if ($invalid->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->warn('Invalid mobile numbers (cannot be canonicalised, left untouched):');
        $this->table(
            ['ID', 'Name', 'Stored'],
            $invalid->map(fn (User $user): array => [$user->id, $user->name, $user->mobile_number])->all(),
        );
    }

    /**
     * @param  Collection<string, Collection<int, User>>  $duplicateGroups
     */
    private function reportDuplicates(Collection $duplicateGroups): void
    {
        foreach ($duplicateGroups as $canonical => $group) {
            $this->newLine();
            $this->error("Duplicate accounts for {$canonical}:");
            $this->table(
                ['ID', 'Name', 'Email', 'Stored', 'Roles', 'Last login'],
                $group->map(fn (User $user): array => [
                    $user->id,
                    $user->name,
                    $user->email ?? '-',
                    $user->mobile_number,
                    $user->roles->pluck('name')->implode(', ') ?: '-',
                    $user->last_login_at?->toDateTimeString() ?? 'never',
                ])->all(),
            );
        }
    }

    /**
     * @param  Collection<int, User>  $fixable
     */
    private function applyUserFixes(MobileNumberNormalizer $normalizer, AuditLogger $auditLogger, Collection $fixable): void
    {
        foreach ($fixable as $user) {
            $canonical = (string) $normalizer->canonical($user->mobile_number);
            $previous = $user->mobile_number;

            DB::transaction(function () use ($user, $canonical, $previous, $auditLogger): void {
                // Query builder on purpose: no timestamp bump, no mutator, no unrelated side effects.
                DB::table('users')->where('id', $user->id)->update(['mobile_number' => $canonical]);

                AuditLogger::withContext(fn () => $auditLogger->log(
                    action: 'user.mobile_number_normalized',
                    subject: $user,
                    targetLabel: "{$user->name} ({$user->email})",
                    previousState: ['mobile_number' => $previous],
                    newState: ['mobile_number' => $canonical],
                ), source: 'command:users:normalize-mobile-numbers');
            });
        }

        $this->info("Normalized {$fixable->count()} user mobile number(s).");
    }

    private function normalizeFormatOnlyColumns(MobileNumberNormalizer $normalizer, bool $apply): void
    {
        foreach (self::FORMAT_ONLY_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $changed = 0;

                DB::table($table)
                    ->whereNotNull($column)
                    ->where($column, '!=', '')
                    ->orderBy('id')
                    ->select(['id', $column])
                    ->each(function (object $row) use ($normalizer, $table, $column, $apply, &$changed): void {
                        $canonical = $normalizer->canonical((string) $row->{$column});

                        if ($canonical === null || $canonical === $row->{$column}) {
                            return;
                        }

                        $changed++;

                        if ($apply) {
                            DB::table($table)->where('id', $row->id)->update([$column => $canonical]);
                        }
                    });

                if ($changed > 0) {
                    $this->line(sprintf('%s.%s: %d value(s) %s.', $table, $column, $changed, $apply ? 'normalized' : 'would be normalized'));
                }
            }
        }
    }
}
