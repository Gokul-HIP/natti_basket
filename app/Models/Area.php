<?php

namespace App\Models;

use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'city_id',
    'name',
    'name_kn',
    'is_active',
])]
class Area extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'city_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(ServiceArea::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('areas.is_active', true);
    }

    public function scopeServiceable(Builder $query): Builder
    {
        return ServiceabilityQuery::applyServiceableAreaFilter($query);
    }

    public function isEffectivelyActive(): bool
    {
        $this->loadMissing('city');

        return $this->is_active && (bool) ($this->city?->is_active);
    }
}
