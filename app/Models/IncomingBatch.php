<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncomingBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_code',
        'part_id',
        'production_date',
        'shift_id',
        'default_maker_id',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function defaultMaker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'default_maker_id');
    }

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'incoming_batch_id');
    }
}
