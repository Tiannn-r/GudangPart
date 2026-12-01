<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Part extends Model
{
    use HasFactory;

    public const ROLE_MAIN = 'main';
    public const ROLE_COMPONENT = 'component';

    protected $fillable = [
        'part_code',
        'name',
        'role',
        'is_composite',
    ];

    protected function casts(): array
    {
        return [
            'is_composite' => 'boolean',
        ];
    }

    public function compositions(): HasMany
    {
        return $this->hasMany(PartComposition::class, 'parent_part_id');
    }

    public function componentParts(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'part_compositions',
            'parent_part_id',
            'component_part_id'
        )->withPivot('qty_required')->withTimestamps();
    }

    public function parentCompositions(): HasMany
    {
        return $this->hasMany(PartComposition::class, 'component_part_id');
    }

    public function parentParts(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'part_compositions',
            'component_part_id',
            'parent_part_id'
        )->withPivot('qty_required')->withTimestamps();
    }

    public function incomingBatches(): HasMany
    {
        return $this->hasMany(IncomingBatch::class, 'part_id');
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'part_id');
    }
}
