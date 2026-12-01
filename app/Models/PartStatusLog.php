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
        'part_unit_id',
        'old_status',
        'new_status',
        'set_code',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function partUnit(): BelongsTo
    {
        return $this->belongsTo(PartUnit::class, 'part_unit_id');
    }
}
