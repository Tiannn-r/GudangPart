<?php

namespace App\Models;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartStatusLog extends Model
{
    protected $fillable = [
        'part_unit_id',
        'tahap',
        'penanda',
        'set_code',
        'wo_number',
        'occurred_at',
        'source',
        'source_state',
        'event_uuid',
    ];

    protected function casts(): array
    {
        return [
            'tahap' => PartTahap::class,
            'penanda' => PartPenanda::class,
            'occurred_at' => 'datetime',
            'source_state' => 'array',
        ];
    }

    public function partUnit(): BelongsTo
    {
        return $this->belongsTo(PartUnit::class, 'part_unit_id');
    }
}
