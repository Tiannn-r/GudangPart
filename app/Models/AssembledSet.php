<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssembledSet extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'external_assembly_id',
        'tray_code',
        'set_number',
        'primary_sn',
        'assy_status',
        'tf1_status',
        'qc_status',
        'wh_status',
        'do_number',
        'assembled_at',
        'last_event_at',
    ];

    protected function casts(): array
    {
        return [
            'external_assembly_id' => 'integer',
            'set_number' => 'integer',
            'assembled_at' => 'datetime',
            'last_event_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function setParts(): HasMany
    {
        return $this->hasMany(AssembledSetPart::class, 'assembled_set_id');
    }

    public function activeParts(): HasMany
    {
        return $this->hasMany(AssembledSetPart::class, 'assembled_set_id')
            ->where('link_status', AssembledSetPart::LINK_ACTIVE);
    }

    public function replacedParts(): HasMany
    {
        return $this->hasMany(AssembledSetPart::class, 'assembled_set_id')
            ->where('link_status', AssembledSetPart::LINK_REPLACED);
    }

    public function partUnits(): BelongsToMany
    {
        return $this->belongsToMany(
            PartUnit::class,
            'assembled_set_parts',
            'assembled_set_id',
            'part_unit_id'
        )->withPivot(['link_status', 'linked_at', 'replaced_at', 'replace_reason'])
         ->withTimestamps();
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PartStatusLog::class, 'assembled_set_id');
    }
}
