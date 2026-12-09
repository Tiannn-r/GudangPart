<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaSyncAnomaly extends Model
{
    protected $fillable = [
        'product_id',
        'sn',
        'part_type',
        'reason',
        'source_state',
        'resolved_at',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'source_state' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
