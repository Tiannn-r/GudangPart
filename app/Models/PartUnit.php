<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        'incoming_batch_id',
        'maker_id',
        'shift_id',
        'production_date',
        'allocated_product_id',
        'status',
        'is_replaced_from_assy',
        'last_reason',
        'last_event_at',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'is_replaced_from_assy' => 'boolean',
            'last_event_at' => 'datetime',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function incomingBatch(): BelongsTo
    {
        return $this->belongsTo(IncomingBatch::class, 'incoming_batch_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function allocatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'allocated_product_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(PartUnitComponent::class, 'part_unit_id');
    }

    public function assembledSetLinks(): HasMany
    {
        return $this->hasMany(AssembledSetPart::class, 'part_unit_id');
    }

    public function activeAssembledSetLinks(): HasMany
    {
        return $this->hasMany(AssembledSetPart::class, 'part_unit_id')
            ->where('link_status', AssembledSetPart::LINK_ACTIVE);
    }

    public function assembledSets(): BelongsToMany
    {
        return $this->belongsToMany(
            AssembledSet::class,
            'assembled_set_parts',
            'part_unit_id',
            'assembled_set_id'
        )->withPivot(['link_status', 'linked_at', 'replaced_at', 'replace_reason'])
         ->withTimestamps();
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PartStatusLog::class, 'part_unit_id');
    }
}
