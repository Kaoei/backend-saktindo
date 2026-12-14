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
     * Customer credit blocking is disabled — all customers are allowed to create orders/invoices.
     */
    public function getCreditBlockReason(float $newOrderAmount = 0): ?string
    {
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

