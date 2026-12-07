<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'inventory_id',
        'product_id',
        'theoretical_quantity',
        'counted_quantity',
        'gap',
        'unit_cost',
        'gap_value',
        'notes',
    ];

    protected $casts = [
        'theoretical_quantity' => 'integer',
        'counted_quantity' => 'integer',
        'gap' => 'integer',
        'unit_cost' => 'integer',
        'gap_value' => 'integer',
    ];

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
