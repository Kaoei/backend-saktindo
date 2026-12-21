<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPoPayment extends Model
{
    use HasFactory;

    public const CODE_PREFIX = 'PAY-AP';

    protected $table = 'supplier_po_payments';

    protected $fillable = [
        'supplier_po_id',
        'payment_number',
        'batch_code',
        'payment_date',
        'amount',
        'payment_method',
        'bank_name',
        'bank_account_number',
        'reference_number',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            if (empty($payment->payment_number)) {
                $payment->payment_number = self::generatePaymentNumber();
            }
            if (empty($payment->created_by) && auth()->check() && \Illuminate\Support\Facades\Schema::hasColumn('supplier_po_payments', 'created_by')) {
                $payment->created_by = (string) auth()->id();
            }
        });
    }

    /**
     * Generate a unified, sequential monthly AP payment number: PAY-AP-YYYYMM-XXXX.
     */
    public static function generatePaymentNumber(?CarbonInterface $date = null): string
    {
        $ym = ($date ?? now())->format('Ym');
        $prefix = self::CODE_PREFIX . '-' . $ym . '-';

        $existing = self::query()
            ->where('payment_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('payment_number');

        $maxSeq = 0;
        $regex = '/^' . preg_quote($prefix, '/') . '(\d+)$/';
        foreach ($existing as $num) {
            if (preg_match($regex, (string) $num, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        while (self::query()->where('payment_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Generate a unified, sequential monthly AP batch receipt code: BTH-AP-YYYYMM-XXXX.
     */
    public static function generateBatchCode(?CarbonInterface $date = null): string
    {
        $ym = ($date ?? now())->format('Ym');
        $prefix = 'BTH-AP-' . $ym . '-';

        $existing = self::query()
            ->where('batch_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('batch_code');

        $maxSeq = 0;
        $regex = '/^' . preg_quote($prefix, '/') . '(\d+)$/';
        foreach ($existing as $num) {
            if (preg_match($regex, (string) $num, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        while (self::query()->where('batch_code', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public function supplierPo(): BelongsTo
    {
        return $this->belongsTo(SupplierPO::class, 'supplier_po_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

