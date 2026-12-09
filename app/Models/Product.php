<?php

namespace App\Models;

use App\Enums\ProductSyncMode;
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
        'sync_mode',
        'fa_connection',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sync_mode' => ProductSyncMode::class,
            'is_active' => 'boolean',
        ];
    }

    public function isFaPull(): bool
    {
        return $this->sync_mode === ProductSyncMode::FaPull;
    }

    public function isManualApi(): bool
    {
        return $this->sync_mode === ProductSyncMode::ManualApi;
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class, 'product_id');
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'product_id');
    }

    public function faSyncRuns(): HasMany
    {
        return $this->hasMany(FaSyncRun::class, 'product_id');
    }

    public function faSyncAnomalies(): HasMany
    {
        return $this->hasMany(FaSyncAnomaly::class, 'product_id');
    }
}
