<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseTask extends Model
{
    use SoftDeletes;

    protected $table = 'warehouse_tasks';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'sales_order_id',
        'invoice_id',
        'toko',
        'task_type',
        'assigned_to',
        'status',
        'note',
        'is_checked_by_admin',
        'checked_by_admin_at',
    ];

    protected $casts = [
        'is_checked_by_admin' => 'boolean',
        'checked_by_admin_at' => 'datetime',
    ];

    public static function generateId()
    {
        $last = self::withTrashed()
            ->select('id')
            ->orderByDesc('id')
            ->first();

        if (!$last) {
            return 'WTASK-000001';
        }

        $number = (int) str_replace('WTASK-', '', $last->id);

        return 'WTASK-' . str_pad(
            $number + 1,
            6,
            '0',
            STR_PAD_LEFT
        );
    }

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id', 'id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'id');
    }

    public function getOrderedItemsAttribute()
    {
        if ($this->salesOrder && $this->salesOrder->items && $this->salesOrder->items->isNotEmpty()) {
            return $this->salesOrder->items;
        }

        if ($this->invoice && $this->invoice->salesOrders && $this->invoice->salesOrders->isNotEmpty()) {
            return $this->invoice->salesOrders->flatMap(function ($so) {
                return $so->items;
            });
        }

        return collect();
    }

    public function getSoCreatorNameAttribute(): ?string
    {
        if ($this->salesOrder && $this->salesOrder->creator) {
            return $this->salesOrder->creator->name;
        }

        if ($this->invoice && $this->invoice->salesOrders) {
            foreach ($this->invoice->salesOrders as $so) {
                if ($so->creator) {
                    return $so->creator->name;
                }
            }
        }

        return null;
    }
}