<?php

use App\Models\InBound;
use App\Models\OutBound;
use App\Models\StockMutation;
use App\Services\StockMutationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('stock_mutations')) {
            return;
        }

        // Sync existing inbound mutations: replace INB-**** with linked Supplier PO number
        if (Schema::hasTable('in_bounds')) {
            StockMutation::where('reference_type', 'inbound')
                ->whereNotNull('reference_id')
                ->chunkById(200, function ($mutations) {
                    $ids = $mutations->pluck('reference_id')->filter()->unique()->values()->all();
                    if (empty($ids)) {
                        return;
                    }

                    $inbounds = InBound::with('supplierPo')
                        ->whereIn('id', $ids)
                        ->get()
                        ->keyBy('id');

                    foreach ($mutations as $mut) {
                        $inb = $inbounds->get($mut->reference_id);
                        if (!$inb) {
                            continue;
                        }

                        $resolved = StockMutationService::resolveInboundReference($inb);
                        if ($resolved !== '' && $mut->reference_number !== $resolved) {
                            StockMutation::where('id', $mut->id)->update(['reference_number' => $resolved]);
                        }
                    }
                });
        }

        // Sync existing outbound mutations: replace OUT-**** / task ID with linked Sales Order number
        if (Schema::hasTable('out_bounds')) {
            StockMutation::where('reference_type', 'outbound')
                ->whereNotNull('reference_id')
                ->chunkById(200, function ($mutations) {
                    $ids = $mutations->pluck('reference_id')->filter()->unique()->values()->all();
                    if (empty($ids)) {
                        return;
                    }

                    $outbounds = OutBound::withTrashed()
                        ->with(['warehouseTask.salesOrder', 'warehouseTask.invoice.salesOrders'])
                        ->whereIn('id', $ids)
                        ->get()
                        ->keyBy('id');

                    foreach ($mutations as $mut) {
                        $out = $outbounds->get($mut->reference_id);
                        if (!$out) {
                            continue;
                        }

                        $resolved = StockMutationService::resolveOutboundReference($out);
                        if ($resolved !== '' && $mut->reference_number !== $resolved) {
                            StockMutation::where('id', $mut->id)->update(['reference_number' => $resolved]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // Data backfill migration — intentionally no destructive rollback.
    }
};
