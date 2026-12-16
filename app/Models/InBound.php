<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InBound extends Model
{
    protected $table = 'in_bounds';

protected $primaryKey = 'id';
public $incrementing = false;
protected $keyType = 'string';

protected $fillable = [
    'id',
    'supplier_id',
    'supplier_product_id',
    'qty_received',
    'qty_allocated',
    'qty_damaged',
    'qty_missing',
    'hpp',
    'supplier_po_id',
    'invoice_number',
    'received_date',
    'status',
    'is_checked',
    'checked_at',
    'checked_by',
    'created_by',
    'pic_name',
    'notes',
]; 

protected $casts = [
    'qty_received' => 'integer',
    'qty_allocated' => 'integer',
    'qty_damaged' => 'integer',
    'qty_missing' => 'integer',
    'hpp' => 'decimal:2',
    'is_checked' => 'boolean',
    'checked_at' => 'datetime',
];

public function getRemainingQtyAttribute()
{
    return max(0, (int)$this->qty_received - (int)($this->qty_allocated ?? 0));
} 
    public static function generateId()
    {
        $last = self::orderBy('id', 'desc')->first();

        if (!$last) {
            return 'INB-000001';
        }

        $number = (int) substr($last->id, 4);

        return 'INB-' . str_pad($number + 1, 6, '0', STR_PAD_LEFT);
    }


public function supplier()
{
    return $this->belongsTo(Supplier::class);
}

public function creator()
{
    return $this->belongsTo(User::class, 'created_by');
}

public function getPicDisplayNameAttribute(): string
{
    return trim((string) ($this->pic_name ?: ($this->creator?->name ?: ''))) ?: '-';
}

public function supplierProduct()
{
    return $this->belongsTo(SupplierProduct::class);
}

    public function supplierPo()
    {
        return $this->belongsTo(SupplierPO::class, 'supplier_po_id', 'id');
    }

    /**
     * Scope Barang Masuk yang belum tertaut ke PO (Non-PO) dan layak ditautkan saat membuat PO.
     * Mengecualikan data batal, qty 0, serta data Saldo Awal / Auto Reconcile / Import Excel / Migrasi.
     */
    public function scopeUnlinkedForPo($query)
    {
        return $query
            ->whereNull('supplier_po_id')
            ->where('status', '!=', 'cancelled')
            ->where('qty_received', '>', 0)
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere(function ($sub) {
                        $sub->where('notes', 'not like', '%Saldo Awal%')
                            ->where('notes', 'not like', '%Auto Reconcile%')
                            ->where('notes', 'not like', '%Import Excel%')
                            ->where('notes', 'not like', '%Migrasi%');
                    });
            });
    }

    public function isEligibleForPoLink(): bool
    {
        if (!empty($this->supplier_po_id) || $this->status === 'cancelled' || (int) $this->qty_received <= 0) {
            return false;
        }

        $notesLower = strtolower((string) ($this->notes ?? ''));
        foreach (['saldo awal', 'auto reconcile', 'import excel', 'migrasi'] as $excluded) {
            if (str_contains($notesLower, $excluded)) {
                return false;
            }
        }

        return true;
    }
}
