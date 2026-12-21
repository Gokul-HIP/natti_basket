<?php

namespace App\Services\Auth;

use App\Models\User;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * One number = one account. Every registration, admin create/edit and profile update goes through here so
 * the duplicate check always matches the canonical value AND legacy stored variants, across customers,
 * staff, delivery partners and agronomists alike (they all live in users).
 */
class UserMobileDirectory
{
    public function __construct(
        private readonly MobileNumberNormalizer $normalizer,
    ) {}

    public function findUser(?string $raw): ?User
    {
        return User::query()->whereMobileNumber($raw)->first();
    }

    public function isTaken(?string $raw, ?int $ignoreUserId = null): bool
    {
        return User::query()
            ->whereMobileNumber($raw)
            ->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))
            ->exists();
    }

    /**
     * Validate a number that is about to be written and return its canonical form.
     *
     * @throws ValidationException
     */
    public function assertAvailable(string $raw, ?int $ignoreUserId = null, string $field = 'mobile_number'): string
    {
        $canonical = $this->normalizer->canonical($raw);

        if ($canonical === null) {
            throw ValidationException::withMessages([$field => MobileNumberNormalizer::INVALID_MESSAGE]);
        }

        if ($this->isTaken($canonical, $ignoreUserId)) {
            throw ValidationException::withMessages([$field => MobileNumberNormalizer::ALREADY_REGISTERED_MESSAGE]);
        }

        return $canonical;
    }

    /**
     * Same as assertAvailable() for optional numbers: blank stays null.
     *
     * @throws ValidationException
     */
    public function assertAvailableOrBlank(?string $raw, ?int $ignoreUserId = null, string $field = 'mobile_number'): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        return $this->assertAvailable($raw, $ignoreUserId, $field);
    }

    /**
     * Closure rule for Livewire/Form validation: valid Indian mobile, not used by any other account.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public function rule(?int $ignoreUserId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreUserId): void {
            $canonical = $this->normalizer->canonical((string) $value);

            if ($canonical === null) {
                $fail(MobileNumberNormalizer::INVALID_MESSAGE);

                return;
            }

            if ($this->isTaken($canonical, $ignoreUserId)) {
                $fail(MobileNumberNormalizer::ALREADY_REGISTERED_MESSAGE);
            }
        };
    }
}
