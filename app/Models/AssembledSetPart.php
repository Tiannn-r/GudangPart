<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssembledSetPart extends Model
{
    use HasFactory;

    public const LINK_ACTIVE = 'ACTIVE';
    public const LINK_REPLACED = 'REPLACED';

    protected $fillable = [
        'assembled_set_id',
        'part_unit_id',
        'link_status',
        'linked_at',
        'replaced_at',
        'replace_reason',
    ];

    protected function casts(): array
    {
        return [
            'linked_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    public function assembledSet(): BelongsTo
    {
        return $this->belongsTo(AssembledSet::class, 'assembled_set_id');
    }

    public function partUnit(): BelongsTo
    {
        return $this->belongsTo(PartUnit::class, 'part_unit_id');
    }
}
