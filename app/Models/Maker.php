<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Maker extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'maker_id');
    }

    public function partUnitComponents(): HasMany
    {
        return $this->hasMany(PartUnitComponent::class, 'maker_id');
    }
}
