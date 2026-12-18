<?php

namespace App\Models;

use App\Traits\HasCustomCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesOrder extends Model
{
    use HasFactory, HasCustomCode;

    public const CODE_PREFIX = 'SO';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'customer_id',
        'created_by',
        'invoice_id',
        'customer_name',
        'customer_po_number',
        'po_date',
        'order_date',
        'sales_type',
        'faktur_number',
        'toko',
        'jenis_invoice',
        'order_status',
        'is_pre_order',
        'pre_order_eta',
        'dp_amount',
        'dp_paid',
        'dp_status',
        'pre_order_notes',
        'stock_status',
        'warehouse_task_reference',
        'notes',
        'transfer_reason',
        'transferred_at',
        'transferred_by',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'is_tax_inclusive',
        'grand_total',
    ];

    protected $casts = [
        'po_date' => 'date',
        'order_date' => 'date',
        'pre_order_eta' => 'date',
        'is_pre_order' => 'boolean',
        'is_tax_inclusive' => 'boolean',
        'transferred_at' => 'datetime',
        'dp_amount' => 'decimal:2',
        'dp_paid' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    public function proformaInvoice(): HasOne
    {
        return $this->hasOne(ProformaInvoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Master_customer::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'invoice_sales_orders');
    }

    public function warehouseTask(): HasOne
    {
        return $this->hasOne(WarehouseTask::class);
    }

    public function getInvoiceRecordAttribute()
    {
        if ($this->invoice) {
            return $this->invoice;
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('invoice_sales_orders')) {
                $inv = $this->invoices->first();
                if ($inv) {
                    return $inv;
                }
            }
        } catch (\Throwable $e) {
        }

        return Invoice::where('sales_order_id', $this->id)->first();
    }

    public function getInvoicesCollectionAttribute()
    {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('invoice_sales_orders')) {
                $invs = $this->invoices;
                if ($invs && $invs->count() > 0) {
                    return $invs;
                }
            }
        } catch (\Throwable $e) {
        }

        return $this->invoice ? collect([$this->invoice]) : collect();
    }
}