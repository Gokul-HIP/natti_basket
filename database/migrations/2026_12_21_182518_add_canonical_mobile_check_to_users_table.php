<?php

use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.mobile_number already has a UNIQUE index, so one number = one account is enforced as soon as every
 * row is stored in the same form. This migration locks that form in: a CHECK constraint only allows NULL or
 * the canonical +91XXXXXXXXXX. It refuses to run (with a readable list) while legacy-format or duplicate
 * rows exist; run `php artisan users:normalize-mobile-numbers --force` first.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'users_mobile_number_canonical_check';

    public function up(): void
    {
        if (! $this->supportsCheckConstraints() || ! Schema::hasColumn('users', 'mobile_number')) {
            return;
        }

        $this->assertDataIsClean();

        DB::statement(sprintf(
            "ALTER TABLE users ADD CONSTRAINT %s CHECK (mobile_number IS NULL OR mobile_number REGEXP '^[+]91[6-9][0-9]{9}\$')",
            self::CONSTRAINT,
        ));
    }

    public function down(): void
    {
        if (! $this->supportsCheckConstraints() || ! Schema::hasColumn('users', 'mobile_number')) {
            return;
        }

        DB::statement(sprintf('ALTER TABLE users DROP CONSTRAINT %s', self::CONSTRAINT));
    }

    private function supportsCheckConstraints(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function assertDataIsClean(): void
    {
        $normalizer = new MobileNumberNormalizer;

        $rows = DB::table('users')->whereNotNull('mobile_number')->orderBy('id')->get(['id', 'name', 'mobile_number']);

        $problems = [];
        $byCanonical = [];

        foreach ($rows as $row) {
            $canonical = $normalizer->canonical((string) $row->mobile_number);

            if ($canonical === null) {
                $problems[] = "#{$row->id} {$row->name}: '{$row->mobile_number}' is not a valid Indian mobile number";

                continue;
            }

            if ($canonical !== $row->mobile_number) {
                $problems[] = "#{$row->id} {$row->name}: '{$row->mobile_number}' is not stored as {$canonical}";
            }

            $byCanonical[$canonical][] = "#{$row->id} {$row->name}";
        }

        foreach ($byCanonical as $canonical => $accounts) {
            if (count($accounts) > 1) {
                $problems[] = "Duplicate accounts for {$canonical}: ".implode(', ', $accounts);
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                "Cannot enforce canonical mobile numbers on users until the data is cleaned:\n - "
                .implode("\n - ", $problems)
                ."\nRun `php artisan users:normalize-mobile-numbers` (dry run), resolve any duplicate accounts by hand, "
                .'run it again with --force, then re-run this migration.',
            );
        }
    }
};
