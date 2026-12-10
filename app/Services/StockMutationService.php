<?php

namespace App\Services;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\OutBound;
use App\Models\StockMutation;
use App\Models\SupplierProduct;
use App\Models\WarehouseTask;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StockMutationService
{
    /**
     * Resolve display/stored reference number for an InBound mutation.
     * Prefers linked Supplier PO number (e.g. P-26/12/0013), then invoice_number, then InBound ID.
     */
    public static function resolveInboundReference(InBound $inbound): string
    {
        if (!$inbound->relationLoaded('supplierPo') && !empty($inbound->supplier_po_id)) {
            $inbound->load('supplierPo');
        }

        if (!empty($inbound->supplierPo?->po_number)) {
            return trim((string) $inbound->supplierPo->po_number);
        }

        if (!empty($inbound->invoice_number)) {
            return trim((string) $inbound->invoice_number);
        }

        if (str_contains(strtolower((string) ($inbound->notes ?? '')), 'saldo awal')) {
            return 'SALDO-AWAL';
        }

        return (string) $inbound->id;
    }

    /**
     * Resolve display/stored reference number for an OutBound mutation.
     * Prefers linked Sales Order number (e.g. SO-...), then Invoice number, then OutBound ID.
     */
    public static function resolveOutboundReference(OutBound $outBound, ?WarehouseTask $warehouseTask = null): string
    {
        $task = $warehouseTask;
        if (!$task) {
            if (!$outBound->relationLoaded('warehouseTask') && !empty($outBound->warehouse_task_id)) {
                $outBound->load(['warehouseTask.salesOrder', 'warehouseTask.invoice.salesOrders']);
            }
            $task = $outBound->warehouseTask;
        }

        if ($task) {
            if (!empty($task->sales_order_id)) {
                return trim((string) $task->sales_order_id);
            }

            if (!$task->relationLoaded('salesOrder') && !empty($task->sales_order_id)) {
                $task->load('salesOrder');
            }
            if (!empty($task->salesOrder?->id)) {
                return trim((string) $task->salesOrder->id);
            }

            if (!$task->relationLoaded('invoice') && !empty($task->invoice_id)) {
                $task->load('invoice.salesOrders');
            } elseif ($task->invoice && !$task->invoice->relationLoaded('salesOrders')) {
                $task->invoice->load('salesOrders');
            }

            if ($task->invoice && $task->invoice->salesOrders && $task->invoice->salesOrders->isNotEmpty()) {
                $soNumbers = $task->invoice->salesOrders
                    ->pluck('id')
                    ->filter()
                    ->unique()
                    ->values()
                    ->implode(', ');
                if ($soNumbers !== '') {
                    return $soNumbers;
                }
            }

            if (!empty($task->invoice?->invoice_number)) {
                return trim((string) $task->invoice->invoice_number);
            }
        }

        return (string) $outBound->id;
    }

    /**
     * Record a new stock mutation (inbound, outbound, adjustment, transfer, etc.)
     */
    public static function recordMutation(array $data): ?StockMutation
    {
        return DB::transaction(function () use ($data) {
            $supplierProductId = $data['supplier_product_id'];
            $supplierProduct = SupplierProduct::find($supplierProductId);
            if (!$supplierProduct) {
                return null;
            }

            $qtyIn = max(0, (int)($data['qty_in'] ?? 0));
            $qtyOut = max(0, (int)($data['qty_out'] ?? 0));
            $rackId = $data['rack_id'] ?? null;
            $gudangProductId = $data['gudang_product_id'] ?? null;
            $gudangType = $data['gudang_type'] ?? null;

            if ($gudangProductId && !$rackId) {
                $gp = GudangProduct::find($gudangProductId);
                if ($gp) {
                    $rackId = $gp->rack_id;
                    $gudangType = $gp->gudang_type;
                }
            }

            $unitCost = (float)($data['unit_cost'] ?? 0);
            if ($unitCost <= 0) {
                $unitCost = (float)$supplierProduct->last_purchase_price;
            }
            if ($unitCost <= 0 && $gudangProductId) {
                $gp = GudangProduct::find($gudangProductId);
                $unitCost = (float)($gp?->price ?? 0);
            }

            $qtyDiff = $qtyIn - $qtyOut;
            $totalCost = ($qtyIn > 0 ? $qtyIn : $qtyOut) * $unitCost;

            // Get previous latest balance for this product
            $lastMutation = StockMutation::where('supplier_product_id', $supplierProductId)
                ->orderBy('transaction_date', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            $prevBalance = $lastMutation ? (int)$lastMutation->balance : (int)$supplierProduct->gudangProducts()->sum('qty');
            $newBalance = $prevBalance + $qtyDiff;
            $balanceValue = $newBalance * $unitCost;

            // Previous balance for this specific rack if rack is specified
            $rackBalance = null;
            if ($rackId) {
                $lastRackMutation = StockMutation::where('supplier_product_id', $supplierProductId)
                    ->where('rack_id', $rackId)
                    ->orderBy('transaction_date', 'desc')
                    ->orderBy('id', 'desc')
                    ->first();
                $prevRackBal = $lastRackMutation && $lastRackMutation->rack_balance !== null
                    ? (int)$lastRackMutation->rack_balance
                    : (int)GudangProduct::where('supplier_product_id', $supplierProductId)->where('rack_id', $rackId)->sum('qty');
                $rackBalance = $prevRackBal + $qtyDiff;
            }

            $mutationCode = StockMutation::generateMutationCode();
            $txDate = $data['transaction_date'] ?? now();
            $isBackdated = $lastMutation && $lastMutation->transaction_date
                && strtotime((string) $txDate) < strtotime((string) $lastMutation->transaction_date);

            $created = StockMutation::create([
                'mutation_code'       => $mutationCode,
                'supplier_product_id' => $supplierProductId,
                'gudang_product_id'   => $gudangProductId,
                'rack_id'             => $rackId,
                'gudang_type'         => $gudangType,
                'transaction_date'    => $txDate,
                'mutation_type'       => $data['mutation_type'] ?? 'adjustment',
                'reference_type'      => $data['reference_type'] ?? null,
                'reference_id'        => $data['reference_id'] ?? null,
                'reference_number'    => $data['reference_number'] ?? null,
                'qty_in'              => $qtyIn,
                'qty_out'             => $qtyOut,
                'balance'             => $newBalance,
                'rack_balance'        => $rackBalance,
                'unit_cost'           => $unitCost,
                'total_cost'          => $totalCost,
                'balance_value'       => $balanceValue,
                'notes'               => $data['notes'] ?? null,
                'user_id'             => $data['user_id'] ?? (Auth::check() ? Auth::id() : null),
            ]);

            if ($isBackdated) {
                self::recalculateBalances($supplierProductId);
                $created->refresh();
            }

            return $created;
        });
    }

    /**
     * Recalculate and synchronize all chronological running balances for a product.
     */
    public static function recalculateBalances(string $supplierProductId): void
    {
        DB::transaction(function () use ($supplierProductId) {
            $mutations = StockMutation::where('supplier_product_id', $supplierProductId)
                ->orderBy('transaction_date', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $runningBalance = 0;
            $rackRunningBalances = [];

            foreach ($mutations as $mut) {
                $runningBalance += ((int) $mut->qty_in - (int) $mut->qty_out);

                $rackBal = null;
                if ($mut->rack_id) {
                    if (!isset($rackRunningBalances[$mut->rack_id])) {
                        $rackRunningBalances[$mut->rack_id] = 0;
                    }
                    $rackRunningBalances[$mut->rack_id] += ((int) $mut->qty_in - (int) $mut->qty_out);
                    $rackBal = $rackRunningBalances[$mut->rack_id];
                }

                $mut->balance = $runningBalance;
                $mut->rack_balance = $rackBal;
                $mut->balance_value = $runningBalance * (float)$mut->unit_cost;
                $mut->save();
            }
        });
    }

    /**
     * Remove duplicate synthetic "Auto Reconcile" inbound mutations when the same product
     * already has an `initial_stock` mutation with matching qty OR other mutations whose
     * chronological balance already matches current physical stock, then recalculate balances.
     */
    public static function deduplicateAutoReconcileInitialStock(): array
    {
        $removedIds = [];
        $affectedProductIds = [];

        DB::transaction(function () use (&$removedIds, &$affectedProductIds) {
            $autoReconcileMutations = StockMutation::where('reference_type', 'inbound')
                ->where('mutation_type', 'inbound')
                ->whereRaw("LOWER(COALESCE(notes, '')) LIKE ?", ['%auto reconcile%'])
                ->orderBy('id', 'asc')
                ->get();

            if ($autoReconcileMutations->isEmpty()) {
                return;
            }

            $productIds = $autoReconcileMutations->pluck('supplier_product_id')->unique()->values();
            $allMutsByProduct = StockMutation::whereIn('supplier_product_id', $productIds)
                ->orderBy('transaction_date', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->groupBy('supplier_product_id');

            $physicalByProduct = GudangProduct::whereIn('supplier_product_id', $productIds)
                ->select('supplier_product_id', DB::raw('COALESCE(SUM(qty), 0) as total_qty'))
                ->groupBy('supplier_product_id')
                ->pluck('total_qty', 'supplier_product_id');

            foreach ($autoReconcileMutations as $dup) {
                $spId = $dup->supplier_product_id;
                $allMuts = $allMutsByProduct->get($spId, collect());
                $otherMuts = $allMuts->filter(fn (StockMutation $m) => $m->id !== $dup->id && !in_array($m->id, $removedIds, true));

                if ($otherMuts->isEmpty()) {
                    continue;
                }

                // Case 1: Product already has an explicit initial_stock with identical qty_in
                $hasMatchingInitial = $otherMuts->contains(function (StockMutation $m) use ($dup) {
                    return $m->mutation_type === 'initial_stock' && (int) $m->qty_in === (int) $dup->qty_in;
                });

                // Case 2: Removing this synthetic Auto Reconcile row makes chronological balance match physical stock
                $physicalQty = (int) ($physicalByProduct[$spId] ?? 0);
                $balWithDup = self::simulateRunningBalance($allMuts->filter(fn ($m) => !in_array($m->id, $removedIds, true)));
                $balWithoutDup = self::simulateRunningBalance($otherMuts);
                $fixesMismatch = ($balWithDup !== $physicalQty) && ($balWithoutDup === $physicalQty);

                if ($hasMatchingInitial || $fixesMismatch) {
                    $removedIds[] = $dup->id;
                    $affectedProductIds[$spId] = true;
                    $dup->delete();
                }
            }

            foreach (array_keys($affectedProductIds) as $spId) {
                self::recalculateBalances($spId);
            }
        });

        return [
            'removed_count' => count($removedIds),
            'removed_ids'   => $removedIds,
            'affected_products' => array_keys($affectedProductIds),
        ];
    }

    /**
     * Simulate chronological signed running balance over an ordered collection of mutations.
     */
    public static function simulateRunningBalance(iterable $mutations, int $startingBalance = 0): int
    {
        $bal = $startingBalance;
        foreach ($mutations as $mut) {
            $bal += ((int) $mut->qty_in - (int) $mut->qty_out);
        }
        return $bal;
    }

    /**
     * Reconcile Kartu Stok running balances and Product catalog quantities against actual GudangProduct physical stock.
     * Idempotent: only adjusts products where chronological Kartu Stok balance != physical stock.
     */
    public static function reconcileWithPhysicalStock(): array
    {
        $stats = [
            'deduplicated' => 0,
            'adjusted_products' => 0,
            'catalog_synced' => 0,
            'details' => [],
        ];

        DB::transaction(function () use (&$stats) {
            $dedup = self::deduplicateAutoReconcileInitialStock();
            $stats['deduplicated'] = $dedup['removed_count'];

            $supplierProducts = SupplierProduct::with('gudangProducts')->get();
            $allMutsBySp = StockMutation::orderBy('transaction_date', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->groupBy('supplier_product_id');

            foreach ($supplierProducts as $sp) {
                $physicalQty = (int) $sp->gudangProducts->sum('qty');
                $muts = $allMutsBySp->get($sp->id, collect());
                $runningBal = self::simulateRunningBalance($muts);

                // Jangan menyuntikkan mutasi sintetis SYNC-RECONCILE secara otomatis karena mengubah
                // Kartu Stok tanpa sepengetahuan admin. Hanya buat Saldo Awal jika belum ada mutasi sama sekali
                // dan stok fisik > 0; selebihnya cukup hitung ulang saldo berjalan & laporkan selisihnya.
                if ($muts->isEmpty() && $physicalQty > 0) {
                    $primaryGp = $sp->gudangProducts->sortByDesc('qty')->first();
                    $unitCost = (float) $sp->last_purchase_price > 0
                        ? (float) $sp->last_purchase_price
                        : (float) ($primaryGp?->price ?? 0);

                    self::recordMutation([
                        'supplier_product_id' => $sp->id,
                        'gudang_product_id'   => $primaryGp?->id,
                        'rack_id'             => $primaryGp?->rack_id,
                        'gudang_type'         => $primaryGp?->gudang_type,
                        'transaction_date'    => $sp->created_at ?? now(),
                        'mutation_type'       => 'initial_stock',
                        'reference_type'      => 'manual',
                        'reference_number'    => 'SALDO-AWAL',
                        'qty_in'              => $physicalQty,
                        'qty_out'             => 0,
                        'unit_cost'           => $unitCost,
                        'notes'               => 'Saldo Awal Sistem',
                    ]);

                    self::recalculateBalances($sp->id);
                    $stats['adjusted_products']++;
                } elseif ($muts->isNotEmpty()) {
                    if ((int) $muts->last()->balance !== $runningBal) {
                        self::recalculateBalances($sp->id);
                    }
                    if ($runningBal !== $physicalQty) {
                        $stats['details'][] = [
                            'supplier_product_id' => $sp->id,
                            'sku' => $sp->sku,
                            'before' => $runningBal,
                            'after' => $physicalQty,
                            'diff' => $physicalQty - $runningBal,
                        ];
                    }
                }

                StockSyncService::syncProductCatalog($sp);
                $stats['catalog_synced']++;
            }
        });

        return $stats;
    }

    /**
     * Backfill historical movements from existing Inbound, Outbound, and GudangProduct records.
     * Idempotent: Only backfills records that have not been recorded yet.
     */
    public static function backfillHistoricalMovements(): array
    {
        $stats = [
            'initial_stock' => 0,
            'inbound'       => 0,
            'outbound'      => 0,
            'deduplicated'  => 0,
        ];

        DB::transaction(function () use (&$stats) {
            // 0. Clean up any previously duplicated Auto Reconcile inbound rows
            $dedup = self::deduplicateAutoReconcileInitialStock();
            $stats['deduplicated'] = $dedup['removed_count'];

            // 1. Existing stored InBound records
            $inbounds = InBound::with(['supplierProduct.gudangProducts', 'supplierPo'])->where('status', 'stored')->get();
            foreach ($inbounds as $inb) {
                if (!$inb->supplier_product_id) continue;

                $resolvedRef = self::resolveInboundReference($inb);
                $notesLower = strtolower((string) ($inb->notes ?? ''));
                $isInitialStockInbound = str_contains($notesLower, 'saldo awal')
                    || str_contains($notesLower, 'auto reconcile');

                $existingMutation = StockMutation::where('reference_type', 'inbound')
                    ->where('reference_id', $inb->id)
                    ->first();

                // Skip synthetic Saldo Awal / Auto Reconcile inbound if product already has ANY stock mutation
                if (!$existingMutation && $isInitialStockInbound) {
                    $hasAnyMutation = StockMutation::where('supplier_product_id', $inb->supplier_product_id)->exists();
                    if ($hasAnyMutation) {
                        continue;
                    }
                }

                if (!$existingMutation) {
                    $unitCost = (float)$inb->hpp > 0 ? (float)$inb->hpp : (float)($inb->supplierProduct?->last_purchase_price ?? 0);
                    $firstGp = $isInitialStockInbound
                        ? $inb->supplierProduct?->gudangProducts?->first()
                        : null;
                    StockMutation::create([
                        'mutation_code'       => StockMutation::generateMutationCode(),
                        'supplier_product_id' => $inb->supplier_product_id,
                        'rack_id'             => $firstGp?->rack_id,
                        'gudang_type'         => $firstGp?->gudang_type,
                        'transaction_date'    => $inb->received_date ? date('Y-m-d 09:00:00', strtotime($inb->received_date)) : $inb->created_at,
                        'mutation_type'       => $isInitialStockInbound ? 'initial_stock' : 'inbound',
                        'reference_type'      => 'inbound',
                        'reference_id'        => $inb->id,
                        'reference_number'    => $resolvedRef,
                        'qty_in'              => (int)$inb->qty_received,
                        'qty_out'             => 0,
                        'balance'             => 0, // Recalculated at the end
                        'unit_cost'           => $unitCost,
                        'total_cost'          => (int)$inb->qty_received * $unitCost,
                        'balance_value'       => 0,
                        'notes'               => $inb->notes ?: 'Pencatatan Barang Masuk',
                    ]);
                    $stats[$isInitialStockInbound ? 'initial_stock' : 'inbound']++;
                } elseif ($resolvedRef !== '' && $existingMutation->reference_number !== $resolvedRef) {
                    StockMutation::where('reference_type', 'inbound')
                        ->where('reference_id', $inb->id)
                        ->update(['reference_number' => $resolvedRef]);
                }
            }

            // 2. Existing OutBound records
            $outbounds = OutBound::with([
                'gudangProduct.supplierProduct',
                'warehouseTask.salesOrder',
                'warehouseTask.invoice.salesOrders',
            ])->get();
            foreach ($outbounds as $out) {
                $spId = $out->gudangProduct?->supplier_product_id;
                if (!$spId) continue;

                $refNum = self::resolveOutboundReference($out);

                $existingMutation = StockMutation::where('reference_type', 'outbound')
                    ->where('reference_id', $out->id)
                    ->first();

                if (!$existingMutation) {
                    $unitCost = (float)($out->gudangProduct?->price ?? 0);
                    if ($unitCost <= 0) {
                        $unitCost = (float)($out->gudangProduct?->supplierProduct?->last_purchase_price ?? 0);
                    }

                    StockMutation::create([
                        'mutation_code'       => StockMutation::generateMutationCode(),
                        'supplier_product_id' => $spId,
                        'gudang_product_id'   => $out->gudang_product_id,
                        'rack_id'             => $out->gudangProduct?->rack_id,
                        'gudang_type'         => $out->gudangProduct?->gudang_type,
                        'transaction_date'    => $out->outbound_date ? date('Y-m-d 14:00:00', strtotime($out->outbound_date)) : $out->created_at,
                        'mutation_type'       => 'outbound',
                        'reference_type'      => 'outbound',
                        'reference_id'        => $out->id,
                        'reference_number'    => $refNum,
                        'qty_in'              => 0,
                        'qty_out'             => (int)$out->qty,
                        'balance'             => 0,
                        'unit_cost'           => $unitCost,
                        'total_cost'          => (int)$out->qty * $unitCost,
                        'balance_value'       => 0,
                        'notes'               => $out->note ?: 'Pencatatan Barang Keluar (Outbound)',
                    ]);
                    $stats['outbound']++;
                } elseif ($refNum !== '' && $existingMutation->reference_number !== $refNum) {
                    StockMutation::where('reference_type', 'outbound')
                        ->where('reference_id', $out->id)
                        ->update(['reference_number' => $refNum]);
                }
            }

            // 3. For any product that has GudangProduct with stock but no mutations yet, create Initial Stock
            $supplierProducts = SupplierProduct::with('gudangProducts')->get();
            foreach ($supplierProducts as $sp) {
                $hasMutations = StockMutation::where('supplier_product_id', $sp->id)->exists();
                if (!$hasMutations) {
                    $totalPhysicalStock = (int)$sp->gudangProducts->sum('qty');
                    if ($totalPhysicalStock > 0) {
                        $unitCost = (float)$sp->last_purchase_price > 0 ? (float)$sp->last_purchase_price : (float)($sp->gudangProducts->first()?->price ?? 0);
                        StockMutation::create([
                            'mutation_code'       => StockMutation::generateMutationCode(),
                            'supplier_product_id' => $sp->id,
                            'rack_id'             => $sp->gudangProducts->first()?->rack_id,
                            'gudang_type'         => $sp->gudangProducts->first()?->gudang_type,
                            'transaction_date'    => $sp->created_at ?? now()->subDays(30),
                            'mutation_type'       => 'initial_stock',
                            'reference_type'      => 'manual',
                            'reference_number'    => 'SALDO-AWAL',
                            'qty_in'              => $totalPhysicalStock,
                            'qty_out'             => 0,
                            'balance'             => $totalPhysicalStock,
                            'unit_cost'           => $unitCost,
                            'total_cost'          => $totalPhysicalStock * $unitCost,
                            'balance_value'       => $totalPhysicalStock * $unitCost,
                            'notes'               => 'Saldo Awal Sistem',
                        ]);
                        $stats['initial_stock']++;
                    }
                }

                // Recalculate this product's running balance
                self::recalculateBalances($sp->id);
            }
        });

        return $stats;
    }
}
