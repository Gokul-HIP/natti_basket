<?php

namespace App\Services\Auth;

use App\Enums\AccountStatus;
use App\Enums\AgronomistRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordLoginService
{
    public function __construct(
        private readonly MobileNumberNormalizer $mobileNormalizer,
    ) {}

    /**
     * Resolve an authenticatable user by email or mobile + password.
     * Does not reveal whether the identifier exists.
     *
     * @throws ValidationException
     */
    public function attempt(string $identifier, string $password): User
    {
        $user = $this->findByIdentifier($identifier);

        if ($user === null || ! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => [__('auth.failed')],
            ]);
        }

        $this->assertAccountMayAuthenticate($user);

        return $user;
    }

    public function findByIdentifier(string $identifier): ?User
    {
        $value = trim($identifier);

        if ($value === '') {
            return null;
        }

        if ($this->mobileNormalizer->looksLikeEmail($value)) {
            return User::query()
                ->where('email', mb_strtolower($value))
                ->first();
        }

        $mobile = $this->mobileNormalizer->normalize($value);

        return User::query()
            ->where(function ($query) use ($mobile, $value): void {
                $query->where('mobile_number', $mobile)
                    ->orWhere('mobile_number', $value);
            })
            ->first();
    }

    /**
     * @throws ValidationException
     */
    public function assertAccountMayAuthenticate(User $user): void
    {
        if (! $user->canAuthenticate()) {
            $status = $user->resolvedStatus();
            $message = match ($status) {
                AccountStatus::Suspended => 'Your account has been suspended. Please contact an administrator.',
                AccountStatus::Inactive => 'Your account is currently inactive. Please contact an administrator.',
                AccountStatus::PendingActivation => 'Your account is pending activation. Please complete password setup using your invitation link.',
                default => __('auth.failed'),
            };

            throw ValidationException::withMessages([
                'identifier' => [$message],
            ]);
        }

        if ($user->hasRole(AgronomistRole::Agronomist->value)) {
            $agronomist = $user->agronomistProfile()->first();
            if ($agronomist === null || ! $agronomist->is_active || ! $agronomist->portal_access_enabled) {
                throw ValidationException::withMessages([
                    'identifier' => ['Your agronomist portal access is currently inactive or suspended. Please contact an administrator.'],
                ]);
            }
        }
    }
}
