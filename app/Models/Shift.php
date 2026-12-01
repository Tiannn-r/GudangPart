<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    public const CODE_SHIFT_1 = 'SHIFT_1';
    public const CODE_SHIFT_2 = 'SHIFT_2';
    public const CODE_SHIFT_3 = 'SHIFT_3';

    protected $fillable = [
        'code',
        'name',
        'start_time',
        'end_time',
        'crosses_midnight',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'crosses_midnight' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function incomingBatches(): HasMany
    {
        return $this->hasMany(IncomingBatch::class, 'shift_id');
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'shift_id');
    }

    public function partUnitComponents(): HasMany
    {
        return $this->hasMany(PartUnitComponent::class, 'shift_id');
    }
}
