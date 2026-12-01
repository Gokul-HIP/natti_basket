<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\AdminRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Generate uppercase initials for avatar fallbacks.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            if ($word !== '') {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        return $initials !== '' ? $initials : 'NB';
    }

    /**
     * Resolve the user's primary operational role label safely.
     */
    public function primaryRoleLabel(): string
    {
        try {
            $role = $this->getRoleNames()->first();

            return is_string($role) && $role !== '' ? $role : 'Operations Staff';
        } catch (\Throwable) {
            return 'Operations Staff';
        }
    }

    /**
     * Determine whether the user holds the Super Admin role.
     */
    public function isSuperAdmin(): bool
    {
        try {
            return $this->hasRole(AdminRole::SuperAdmin->value);
        } catch (\Throwable) {
            return false;
        }
    }
}
