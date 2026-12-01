<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class Product extends Model
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'code',
        'name',
    ];

    public function partUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class, 'allocated_product_id');
    }
}
