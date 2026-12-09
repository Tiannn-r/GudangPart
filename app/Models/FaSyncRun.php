<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaSyncRun extends Model
{
    protected $fillable = [
        'product_id',
        'mode',
        'trigger_type',
        'started_at',
        'finished_at',
        'duration_ms',
        'rows_read',
        'rows_created',
        'rows_updated',
        'anomalies_count',
        'status',
        'message',
        'watermark_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'watermark_at' => 'datetime',
            'duration_ms' => 'integer',
            'rows_read' => 'integer',
            'rows_created' => 'integer',
            'rows_updated' => 'integer',
            'anomalies_count' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
