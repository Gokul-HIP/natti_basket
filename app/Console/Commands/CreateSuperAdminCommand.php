<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\PermissionRegistrar;

class CreateSuperAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'naatibasket:create-super-admin
        {--name= : Full name of the Super Admin}
        {--email= : Email address for login}
        {--password= : Strong password (prompted securely if omitted)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a Super Admin user and ensure canonical operational roles exist';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Super Admin full name');
        $email = $this->option('email') ?: $this->ask('Super Admin email address');
        $password = $this->option('password') ?: $this->secret('Super Admin password (min 8 characters)');

        $validator = Validator::make([
            'name' => $name,
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::default()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $validated = $validator->validated();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        app(RoleSeeder::class)->run();

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'email_verified_at' => now(),
        ];

        if (Schema::hasColumn('users', 'account_status')) {
            $attributes['account_status'] = AccountStatus::Active;
        }

        $user = User::create($attributes);

        $user->assignRole(AdminRole::SuperAdmin->value);

        $this->info("Super Admin account created for {$user->email} with role [".AdminRole::SuperAdmin->value.'].');

        return self::SUCCESS;
    }
}
