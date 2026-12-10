<?php

namespace App\Http\Controllers;

use App\Models\OutBound;
use App\Models\WarehouseTask;
use App\Models\GudangProduct;
use App\Services\StockSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OutBoundController extends Controller
{
    public function index()
    {
        $outBounds = OutBound::with([
            'warehouseTask.salesOrder.creator',
            'warehouseTask.invoice.salesOrders.creator',
            'gudangProduct.supplierProduct',
            'gudangProduct.rack'
        ])->latest()->get();

        $recordedTaskIds = $outBounds->pluck('warehouse_task_id')->filter()->unique()->all();

        $taskOutbounds = WarehouseTask::with([
            'salesOrder.items',
            'salesOrder.creator',
            'invoice.salesOrders.items',
            'invoice.salesOrders.creator',
            'invoice.deliveryNote',
        ])
            ->whereIn('status', ['process', 'completed'])
            ->when(!empty($recordedTaskIds), fn ($q) => $q->whereNotIn('id', $recordedTaskIds))
            ->latest()
            ->get();

        return view('outbound.index', compact('outBounds', 'taskOutbounds'));
    }

    public function create(WarehouseTask $warehouseTask)
    {
        $warehouseTask->load(['salesOrder', 'invoice']);

        $gudangProducts = GudangProduct::with([
            'supplierProduct',
            'rack'
        ])
        ->where('qty', '>', 0)
        ->get();

        return view('outbound.create', compact(
            'warehouseTask',
            'gudangProducts'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'warehouse_task_id' => 'required|exists:warehouse_tasks,id',
            'gudang_product_id' => 'required|exists:gudang_products,id',
            'qty' => 'required|integer|min:1',
            'outbound_date' => 'required|date',
            'delivery_type' => 'required|in:full,partial',
            'note' => 'nullable|string',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $gudangProduct = GudangProduct::findOrFail($request->gudang_product_id);

                $warehouseTask = WarehouseTask::with(['salesOrder', 'invoice.salesOrders'])
                    ->find($request->warehouse_task_id);

                $alreadyDeductedBySo = false;
                if (!empty($warehouseTask?->sales_order_id)) {
                    $alreadyDeductedBySo = \App\Models\StockMutation::where('reference_type', 'sales_order')
                        ->where('reference_id', $warehouseTask->sales_order_id)
                        ->where('supplier_product_id', $gudangProduct->supplier_product_id)
                        ->exists();
                }

                if (!$alreadyDeductedBySo && $request->qty > $gudangProduct->qty) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'qty' => "Qty keluar ({$request->qty}) melebihi stok gudang yang tersedia ({$gudangProduct->qty})."
                    ]);
                }

                $outBound = OutBound::create([
                    'id' => OutBound::generateId(),
                    'warehouse_task_id' => $request->warehouse_task_id,
                    'gudang_product_id' => $request->gudang_product_id,
                    'qty' => $request->qty,
                    'outbound_date' => $request->outbound_date,
                    'delivery_type' => $request->delivery_type,
                    'status' => 'completed',
                    'note' => $request->note,
                ]);

                if (!$alreadyDeductedBySo) {
                    $gudangProduct->update([
                        'qty' => $gudangProduct->qty - $request->qty,
                    ]);

                    try {
                        \App\Services\StockMutationService::recordMutation([
                            'supplier_product_id' => $gudangProduct->supplier_product_id,
                            'gudang_product_id'   => $gudangProduct->id,
                            'rack_id'             => $gudangProduct->rack_id,
                            'gudang_type'         => $gudangProduct->gudang_type,
                            'transaction_date'    => $request->outbound_date ? date('Y-m-d H:i:s', strtotime($request->outbound_date)) : now(),
                            'mutation_type'       => 'outbound',
                            'reference_type'      => 'outbound',
                            'reference_id'        => $outBound->id,
                            'reference_number'    => \App\Services\StockMutationService::resolveOutboundReference($outBound, $warehouseTask),
                            'qty_in'              => 0,
                            'qty_out'             => (int)$request->qty,
                            'unit_cost'           => (float)$gudangProduct->price,
                            'notes'               => $request->note ?: 'Pengeluaran Barang (Outbound)',
                        ]);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to record stock mutation for outbound: ' . $e->getMessage());
                    }
                }

                WarehouseTask::where('id', $request->warehouse_task_id)
                    ->update([
                        'status' => 'completed',
                    ]);

                $warehouseTask?->salesOrder?->update([
                    'order_status' => 'delivered',
                ]);

                if ($gudangProduct->supplierProduct) {
                    StockSyncService::syncProductCatalog($gudangProduct->supplierProduct);
                }
            });

            return redirect()
                ->route('outbound.index')
                ->with('success', 'Outbound berhasil dibuat dan stok berhasil dikurangi.');
        } catch (\Illuminate\Validation\ValidationException $ve) {
            throw $ve;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal membuat Outbound'));
        }
    }

    public function print(OutBound $outBound)
    {
        $outBound->load([
            'warehouseTask.salesOrder.creator',
            'warehouseTask.invoice.salesOrders.creator',
            'warehouseTask.invoice.deliveryNote',
            'gudangProduct.supplierProduct',
            'gudangProduct.rack',
        ]);

        $pdf = Pdf::loadView(
            'outbound.print',
            compact('outBound')
        );

        return $pdf->download(
            'Outbound-' . $outBound->id . '.pdf'
        );
    }

    public function destroy(OutBound $outBound)
    {
        try {
            DB::transaction(function () use ($outBound) {
                $gudangProduct = $outBound->gudangProduct;
                $qty = $outBound->qty;

                $hadOutboundMutation = \App\Models\StockMutation::where('reference_type', 'outbound')
                    ->where('reference_id', $outBound->id)
                    ->exists();

                if ($gudangProduct && $hadOutboundMutation) {
                    $gudangProduct->increment('qty', $qty);
                    if ($gudangProduct->supplierProduct) {
                        StockSyncService::syncProductCatalog($gudangProduct->supplierProduct);
                    }

                    try {
                        $resolvedRef = \App\Services\StockMutationService::resolveOutboundReference($outBound);
                        \App\Services\StockMutationService::recordMutation([
                            'supplier_product_id' => $gudangProduct->supplier_product_id,
                            'gudang_product_id'   => $gudangProduct->id,
                            'rack_id'             => $gudangProduct->rack_id,
                            'gudang_type'         => $gudangProduct->gudang_type,
                            'transaction_date'    => now(),
                            'mutation_type'       => 'adjustment',
                            'reference_type'      => 'outbound_reversal',
                            'reference_id'        => $outBound->id,
                            'reference_number'    => 'REV-' . $resolvedRef,
                            'qty_in'              => (int) $qty,
                            'qty_out'             => 0,
                            'unit_cost'           => (float) $gudangProduct->price,
                            'notes'               => 'Pembatalan/Penghapusan Outbound ' . $resolvedRef,
                        ]);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to record stock mutation for outbound reversal: ' . $e->getMessage());
                    }
                }

                $outBound->delete();
            });

            return redirect()
                ->route('outbound.index')
                ->with('success', 'Data outbound berhasil dihapus dan stok dikembalikan.');
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus outbound'));
        }
    }
}
