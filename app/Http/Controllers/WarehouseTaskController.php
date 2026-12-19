<?php

namespace App\Http\Controllers;

use App\Models\WarehouseTask;
use App\Models\SalesOrder;
use App\Models\SupplierProduct;
use App\Models\Invoice;
use App\Models\User;
use App\Services\StockSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseTaskController extends Controller
{
    public function index(Request $request)
    {
        $query = WarehouseTask::with([
            'salesOrder.items',
            'salesOrder.creator',
            'invoice.salesOrders.items',
            'invoice.salesOrders.creator',
        ]);

        if ($request->filled('status') && in_array($request->status, ['waiting', 'process', 'completed'], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('toko')) {
            $toko = strtolower(trim((string) $request->toko));
            $query->where(function ($q) use ($toko) {
                $q->whereRaw('LOWER(COALESCE(toko, "")) = ?', [$toko])
                    ->orWhereHas('salesOrder', fn ($sq) => $sq->whereRaw('LOWER(COALESCE(sales_type, "")) = ?', [$toko]));
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $warehouseTasks = $query->orderByDesc('created_at')->orderByDesc('id')->get();

        $totalTask = $warehouseTasks->count();
        $waitingTask = $warehouseTasks->where('status', 'waiting')->count();
        $processTask = $warehouseTasks->where('status', 'process')->count();
        $completedTask = $warehouseTasks->where('status', 'completed')->count();

        return view('warehouse-task.index', compact(
            'warehouseTasks',
            'totalTask',
            'waitingTask',
            'processTask',
            'completedTask'
        ));
    }

    public function create()
    {
        $salesOrders = SalesOrder::with(['customer', 'invoice', 'invoices', 'items', 'warehouseTask'])
            ->latest()
            ->get();

        $invoices = Invoice::with(['salesOrder.customer', 'salesOrders.customer', 'warehouseTask'])
            ->latest()
            ->get();

        return view('warehouse-task.create', compact('salesOrders', 'invoices'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'invoice_id' => 'required|string',
            'assigned_to' => 'nullable|string|max:255',
            'note' => 'nullable|string',
        ]);

        $selectedId = trim($request->invoice_id);
        $salesOrder = null;
        $invoice = null;

        // 1. Check if the input is a SalesOrder ID
        $soCandidate = SalesOrder::with(['invoice', 'invoices'])->find($selectedId);
        if ($soCandidate) {
            $salesOrder = $soCandidate;
            $invoice = $salesOrder->invoice_record ?? $salesOrder->invoice ?? $salesOrder->invoices->first();

            // If this Sales Order does not have an Invoice yet, auto-generate one
            if (! $invoice) {
                $taxType = $salesOrder->sales_type === 'js' ? 'js' : ($salesOrder->jenis_invoice ?? 'sjb_non_pajak');
                $taxAmount = (float) ($salesOrder->tax_amount ?? 0);
                $subtotal = (float) ($salesOrder->subtotal ?? 0);
                $grandTotal = (float) ($salesOrder->grand_total ?: ($subtotal + $taxAmount));

                $invoiceNumber = 'INV-' . now()->format('YmdHis') . '-' . random_int(100, 999);

                $invoice = Invoice::create([
                    'sales_order_id' => $salesOrder->id,
                    'invoice_number' => $invoiceNumber,
                    'invoice_type' => 'normal',
                    'tax_type' => $taxType,
                    'invoice_date' => now()->toDateString(),
                    'due_date' => now()->addDays(14)->toDateString(),
                    'status' => 'outstanding',
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'paid_amount' => 0,
                    'outstanding_amount' => $grandTotal,
                ]);

                $salesOrder->update([
                    'invoice_id' => $invoice->id,
                    'order_status' => 'invoiced',
                ]);
            }
        } else {
            // 2. The input is an Invoice ID
            $invoice = Invoice::with(['salesOrders', 'salesOrder'])->find($selectedId);
            if (! $invoice) {
                return back()->withInput()->withErrors(['invoice_id' => 'Invoice atau Sales Order yang dipilih tidak valid.']);
            }

            $salesOrder = $invoice->salesOrders->first()
                ?? $invoice->salesOrder
                ?? SalesOrder::where('invoice_id', $invoice->id)->first();
        }

        $warehouseTask = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $salesOrder?->id ?? ($invoice->sales_order_id ?? ''),
            'invoice_id' => $invoice->id,
            'assigned_to' => $request->assigned_to,
            'status' => 'waiting',
            'note' => $request->note,
        ]);

        if ($salesOrder && empty($salesOrder->warehouse_task_reference)) {
            $salesOrder->update(['warehouse_task_reference' => $warehouseTask->id]);
        }

        return redirect()
            ->route('warehouse-task.index')
            ->with('success', 'Warehouse task berhasil dibuat');
    }

    /**
     * Build a map of available storage racks (qty > 0) keyed by SalesOrderItem ID
     * using a single batch query (zero N+1).
     *
     * @param  \Illuminate\Support\Collection  $orderedItems
     * @return array<int|string, array<int, array{rack_id: string, gudang: string, location: string, qty: int}>>
     */
    private function buildAvailableRacksByItem($orderedItems): array
    {
        if (!$orderedItems || $orderedItems->isEmpty()) {
            return [];
        }

        $codes = $orderedItems->pluck('product_code')->map(fn ($v) => trim((string) $v))->filter()->unique()->values();
        $names = $orderedItems->pluck('product_name')->map(fn ($v) => trim((string) $v))->filter()->unique()->values();

        if ($codes->isEmpty() && $names->isEmpty()) {
            return [];
        }

        $supplierProducts = SupplierProduct::with(['gudangProducts' => function ($q) {
            $q->with('rack')
                ->where('qty', '>', 0)
                ->whereNotNull('rack_id')
                ->where('rack_id', '!=', '')
                ->orderByDesc('qty');
        }])
            ->where(function ($q) use ($codes, $names) {
                if ($codes->isNotEmpty()) {
                    $q->whereIn('id', $codes)
                        ->orWhereIn('sku', $codes)
                        ->orWhereIn('part_number', $codes);
                }
                if ($names->isNotEmpty()) {
                    $q->orWhereIn('item_name', $names);
                }
            })
            ->get();

        $result = [];
        foreach ($orderedItems as $item) {
            $code = trim((string) ($item->product_code ?? ''));
            $name = trim((string) ($item->product_name ?? ''));

            $matchedSp = null;
            if ($code !== '') {
                $matchedSp = $supplierProducts->first(fn (SupplierProduct $sp) =>
                    (string) $sp->id === $code
                    || (string) ($sp->sku ?? '') === $code
                    || (string) ($sp->part_number ?? '') === $code
                );
            }
            if (!$matchedSp && $name !== '') {
                $nameLower = strtolower($name);
                $matchedSp = $supplierProducts->first(fn (SupplierProduct $sp) => strtolower(trim((string) $sp->item_name)) === $nameLower);
            }

            $racksList = [];
            if ($matchedSp && $matchedSp->gudangProducts) {
                foreach ($matchedSp->gudangProducts as $gp) {
                    $rackCode = trim((string) ($gp->rack_id ?? ''));
                    if ($rackCode === '' || (int) $gp->qty <= 0) {
                        continue;
                    }
                    $racksList[] = [
                        'rack_id' => $rackCode,
                        'gudang' => strtoupper((string) ($gp->rack->gudang ?? $gp->gudang_type ?? '-')),
                        'location' => (string) ($gp->rack->location ?? ''),
                        'qty' => (int) $gp->qty,
                    ];
                }
            }

            $result[$item->id] = $racksList;
        }

        return $result;
    }

    public function edit(WarehouseTask $warehouseTask)
    {
        $warehouseTask->load([
            'salesOrder.items',
            'salesOrder.creator',
            'invoice.salesOrders.items',
            'invoice.salesOrders.creator',
        ]);
        $salesOrders = SalesOrder::with('items')->latest()->get();
        $invoices = Invoice::latest()->get();
        $racks = \App\Models\Rak::orderBy('rak_kode')->get();
        $availableRacksByItem = $this->buildAvailableRacksByItem($warehouseTask->ordered_items);

        return view('warehouse-task.edit', compact('warehouseTask', 'salesOrders', 'invoices', 'racks', 'availableRacksByItem'));
    }

    public function update(Request $request, WarehouseTask $warehouseTask)
    {
        $request->validate([
            'sales_order_id' => 'required',
            'invoice_id' => 'required',
            'assigned_to' => 'nullable|string|max:255',
            'status' => 'required|in:waiting,process,completed',
            'note' => 'nullable|string',
            'item_racks' => 'nullable|array',
            'item_racks.*' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($request, $warehouseTask) {
            $warehouseTask->update([
                'sales_order_id' => $request->sales_order_id,
                'invoice_id' => $request->invoice_id,
                'assigned_to' => $request->assigned_to,
                'status' => $request->status,
                'note' => $request->note,
            ]);

            if ($request->has('item_racks') && is_array($request->item_racks)) {
                foreach ($request->item_racks as $itemId => $rackId) {
                    \App\Models\SalesOrderItem::where('id', $itemId)->update([
                        'rack_id' => $rackId !== '' ? $rackId : null,
                    ]);
                }
            }

            if ($request->status === 'completed' || ($request->has('item_racks') && is_array($request->item_racks))) {
                $this->syncLinkedSalesOrdersStock($warehouseTask, $request->status === 'completed');
            }
        });

        return redirect()
            ->route('warehouse-task.index')
            ->with('success', 'Warehouse task berhasil diupdate');
    }

    public function destroy(WarehouseTask $warehouseTask)
    {
        $warehouseTask->delete();

        return redirect()
            ->route('warehouse-task.index')
            ->with('success', 'Warehouse task berhasil dihapus');
    }

    public function process(WarehouseTask $warehouseTask)
    {
        if ($warehouseTask->status !== 'waiting') {
            return back()->with('error', 'Task hanya bisa diproses dari status waiting.');
        }

        $warehouseTask->update(['status' => 'process']);

        return back()->with('success', 'Warehouse task mulai diproses');
    }

    public function complete(WarehouseTask $warehouseTask)
    {
        if ($warehouseTask->status !== 'process') {
            return back()->with('error', 'Task hanya bisa diselesaikan dari status process.');
        }

        DB::transaction(function () use ($warehouseTask) {
            $warehouseTask->update(['status' => 'completed']);
            $this->syncLinkedSalesOrdersStock($warehouseTask);
        });

        return back()->with('success', 'Warehouse task selesai dan stok telah disinkronkan ke Kartu Stok.');
    }

    /**
     * Ensure stock & Kartu Stok are deducted (idempotently) for all Sales Orders linked to this task.
     */
    private function syncLinkedSalesOrdersStock(WarehouseTask $warehouseTask, bool $forceAll = true): void
    {
        $warehouseTask->load(['salesOrder.items', 'invoice.salesOrders.items']);

        $orders = collect();
        if ($warehouseTask->salesOrder) {
            $orders->push($warehouseTask->salesOrder);
        } elseif (!empty($warehouseTask->sales_order_id)) {
            $so = SalesOrder::with('items')->find($warehouseTask->sales_order_id);
            if ($so) {
                $orders->push($so);
            }
        }

        if ($warehouseTask->invoice && $warehouseTask->invoice->salesOrders) {
            foreach ($warehouseTask->invoice->salesOrders as $linkedSo) {
                $orders->push($linkedSo);
            }
        }

        foreach ($orders->unique('id') as $so) {
            if (
                !$forceAll
                && !in_array($so->order_status, ['invoiced', 'completed', 'invoice'], true)
                && empty($so->invoice_id)
            ) {
                continue;
            }
            StockSyncService::syncSalesOrderStock($so);
        }
    }

    public function toggleAdminCheck(WarehouseTask $warehouseTask)
    {
        if (auth()->user()?->role !== User::ROLE_SUPER_ADMIN) {
            return back()->with('error', 'Hanya Super Admin yang berhak menandai pemeriksaan task.');
        }

        $warehouseTask->update([
            'is_checked_by_admin' => !$warehouseTask->is_checked_by_admin,
            'checked_by_admin_at' => !$warehouseTask->is_checked_by_admin ? now() : null,
        ]);

        $statusMsg = $warehouseTask->is_checked_by_admin ? 'ditandai sudah diperiksa' : 'dibatalkan status pemeriksaannya';

        return back()->with('success', "Warehouse task {$warehouseTask->id} berhasil {$statusMsg}.");
    }

    public function print(WarehouseTask $warehouseTask)
    {
        $warehouseTask->load([
            'salesOrder.items',
            'salesOrder.creator',
            'invoice.salesOrders.items',
            'invoice.salesOrders.creator',
        ]);

        $availableRacksByItem = $this->buildAvailableRacksByItem($warehouseTask->ordered_items);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'warehouse-task.print',
            compact('warehouseTask', 'availableRacksByItem')
        );

        return $pdf->download(
            'TaskChecklist-' . $warehouseTask->id . '.pdf'
        );
    }
}