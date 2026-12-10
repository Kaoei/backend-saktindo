<?php

namespace App\Models;

use App\Traits\HasCustomCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    use HasFactory, HasCustomCode;

    public const CODE_PREFIX = 'PAY';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'invoice_id',
        'payment_number',
        'payment_date',
        'method',
        'receiving_account',
        'bank_name',
        'giro_number',
        'giro_due_date',
        'giro_status',
        'amount',
        'reference_number',
        'notes',
        'is_checked',
        'checked_at',
        'checked_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'giro_due_date' => 'date',
        'amount' => 'decimal:2',
        'is_checked' => 'boolean',
        'checked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            if (empty($payment->payment_number)) {
                $payment->payment_number = self::generatePaymentNumber();
            }
        });
    }

    /**
     * Generate a unified, sequential monthly AR payment number: PAY-YYYYMM-XXXX.
     * Shared across Sales & Invoice, Finance AR, and Finance Batch Settlement.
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
