<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sales_order_id',
        'product_code',
        'product_name',
        'rack_id',
        'unit',
        'quantity',
        'delivered_qty',
        'available_stock',
        'unit_price',
        'inclusive_unit_price',
        'discount',
        'discount_1',
        'discount_2',
        'discount_3',
        'discount_4',
        'line_total',
        'stock_status',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'delivered_qty' => 'decimal:2',
        'available_stock' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'inclusive_unit_price' => 'decimal:2',
        'discount' => 'decimal:2',
        'discount_1' => 'decimal:2',
        'discount_2' => 'decimal:2',
        'discount_3' => 'decimal:2',
        'discount_4' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rak::class, 'rack_id', 'rak_kode');
    }

    public function deliveryNoteItems()
    {
        return $this->hasMany(DeliveryNoteItem::class);
    }
}
