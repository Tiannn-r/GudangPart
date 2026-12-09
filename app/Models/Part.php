<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Part extends Model
{
    use HasFactory;

    public const ROLE_MAIN = 'main';
    public const ROLE_COMPONENT = 'component';

    protected $fillable = [
        'product_id',
        'code',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function compositions(): HasMany
    {
        return $this->hasMany(PartComposition::class, 'parent_part_id');
    }

    public function componentParts(): BelongsToMany
    {
        return $this->belongsToMany(
            Part::class,
            'part_compositions',
            'parent_part_id',
            'component_part_id'
        )->withPivot('qty_per_unit')->withTimestamps();
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'part_id');
    }
}
