<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartComposition extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_part_id',
        'component_part_id',
        'qty_required',
    ];

    protected function casts(): array
    {
        return [
            'qty_required' => 'integer',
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
