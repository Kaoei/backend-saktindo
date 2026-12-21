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
        'batch_code',
        'payment_date',
        'method',
        'receiving_account',
        'bank_name',
        'giro_number',
        'giro_due_date',
        'giro_status',
        'amount',
        'cash_received',
        'change_amount',
        'reference_number',
        'notes',
        'is_checked',
        'checked_at',
        'checked_by',
        'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'giro_due_date' => 'date',
        'amount' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'is_checked' => 'boolean',
        'checked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            if (empty($payment->payment_number)) {
                $payment->payment_number = self::generatePaymentNumber();
            }
            if (empty($payment->created_by) && auth()->check() && \Illuminate\Support\Facades\Schema::hasColumn('invoice_payments', 'created_by')) {
                $payment->created_by = (string) auth()->id();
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

    /**
     * Generate a unified, sequential monthly AR batch receipt code: BTH-AR-YYYYMM-XXXX.
     */
    public static function generateBatchCode(?CarbonInterface $date = null): string
    {
        $ym = ($date ?? now())->format('Ym');
        $prefix = 'BTH-AR-' . $ym . '-';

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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Calculate exact AR payment booking, cash received, and cash change using arbitrary-precision BCMath.
     *
     * For cash payments (without explicit overpayment rounding), customers may tender more cash than the
     * remaining invoice balance (e.g. Rp 50.000 for a Rp 30.000 invoice). The booked `amount` is capped at
     * the net amount due (Rp 30.000) so AR balances and cash settlement reports remain accurate, while
     * `cash_received` (Rp 50.000) and `change_amount` (Rp 20.000) are preserved for receipts and audit logs.
     *
     * @return array{
     *     booked_amount: string,
     *     settled_delta: string,
     *     cash_received: ?string,
     *     change_amount: ?string,
     *     exceeds_limit: bool,
     *     max_allowed: string
     * }
     */
    public static function calculateCashSettlement(
        string|int|float $inputAmount,
        string|int|float $outstandingAmount,
        string $method,
        string $roundingType = 'none',
        string|int|float $roundingAmount = 0
    ): array {
        $toDec = static function (string|int|float $value): string {
            if (is_string($value)) {
                $clean = trim($value);
                if (preg_match('/^-?\d+(\.\d{1,2})?$/', $clean) === 1) {
                    return bcadd($clean, '0', 2);
                }
            }

            return number_format(round((float) $value, 2), 2, '.', '');
        };

        $input = $toDec($inputAmount);
        if (bccomp($input, '0.00', 2) < 0) {
            $input = '0.00';
        }

        $outstanding = $toDec($outstandingAmount);
        if (bccomp($outstanding, '0.00', 2) < 0) {
            $outstanding = '0.00';
        }

        $rounding = $roundingType === 'none' ? '0.00' : $toDec($roundingAmount);
        if (bccomp($rounding, '0.00', 2) < 0) {
            $rounding = '0.00';
        }

        $tolerance = '0.01';

        if ($method === 'cash' && $roundingType !== 'overpayment') {
            if ($roundingType === 'underpayment') {
                if (bccomp($rounding, bcadd($outstanding, $tolerance, 2), 2) > 0) {
                    return [
                        'booked_amount' => $input,
                        'settled_delta' => bcadd($input, $rounding, 2),
                        'cash_received' => $input,
                        'change_amount' => '0.00',
                        'exceeds_limit' => true,
                        'max_allowed' => $outstanding,
                    ];
                }

                $netDue = bcsub($outstanding, $rounding, 2);
                if (bccomp($netDue, '0.00', 2) < 0) {
                    $netDue = '0.00';
                }
            } else {
                $netDue = $outstanding;
            }

            if (bccomp($input, $netDue, 2) > 0) {
                $bookedAmount = $netDue;
                $changeAmount = bcsub($input, $bookedAmount, 2);
            } else {
                $bookedAmount = $input;
                $changeAmount = '0.00';
            }

            $settledDelta = $roundingType === 'underpayment'
                ? bcadd($bookedAmount, $rounding, 2)
                : $bookedAmount;

            return [
                'booked_amount' => $bookedAmount,
                'settled_delta' => $settledDelta,
                'cash_received' => $input,
                'change_amount' => $changeAmount,
                'exceeds_limit' => false,
                'max_allowed' => $outstanding,
            ];
        }

        $effectiveSettlement = $roundingType === 'underpayment'
            ? bcadd($input, $rounding, 2)
            : $input;

        $maxAllowed = $roundingType === 'overpayment'
            ? bcadd($outstanding, $rounding, 2)
            : $outstanding;

        $exceedsLimit = bccomp($effectiveSettlement, bcadd($maxAllowed, $tolerance, 2), 2) > 0;

        $settledDelta = $roundingType === 'underpayment'
            ? bcadd($input, $rounding, 2)
            : (bccomp($input, $outstanding, 2) > 0 ? $outstanding : $input);

        return [
            'booked_amount' => $input,
            'settled_delta' => $settledDelta,
            'cash_received' => $method === 'cash' ? $input : null,
            'change_amount' => $method === 'cash' ? '0.00' : null,
            'exceeds_limit' => $exceedsLimit,
            'max_allowed' => $maxAllowed,
        ];
    }
}
