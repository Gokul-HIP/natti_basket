<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Auth\UserMobileDirectory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's permitted profile information.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
        ];

        if (Schema::hasColumn('users', 'mobile_number')) {
            $rules['mobile_number'] = [
                'nullable',
                'string',
                'max:20',
                app(UserMobileDirectory::class)->rule($user->id),
            ];
        }

        $validated = Validator::make($input, $rules)->validateWithBag('updateProfileInformation');

        if ($validated['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $validated);
        } else {
            $attributes = [
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
            ];

            if (array_key_exists('mobile_number', $validated)) {
                $attributes['mobile_number'] = $validated['mobile_number'] ?: null;
            }

            $user->forceFill($attributes)->save();
        }
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  array<string, mixed>  $input
     */
    protected function updateVerifiedUser(User $user, array $input): void
    {
        $user->forceFill([
            'name' => $input['name'],
            'email' => mb_strtolower((string) $input['email']),
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
