<?php

namespace App\Models;

use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable([
    'name',
    'is_active',
])]
class City extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    public function serviceAreas(): HasManyThrough
    {
        return $this->hasManyThrough(ServiceArea::class, Area::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('cities.is_active', true);
    }

    public function scopeWithServiceableAreas(Builder $query): Builder
    {
        return ServiceabilityQuery::applyServiceableCityFilter($query);
    }
}
