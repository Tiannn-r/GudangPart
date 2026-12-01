<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartStatusLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_uuid',
        'event_type',
        'product_id',
        'part_unit_id',
        'assembled_set_id',
        'old_status',
        'new_status',
        'changed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function partUnit(): BelongsTo
    {
        return $this->belongsTo(PartUnit::class, 'part_unit_id');
    }

    public function assembledSet(): BelongsTo
    {
        return $this->belongsTo(AssembledSet::class, 'assembled_set_id');
    }
}
