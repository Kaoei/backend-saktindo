<?php

namespace App\Models;

use App\Traits\HasCustomCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Retur extends Model
{
    use HasFactory, HasCustomCode;

    public const CODE_PREFIX = 'RET';

    public const TYPE_SALES = 'sales';
    public const TYPE_PURCHASE = 'purchase';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'retur_type',
        'sales_order_id',
        'supplier_po_id',
        'supplier_id',
        'customer_id',
        'party_name',
        'reference_number',
        'return_date',
        'received_date',
        'status',
        'total_amount',
        'stock_synced',
        'created_by',
        'pic_name',
        'notes',
    ];

    protected $casts = [
        'return_date' => 'date',
        'received_date' => 'date',
        'total_amount' => 'decimal:2',
        'stock_synced' => 'boolean',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id', 'id');
    }

    public function supplierPo(): BelongsTo
    {
        return $this->belongsTo(SupplierPO::class, 'supplier_po_id', 'id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Master_customer::class, 'customer_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturItem::class, 'retur_id', 'id');
    }

    public function getIsPurchaseAttribute(): bool
    {
        return ($this->retur_type ?: self::TYPE_SALES) === self::TYPE_PURCHASE;
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->is_purchase ? 'Retur Pembelian (Supplier)' : 'Retur Penjualan (Customer)';
    }

    public function getPartyDisplayNameAttribute(): string
    {
        if (!empty($this->party_name)) {
            return (string) $this->party_name;
        }
        if ($this->is_purchase) {
            return (string) ($this->supplier?->name ?: $this->supplierPo?->supplier?->name ?: '-');
        }
        return (string) ($this->salesOrder?->customer_name ?: $this->customer?->nama_customer ?: '-');
    }

    public function getReferenceDisplayAttribute(): string
    {
        if (!empty($this->reference_number)) {
            return (string) $this->reference_number;
        }
        if ($this->is_purchase) {
            return (string) ($this->supplierPo?->po_number ?: $this->supplier_po_id ?: 'Non-PO');
        }
        return (string) ($this->sales_order_id ?: '-');
    }

    public function getPicDisplayNameAttribute(): string
    {
        return trim((string) ($this->pic_name ?: ($this->creator?->name ?: ''))) ?: '-';
    }

    public function getTotalQtyAttribute(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('qty');
        }
        return (int) $this->items()->sum('qty');
    }
}
