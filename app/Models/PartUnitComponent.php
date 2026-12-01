<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartUnitComponent extends Model
{
    use HasFactory;

    protected $fillable = [
        'part_unit_id',
        'component_part_id',
        'maker_id',
        'shift_id',
        'production_date',
        'component_sn',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
        ];
    }

    public function partUnit(): BelongsTo
    {
        return $this->belongsTo(PartUnit::class, 'part_unit_id');
    }

    public function componentPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'component_part_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
