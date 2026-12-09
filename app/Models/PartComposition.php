<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartComposition extends Model
{
    protected $fillable = [
        'parent_part_id',
        'component_part_id',
        'qty_per_unit',
    ];

    protected function casts(): array
    {
        return [
            'qty_per_unit' => 'integer',
        ];
    }

    public function parentPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'parent_part_id');
    }

    public function componentPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'component_part_id');
    }
}
