<?php

namespace App\Models;

use App\Traits\HasCustomCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierProduct extends Model
{
    use HasFactory, HasCustomCode;

    public const CODE_PREFIX = 'SPR';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'supplier_id',
        'sku',
        'part_number',
        'item_name',
        'category',
        'sub_category',
        'brand',
        'unit',
        'last_purchase_price',
        'minimum_order_qty',
        'min_stock',
        'lead_time_days',
        'status',
        'notes',
    ];

    protected $casts = [
        'last_purchase_price' => 'decimal:2',
        'minimum_order_qty' => 'integer',
        'min_stock' => 'integer',
        'lead_time_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(function (SupplierProduct $product) {
            Supplier::syncBrand($product->brand);
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
    public function gudangProducts()
    {
        return $this->hasMany(
            GudangProduct::class,
            'supplier_product_id',
            'id'
        );
    }

    public function inbounds()
    {
        return $this->hasMany(
            InBound::class,
            'supplier_product_id',
            'id'
        );
    }

    public function getProductNameAttribute(): ?string
    {
        return $this->item_name;
    }
}

