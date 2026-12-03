<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'employee_code',
    'designation',
    'department',
    'joining_date',
    'profile_photo',
    'contact_number',
    'alternate_contact_number',
    'address',
    'employment_status',
    'assigned_store_id',
])]
class StaffProfile extends Model
{
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'assigned_store_id' => 'integer',
        ];
    }

    /**
     * The user account associated with this staff profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Assigned local store for store-scoped operational staff.
     */
    public function assignedStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'assigned_store_id');
    }
}
