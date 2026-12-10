<?php

namespace App\Actions\Fortify;

use App\Enums\AccountStatus;
use App\Enums\AgronomistRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten or pending-activation password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $attributes = [
            'password' => Hash::make($input['password']),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ];

        if (Schema::hasColumn('users', 'password_changed_at')) {
            $attributes['password_changed_at'] = now();
        }

        $wasPending = Schema::hasColumn('users', 'account_status')
            && $user->resolvedStatus() === AccountStatus::PendingActivation;

        if ($wasPending) {
            $attributes['account_status'] = AccountStatus::Active;
        }

        $user->forceFill($attributes)->save();

        if ($wasPending && $user->hasRole(AgronomistRole::Agronomist->value)) {
            $agronomist = $user->agronomistProfile()->first();
            if ($agronomist !== null && ! $agronomist->portal_access_enabled && $agronomist->account_suspended_at === null) {
                $agronomist->update(['portal_access_enabled' => true]);
            }
        }
    }
}
