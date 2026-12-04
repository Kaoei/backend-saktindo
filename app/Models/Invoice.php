<?php

namespace App\Models;

use App\Traits\HasCustomCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use HasFactory, HasCustomCode;

    public const CODE_PREFIX = 'INV';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'sales_order_id',
        'invoice_number',
        'invoice_type',
        'tax_type',
        'faktur_number',
        'faktur_checked',
        'faktur_checked_at',
        'transferred_from_invoice_id',
        'transferred_from_invoice_number',
        'transferred_from_invoice_numbers',
        'transferred_to_invoice_id',
        'transferred_to_invoice_number',
        'transfer_reason',
        'transferred_at',
        'transferred_by',
        'merged_into_invoice_id',
        'invoice_date',
        'due_date',
        'status',
        'is_revised',
        'revision_count',
        'revised_at',
        'revised_by',
        'revision_note',
        'subtotal',
        'tax_amount',
        'grand_total',
        'paid_amount',
        'outstanding_amount',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'faktur_checked' => 'boolean',
        'faktur_checked_at' => 'datetime',
        'transferred_at' => 'datetime',
        'is_revised' => 'boolean',
        'revision_count' => 'integer',
        'revised_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
    ];

    /**
     * Tandai invoice sebagai sudah diubah/direvisi beserta metadata audit.
     */
    public function markAsRevised(string $note, ?string $by = null): void
    {
        $this->update([
            'is_revised' => true,
            'revision_count' => ((int) ($this->revision_count ?? 0)) + 1,
            'revised_at' => now(),
            'revised_by' => $by ?: (auth()->user()?->name ?? 'Admin'),
            'revision_note' => $note,
        ]);
    }

    /**
     * Ambil daftar lengkap nomor invoice asal pemindahan/penggabungan.
     */
    public function getTransferredFromDisplayAttribute(): ?string
    {
        return $this->transferred_from_invoice_numbers ?: $this->transferred_from_invoice_number;
    }

    public function transferredFromInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferred_from_invoice_id');
    }

    public function transferredToInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferred_to_invoice_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function salesOrders(): BelongsToMany
    {
        return $this->belongsToMany(SalesOrder::class, 'invoice_sales_orders');
    }

    public function deliveryNote(): HasOne
    {
        return $this->hasOne(DeliveryNote::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function warehouseTask(): HasOne
    {
        return $this->hasOne(WarehouseTask::class);
    }
}
