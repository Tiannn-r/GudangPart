<?php

namespace App\Models;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'part_id',
        'sn',
        'maker_id',
        'set_code',
        'wo_number',
        'tahap',
        'penanda',
        'fa_master_id',
        'last_event_at',
    ];

    protected function casts(): array
    {
        return [
            'tahap' => PartTahap::class,
            'penanda' => PartPenanda::class,
            'fa_master_id' => 'integer',
            'last_event_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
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
