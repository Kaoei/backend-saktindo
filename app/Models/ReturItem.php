<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturItem extends Model
{
    use HasFactory;

    public const CONDITION_GOOD = 'good';
    public const CONDITION_DAMAGED = 'damaged';

    protected $table = 'retur_items';

    protected $fillable = [
        'retur_id',
        'supplier_product_id',
        'product_code',
        'product_name',
        'unit',
        'qty',
        'condition',
        'rack_id',
        'unit_price',
        'subtotal',
        'reason',
    ];

    protected $casts = [
        'qty' => 'integer',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function retur(): BelongsTo
    {
        return $this->belongsTo(Retur::class, 'retur_id', 'id');
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class, 'supplier_product_id', 'id');
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rak::class, 'rack_id', 'rak_kode');
    }

    public function getConditionLabelAttribute(): string
    {
        return $this->condition === self::CONDITION_DAMAGED
            ? 'Rusak / Reject'
            : 'Baik / Layak Jual';
    }
}
