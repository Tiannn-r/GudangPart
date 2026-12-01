<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class Product extends Model
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function allocatedPartUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'allocated_product_id');
    }

    public function assembledSets(): HasMany
    {
        return $this->hasMany(AssembledSet::class, 'product_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PartStatusLog::class, 'product_id');
    }
}
