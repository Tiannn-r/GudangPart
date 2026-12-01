<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartUnit extends Model
{
    use HasFactory;

    public const STATUS_TERSEDIA = 'Tersedia';
    public const STATUS_SUPPLIED = 'Supplied';
    public const STATUS_DONE = 'Done';
    public const STATUS_HOLD = 'Hold';
    public const STATUS_SCRAP = 'Scrap';
    public const STATUS_DECLINED = 'Declined';

    protected $fillable = [
        'part_id',
        'serial_number',
        'maker_id',
        'allocated_product_id',
        'status',
        'set_code',
        'last_event_at',
    ];

    protected function casts(): array
    {
        return [
            'last_event_at' => 'datetime',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function allocatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'allocated_product_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(PartUnitComponent::class, 'part_unit_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PartStatusLog::class, 'part_unit_id');
    }
}
