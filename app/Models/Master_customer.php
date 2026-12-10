<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Master_customer extends Model
{
    protected $table = 'master_customers';
    public $incrementing = false;

    protected $keyType = 'string';

    public static function generateId(): string
    {
        return \App\Http\Controllers\masterCustomerController::generateId();
    }

    protected static function booted(): void
    {
        static::creating(function ($customer) {
            if (empty($customer->id)) {
                $customer->id = static::generateId();
            }
        });
    }

    protected $fillable = [
        'id',
        'nama_customer',
        'nama_pic',
        'nomor_hp',
        'email',
        'alamat',
        'kota',
        'npwp',
        'tipe_customer',
        'termin',
        'limit_piutang',
    ];

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class, 'customer_id');
    }

    /**
     * Get unpaid / partial invoices query for this customer
     */
    public function getUnpaidInvoicesQuery()
    {
        $customerId = $this->id;
        $customerName = $this->nama_customer;

        return Invoice::query()
            ->where('status', '!=', 'paid')
            ->where(function ($q) {
                $q->where('outstanding_amount', '>', 0)
                  ->orWhereNull('outstanding_amount');
            })
            ->where(function ($q) use ($customerId, $customerName) {
                $q->whereHas('salesOrder', function ($soQ) use ($customerId, $customerName) {
                    $soQ->where('customer_id', $customerId)
                        ->orWhere('customer_name', $customerName);
                })->orWhereHas('salesOrders', function ($soQ) use ($customerId, $customerName) {
                    $soQ->where('customer_id', $customerId)
                        ->orWhere('customer_name', $customerName);
                });
            });
    }

    public function getUnpaidInvoicesAttribute()
    {
        return $this->getUnpaidInvoicesQuery()->latest('invoice_date')->get();
    }

    public function getUnpaidInvoicesCountAttribute(): int
    {
        return $this->getUnpaidInvoicesQuery()->count();
    }

    public function getUnpaidInvoicesTotalAttribute(): float
    {
        return (float) $this->getUnpaidInvoicesQuery()->sum('outstanding_amount');
    }

    /**
     * Evaluate customer credit block strictly by overdue due date and credit limit (NOT invoice count).
     */
    public function getCreditBlockReason(float $newOrderAmount = 0): ?string
    {
        if (self::isWalkInCustomerName($this->nama_customer)) {
            return null;
        }

        $unpaidInvoices = $this->getUnpaidInvoicesQuery()
            ->where('status', '!=', 'cancelled')
            ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'outstanding_amount']);

        if ($unpaidInvoices->isEmpty()) {
            $limit = (float) ($this->limit_piutang ?? 0);
            if ($limit > 0 && $newOrderAmount > ($limit + 0.01)) {
                return 'Nominal pesanan (Rp ' . number_format($newOrderAmount, 0, ',', '.') . ') melebihi limit piutang customer ' . $this->nama_customer . ' (Rp ' . number_format($limit, 0, ',', '.') . ').';
            }
            return null;
        }

        // 1. Check Overdue (Jatuh Tempo)
        $terminDays = 0;
        if (!empty($this->termin) && preg_match('/(\d+)/', (string) $this->termin, $m)) {
            $terminDays = (int) $m[1];
        }

        $today = now()->startOfDay();
        foreach ($unpaidInvoices as $inv) {
            $effectiveDue = null;
            if (!empty($inv->due_date)) {
                $effectiveDue = \Carbon\Carbon::parse($inv->due_date)->startOfDay();
            } elseif ($terminDays > 0 && !empty($inv->invoice_date)) {
                $effectiveDue = \Carbon\Carbon::parse($inv->invoice_date)->addDays($terminDays)->startOfDay();
            }

            if ($effectiveDue && $effectiveDue->lt($today)) {
                return 'Customer ' . $this->nama_customer . ' memiliki tagihan lewat jatuh tempo (' . ($inv->invoice_number ?: $inv->id) . ', jatuh tempo ' . $effectiveDue->format('d/m/Y') . '). Lunasi terlebih dahulu atau hubungi Super Admin.';
            }
        }

        // 2. Check Credit Limit (Limit Piutang)
        $limit = (float) ($this->limit_piutang ?? 0);
        if ($limit > 0) {
            $currentOutstanding = (float) $unpaidInvoices->sum('outstanding_amount');
            if (($currentOutstanding + $newOrderAmount) > ($limit + 0.01)) {
                return 'Total piutang customer ' . $this->nama_customer . ' (Rp ' . number_format($currentOutstanding, 0, ',', '.') . ' + pesanan Rp ' . number_format($newOrderAmount, 0, ',', '.') . ') melebihi limit piutang Rp ' . number_format($limit, 0, ',', '.') . '.';
            }
        }

        return null;
    }

    public static function isWalkInCustomerName(?string $name): bool
    {
        $normalized = strtoupper(trim((string) $name));
        if ($normalized === '') {
            return false;
        }

        if (str_contains($normalized, 'WALK IN') || str_contains($normalized, 'WALK-IN') || str_contains($normalized, 'WALKIN')) {
            return true;
        }

        foreach (['CASH', 'UMUM', 'TUNAI', 'CUSTOMER GENERAL'] as $keyword) {
            if ($normalized === $keyword || str_starts_with($normalized, $keyword . ' ')) {
                return true;
            }
        }

        return false;
    }
}

