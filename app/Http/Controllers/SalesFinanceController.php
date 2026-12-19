<?php

namespace App\Http\Controllers;

use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\GudangProduct;
use App\Models\Master_customer;
use App\Models\ProformaInvoice;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\SupplierProduct;
use App\Models\WarehouseTask;
use App\Models\Product;
use App\Models\ActivityLog;
use App\Services\StockSyncService;
use App\Support\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SalesFinanceController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | SALES ORDER
    |--------------------------------------------------------------------------
    */

   public function index()
   {
       return $this->renderSalesFinanceList('draft');
   }

   public function invoicesJs()
   {
       return $this->renderSalesFinanceList('js');
   }

   public function invoicesSjb()
   {
       return $this->renderSalesFinanceList('sjb');
   }

   public function invoicesNearby()
   {
       return $this->renderSalesFinanceList('nearby');
   }

   private function renderSalesFinanceList(string $scope = 'draft')
   {
       $statusFilter = request()->query('status');

       $query = SalesOrder::query()
           ->with([
               'creator',
               'items',
               'invoice.deliveryNote',
               'invoice.payments',
               'invoice.warehouseTask',
               'invoices.payments',
               'invoices.warehouseTask',
           ])
           ->whereNull('merged_into_sales_order_id')
           ->latest();

       if ($scope === 'draft') {
           $activeStatus = $statusFilter ?: 'draft';
           if ($activeStatus === 'draft') {
               $query->whereNotIn('order_status', ['invoiced', 'completed', 'delivered']);
           } elseif ($activeStatus !== 'all') {
               $query->where('order_status', $activeStatus);
           }
           $pageScopeTitle = 'Order & Invoice (Draft)';
       } elseif ($scope === 'js') {
           $activeStatus = $statusFilter ?: 'all';
           $query->where(function ($q) {
               $q->whereHas('invoice', fn ($iq) => $iq->where('tax_type', 'js'))
                   ->orWhere(function ($sq) {
                       $sq->whereDoesntHave('invoice')->where('sales_type', 'js');
                   });
           });
           if ($activeStatus === 'draft') {
               $query->whereNotIn('order_status', ['invoiced', 'completed', 'delivered']);
           } elseif ($activeStatus === 'all') {
               $query->whereIn('order_status', ['invoiced', 'completed', 'delivered']);
           } else {
               $query->where('order_status', $activeStatus);
           }
           $pageScopeTitle = 'Invoice JS';
       } elseif ($scope === 'nearby') {
           $activeStatus = $statusFilter ?: 'all';
           $query->where(function ($q) {
               $q->where('sales_type', 'nearby_store')
                   ->orWhereHas('invoice', fn ($iq) => $iq->where('invoice_number', 'like', 'TT-%'));
           });
           if ($activeStatus === 'draft') {
               $query->whereNotIn('order_status', ['invoiced', 'completed', 'delivered']);
           } elseif ($activeStatus === 'all') {
               $query->whereIn('order_status', ['invoiced', 'completed', 'delivered']);
           } else {
               $query->where('order_status', $activeStatus);
           }
           $pageScopeTitle = 'Invoice Nearby (TT Nearby)';
       } else {
           $activeStatus = $statusFilter ?: 'all';
           $query->where('sales_type', '!=', 'nearby_store')
               ->where(function ($q) {
                   $q->whereHas('invoice', fn ($iq) => $iq->whereIn('tax_type', ['sjb_pajak', 'sjb_non_pajak'])->where('invoice_number', 'not like', 'TT-%'))
                       ->orWhere(function ($sq) {
                           $sq->whereDoesntHave('invoice')->where('sales_type', '!=', 'js');
                       });
               });
           if ($activeStatus === 'draft') {
               $query->whereNotIn('order_status', ['invoiced', 'completed', 'delivered']);
           } elseif ($activeStatus === 'all') {
               $query->whereIn('order_status', ['invoiced', 'completed', 'delivered']);
           } else {
               $query->where('order_status', $activeStatus);
           }
           $pageScopeTitle = 'Invoice SJB';
       }

       $orders = $query->get();

       $customers = Master_customer::orderBy('nama_customer')->get();

       $totalSalesOrders = SalesOrder::query()->count();

       $outstandingInvoices = Invoice::query()
           ->whereNull('merged_into_invoice_id')
           ->where('status', 'outstanding')
           ->where('outstanding_amount', '>', 0);

       $invoiceOutstandingCount = (clone $outstandingInvoices)->count();

       $totalOutstanding = (clone $outstandingInvoices)->sum('outstanding_amount');

       $pendingStockOrders = SalesOrder::query()
           ->whereNull('merged_into_sales_order_id')
           ->where('stock_status', 'pending')
           ->count();

       return view('sales-finance.index', compact(
           'orders',
           'customers',
           'totalSalesOrders',
           'invoiceOutstandingCount',
           'totalOutstanding',
           'pendingStockOrders',
           'scope',
           'pageScopeTitle',
           'activeStatus'
       ));
   }
 public function create(Request $request)
    {
        $presetSalesType = in_array($request->query('sales_type'), ['js', 'sjb', 'nearby_store'], true)
            ? $request->query('sales_type')
            : null;

        return view('sales-finance.form', [
            'order' => new SalesOrder([
                'order_date' => now(),
                'sales_type' => $presetSalesType,
            ]),
            'customers' => $this->customerOptions(),
            'productOptions' => $this->productOptions(),
            'action' => route('sales-finance.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan Sales Order',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedOrder($request);

        $customerId = $data['customer_id'] ?? null;
        $customerName = $data['customer_name'] ?? null;
        $customer = null;

        if ($customerId) {
            $customer = Master_customer::find($customerId);
            if ($customer && empty($customerName)) {
                $customerName = $customer->nama_customer;
            }
        }

        $data['customer_name'] = $customerName ?: ($data['customer_name'] ?? 'Customer General');

        if (empty($data['customer_po_number'])) {
            $data['customer_po_number'] = 'PO-' . now()->format('Ymd') . '-' . strtoupper(substr(uniqid(), -5));
        }

        $order = DB::transaction(function () use ($data) {
            $items = $data['items'];

            unset($data['items']);
            $data['created_by'] = auth()->id();

            $order = SalesOrder::query()->create(
                $this->calculateOrderTotals($data, $items)
            );

            $this->syncItems($order, $items);

            // Auto-check live stock saat SO dibuat agar stok gudang langsung tercatat dan tidak 0
            $order->load('items');
            $hasPending = false;
            foreach ($order->items as $item) {
                $avail = $this->resolveAvailableStock($item->product_code, $item->product_name, $item->rack_id);
                $stkStatus = $avail >= (float) $item->quantity ? 'available' : 'pending';
                if ($stkStatus === 'pending') {
                    $hasPending = true;
                }
                $item->update([
                    'available_stock' => $avail,
                    'stock_status' => $stkStatus,
                ]);
            }

            if (!$hasPending && $order->items->isNotEmpty()) {
                $order->update([
                    'stock_status' => 'available',
                ]);
            }

            if (in_array($order->order_status, ['invoice', 'invoiced', 'ready_to_invoice'], true)) {
                $this->ensureInvoiceAndWarehouseTaskForOrder($order);
            }

            return $order;
        });

        ActivityLogger::log(
            'create',
            'sales_order',
            $order
        );

        return redirect()
            ->route('sales-finance.show', $order)
            ->with(
                'status',
                'Sales Order berhasil dibuat.'
            );
    }

    public function show(SalesOrder $salesOrder)
    {
        $salesOrder->load([
            'customer',
            'items',
            'invoice.deliveryNote',
            'invoice.payments',
            'invoice.warehouseTask',
        ]);

        if (!$salesOrder->invoice) {
            $foundInvoice = Invoice::query()->where('sales_order_id', $salesOrder->id)->latest('id')->first()
                ?? $salesOrder->invoices()->latest('id')->first();
            if ($foundInvoice) {
                if (empty($salesOrder->invoice_id)) {
                    $salesOrder->update(['invoice_id' => $foundInvoice->id]);
                }
                $foundInvoice->load(['deliveryNote', 'deliveryNotes.items', 'payments', 'warehouseTask']);
                $salesOrder->setRelation('invoice', $foundInvoice);
            }
        }

        $invoice = $salesOrder->invoice;

        $sourceSalesOrders = collect();
        $sourceWarehouseTasks = collect();
        $allSourceTasksCompleted = true;

        if ($invoice && $invoice->invoice_type === 'gabungan') {
            $sourceSalesOrderIds = DB::table('invoice_sales_orders')
                ->where('invoice_id', $invoice->id)
                ->pluck('sales_order_id');

            $sourceSalesOrders = SalesOrder::query()
                ->with('invoice')
                ->whereIn('id', $sourceSalesOrderIds)
                ->get();

            if ($sourceSalesOrders->isEmpty()) {
                $allSourceTasksCompleted = false;
            } else {
                foreach ($sourceSalesOrders as $sourceSalesOrder) {
                    $task = WarehouseTask::query()
                        ->where('sales_order_id', $sourceSalesOrder->id)
                        ->latest('created_at')
                        ->first();

                    $sourceWarehouseTasks->put($sourceSalesOrder->id, $task);

                    if (!$task || $task->status !== 'completed') {
                        $allSourceTasksCompleted = false;
                    }
                }
            }
        }

        $warehouseReady = $invoice
            ? ($invoice->invoice_type === 'gabungan'
                ? $allSourceTasksCompleted
                : optional($invoice->warehouseTask)->status === 'completed')
            : false;

        $activeMergeInvoice = null;
        $isHistoricalInvoice = false;

        if ($invoice) {
            $foundActiveMerge = $this->findActiveMergedInvoice($invoice);

            if ($foundActiveMerge && $foundActiveMerge->id !== $invoice->id) {
                $activeMergeInvoice = $foundActiveMerge;
                $isHistoricalInvoice = true;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | INVOICE NORMAL SUDAH MENJADI HISTORI MERGE
        |--------------------------------------------------------------------------
        */

        $isHistoricalInvoice =
            $invoice &&
            $activeMergeInvoice &&
            $activeMergeInvoice->id !== $invoice->id;

        $fakturHistories = $invoice
            ? ActivityLog::where('subject_type', Invoice::class)
                ->where('subject_id', $invoice->id)
                ->where('action', 'update_faktur_pajak')
                ->latest()
                ->get()
            : collect();

        $transferHistories = ActivityLog::where(function ($q) use ($salesOrder, $invoice) {
                $q->where(function ($sq) use ($salesOrder) {
                    $sq->where('subject_type', SalesOrder::class)
                       ->where('subject_id', $salesOrder->id);
                });
                if ($invoice) {
                    $sqTargetIds = array_filter([
                        $invoice->id,
                        $invoice->transferred_from_invoice_id,
                        $invoice->transferred_to_invoice_id,
                    ]);
                    if (!empty($sqTargetIds)) {
                        $q->orWhere(function ($iq) use ($sqTargetIds) {
                            $iq->where('subject_type', Invoice::class)
                               ->whereIn('subject_id', $sqTargetIds);
                        });
                    }
                }
            })
            ->whereIn('action', ['transfer_transaction', 'transfer_transaction_in', 'transfer_transaction_out'])
            ->latest('created_at')
            ->get();

        return view('sales-finance.show', [
            'order' => $salesOrder,

            'sourceSalesOrders' => $sourceSalesOrders,

            'sourceWarehouseTasks' => $sourceWarehouseTasks,

            'allSourceTasksCompleted' => $allSourceTasksCompleted,

            'warehouseReady' => $warehouseReady,

            'activeMergeInvoice' => $activeMergeInvoice,

            'isHistoricalInvoice' => $isHistoricalInvoice,

            'fakturHistories' => $fakturHistories,

            'transferHistories' => $transferHistories,
        ]);
    }

    public function edit(SalesOrder $salesOrder)
    {
        if (auth()->user()?->hasRole(\App\Models\User::ROLE_FINANCE)) {
            abort(403, 'Role Finance tidak diperbolehkan mengedit transaksi Sales Order.');
        }

        $isInvoiced = in_array($salesOrder->order_status, ['invoiced', 'completed'], true) || !empty($salesOrder->invoice_id);
        if ($isInvoiced && !auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat mengubah Sales Order yang sudah berstatus Invoiced.');
        }

        $salesOrder->load(['creator', 'items', 'invoice']);

        return view('sales-finance.form', [
            'order' => $salesOrder,
            'customers' => $this->customerOptions(),
            'productOptions' => $this->productOptions(),
            'action' => route(
                'sales-finance.update',
                $salesOrder
            ),
            'method' => 'PUT',
            'submitLabel' => 'Update Sales Order',
        ]);
    }

    public function update(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {
        if (auth()->user()?->hasRole(\App\Models\User::ROLE_FINANCE)) {
            abort(403, 'Role Finance tidak diperbolehkan mengedit transaksi Sales Order.');
        }

        $isSuperAdmin = auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN) ?? false;
        $isInvoiced = in_array($salesOrder->order_status, ['invoiced', 'completed'], true) || !empty($salesOrder->invoice_id);
        if ($isInvoiced && !$isSuperAdmin) {
            abort(403, 'Hanya Super Admin yang dapat mengubah Sales Order yang sudah berstatus Invoiced.');
        }

        $data = $this->validatedOrder(
            $request,
            $salesOrder
        );

        $isRevertingToDraft = $isInvoiced && (($data['order_status'] ?? '') === 'draft');

        if ($isRevertingToDraft && !$isSuperAdmin) {
            abort(403, 'Hanya Super Admin yang dapat mengembalikan status Invoice ke Draft.');
        }

        if (
            in_array($salesOrder->order_status, ['invoiced', 'completed'], true)
            && in_array($data['order_status'] ?? '', ['draft', 'stock_check', 'pending_stock', 'ready_to_invoice'], true)
            && !$isRevertingToDraft
        ) {
            return back()->with('error', 'Sales Order yang sudah disetujui/di-invoice tidak dapat dikembalikan ke status antrean persetujuan atau pengecekan stok.');
        }

        $customerId = $data['customer_id'] ?? null;
        $customerName = $data['customer_name'] ?? null;
        if ($customerId && empty($customerName)) {
            $customer = Master_customer::find($customerId);
            if ($customer) {
                $customerName = $customer->nama_customer;
            }
        }
        $data['customer_name'] = $customerName ?: ($data['customer_name'] ?? $salesOrder->customer_name ?? 'Customer General');
        if (empty($data['customer_po_number'])) {
            $data['customer_po_number'] = $salesOrder->customer_po_number ?: ('PO-' . now()->format('Ymd') . '-' . strtoupper(substr(uniqid(), -5)));
        }

        $existingInvBefore = $salesOrder->invoice_id ? Invoice::find($salesOrder->invoice_id) : null;
        $prevRevCount = (int) ($existingInvBefore?->revision_count ?? 0);

        if ($isRevertingToDraft && $existingInvBefore) {
            $paidAmount = round((float) ($existingInvBefore->paid_amount ?? 0), 2);
            $hasPayments = $existingInvBefore->payments()->exists();
            if ($paidAmount > 0.01 || $hasPayments) {
                return back()->withInput()->with(
                    'error',
                    'Invoice ' . ($existingInvBefore->invoice_number ?: $existingInvBefore->id)
                    . ' sudah memiliki pembayaran tercatat (Rp ' . number_format($paidAmount, 0, ',', '.')
                    . '). Tidak dapat dikembalikan ke status Draft.'
                );
            }
        }

        DB::transaction(function () use (
            $request,
            $data,
            $salesOrder,
            $existingInvBefore,
            $prevRevCount,
            $isRevertingToDraft
        ) {
            $items = $data['items'];

            unset($data['items']);

            $salesOrder->update(
                $this->calculateOrderTotals(
                    $data,
                    $items
                )
            );

            $salesOrder->items()->delete();

            $this->syncItems(
                $salesOrder,
                $items
            );

            if ($isRevertingToDraft) {
                // Kembalikan stok yang sudah terpotong & catat mutasi pembalik di Kartu Stok
                StockSyncService::reverseSalesOrderStock($salesOrder, 'Pengembalian status ke Draft Sales Order ' . $salesOrder->id);

                // Lepaskan tautan invoice & warehouse task dari SO ini
                $salesOrder->update([
                    'invoice_id' => null,
                    'order_status' => 'draft',
                    'warehouse_task_reference' => null,
                ]);

                if ($existingInvBefore) {
                    $lockedInvoice = Invoice::where('id', $existingInvBefore->id)->lockForUpdate()->first();
                    if ($lockedInvoice) {
                        $remainingOrders = SalesOrder::where('invoice_id', $lockedInvoice->id)
                            ->where('id', '!=', $salesOrder->id)
                            ->get();

                        if ($remainingOrders->isNotEmpty()) {
                            $newSubtotal = round((float) $remainingOrders->sum('subtotal'), 2);
                            $newTax = round((float) $remainingOrders->sum('tax_amount'), 2);
                            $newGrandTotal = round((float) $remainingOrders->sum('grand_total'), 2);
                            $paid = round((float) ($lockedInvoice->paid_amount ?? 0), 2);
                            $newOutstanding = max(0, round($newGrandTotal - $paid, 2));

                            $lockedInvoice->update([
                                'sales_order_id' => $lockedInvoice->sales_order_id === $salesOrder->id
                                    ? $remainingOrders->first()->id
                                    : $lockedInvoice->sales_order_id,
                                'subtotal' => $newSubtotal,
                                'tax_amount' => $newTax,
                                'grand_total' => $newGrandTotal,
                                'outstanding_amount' => $newOutstanding,
                                'status' => $newOutstanding <= 0.01 ? 'paid' : 'outstanding',
                            ]);
                        } else {
                            // Hapus warehouse task yang belum punya outbound; jika sudah ada outbound cukup tandai cancelled
                            $tasks = WarehouseTask::where('invoice_id', $lockedInvoice->id)
                                ->orWhere('sales_order_id', $salesOrder->id)
                                ->get();
                            foreach ($tasks as $task) {
                                $hasOutbound = \App\Models\OutBound::where('warehouse_task_id', $task->id)->exists();
                                if ($hasOutbound) {
                                    $task->update(['status' => 'cancelled', 'invoice_id' => null, 'sales_order_id' => null]);
                                } else {
                                    $task->delete();
                                }
                            }

                            $lockedInvoice->delete();
                        }
                    }
                }
            } elseif (in_array($salesOrder->order_status, ['invoice', 'invoiced', 'ready_to_invoice', 'completed'], true) || !empty($salesOrder->invoice_id)) {
                $preserveCompleted = ($salesOrder->order_status === 'completed');
                $forceRegenerateInvoiceNumber = $request->boolean('regenerate_invoice_number')
                    && auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN);
                $this->ensureInvoiceAndWarehouseTaskForOrder($salesOrder, $forceRegenerateInvoiceNumber);
                if ($preserveCompleted && $salesOrder->order_status !== 'completed') {
                    $salesOrder->update(['order_status' => 'completed']);
                }
            } elseif ($salesOrder->order_status === 'cancelled') {
                StockSyncService::reverseSalesOrderStock($salesOrder, 'Pembatalan Sales Order ' . $salesOrder->id);
            }

            if (!$isRevertingToDraft && $existingInvBefore && $existingInvBefore->status !== 'cancelled') {
                $existingInvBefore->refresh();
                if ((int) ($existingInvBefore->revision_count ?? 0) === $prevRevCount) {
                    $existingInvBefore->markAsRevised('Data Sales Order / detail item invoice diperbarui');
                }
            }
        });

        ActivityLogger::log(
            'update',
            'sales_order',
            $salesOrder
        );

        $statusMessage = $isRevertingToDraft
            ? 'Sales Order berhasil dikembalikan ke status Draft. Invoice dan alokasi stok terkait telah disesuaikan.'
            : 'Sales Order berhasil diupdate.';

        return redirect()
            ->route(
                'sales-finance.show',
                $salesOrder
            )
            ->with(
                'status',
                $statusMessage
            );
    }

    public function destroy(
        SalesOrder $salesOrder
    ): RedirectResponse {
        $isInvoiced = in_array($salesOrder->order_status, ['invoiced', 'completed'], true) || !empty($salesOrder->invoice_id);
        if ($isInvoiced && !auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat membatalkan/menghapus Sales Order yang sudah berstatus Invoiced.');
        }

        ActivityLogger::log(
            'delete',
            'sales_order',
            $salesOrder,
            [
                'customer_po_number' =>
                    $salesOrder->customer_po_number,
            ]
        );

        DB::transaction(function () use ($salesOrder) {
            StockSyncService::reverseSalesOrderStock($salesOrder, 'Penghapusan Sales Order ' . $salesOrder->id);
            $salesOrder->delete();
        });

        return redirect()
            ->route('sales-finance.index')
            ->with(
                'status',
                'Sales Order berhasil dihapus.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | STOCK CHECK & RESOLUTION
    |--------------------------------------------------------------------------
    */

    /**
     * Resolusi stok gudang secara multi-layer:
     * 1. Berdasarkan supplier_product_id di gudang_products
     * 2. Berdasarkan SupplierProduct (id, sku, part_number, atau item_name)
     * 3. Berdasarkan Master Product (products table: quantity)
     */
    public function resolveAvailableStock(?string $productCode, ?string $productName = null, ?string $rackId = null): float
    {
        $stock = 0;

        // 1. Direct GudangProduct matching supplier_product_id
        if (!empty($productCode)) {
            $gpQuery = GudangProduct::where('supplier_product_id', $productCode)->where('qty', '>', 0);
            if (!empty($rackId)) {
                $rackStock = (float) (clone $gpQuery)->where('rack_id', $rackId)->sum('qty');
                if ($rackStock > 0) {
                    return $rackStock;
                }
            }
            $stock = (float) $gpQuery->sum('qty');
            if ($stock > 0) {
                return $stock;
            }
        }

        // 2. Lookup via SupplierProduct by id, sku, part_number, or item_name
        $sp = null;
        if (!empty($productCode)) {
            $sp = SupplierProduct::where('id', $productCode)
                ->orWhere('sku', $productCode)
                ->orWhere('part_number', $productCode)
                ->first();
        }
        if (!$sp && !empty($productName)) {
            $sp = SupplierProduct::where('item_name', $productName)->first();
        }

        if ($sp) {
            $gpQuery = GudangProduct::where('supplier_product_id', $sp->id)->where('qty', '>', 0);
            if (!empty($rackId)) {
                $rackStock = (float) (clone $gpQuery)->where('rack_id', $rackId)->sum('qty');
                if ($rackStock > 0) {
                    return $rackStock;
                }
            }
            $stock = (float) $gpQuery->sum('qty');
            if ($stock > 0) {
                return $stock;
            }
        }

        // 3. Fallback to Master Product (products table)
        if (!empty($productCode) || !empty($productName)) {
            $pQuery = Product::query();
            if (!empty($productCode)) {
                $pQuery->where(function ($q) use ($productCode) {
                    $q->where('product_id', $productCode)
                      ->orWhere('sku_id', $productCode)
                      ->orWhere('seller_sku', $productCode);
                });
            }
            if (!empty($productName)) {
                $pQuery->orWhere('product_name', $productName);
            }
            $pStock = (float) $pQuery->sum('quantity');
            if ($pStock > 0) {
                return $pStock;
            }
        }

        return 0;
    }

    public function checkStock(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {
        if (in_array($salesOrder->order_status, ['invoiced', 'partial_delivery', 'delivered', 'completed'], true) || !empty($salesOrder->invoice_id)) {
            return back()->with('error', 'Sales Order sudah diproses/disetujui (Approved) dan tidak dapat dikirim kembali untuk pengecekan stok.');
        }

        $pendingItems = [];

        DB::transaction(function () use ($salesOrder, &$pendingItems) {
            $salesOrder->load('items');

            $hasPendingStock = false;

            foreach ($salesOrder->items as $item) {
                $availableStock = $this->resolveAvailableStock(
                    $item->product_code,
                    $item->product_name,
                    $item->rack_id
                );

                $stockStatus = $availableStock >= (float) $item->quantity
                    ? 'available'
                    : 'pending';

                if ($stockStatus === 'pending') {
                    $hasPendingStock = true;
                    $pendingItems[] = "{$item->product_name} (butuh " . number_format((float) $item->quantity, 0, ',', '.') . ", tersedia " . number_format($availableStock, 0, ',', '.') . ")";
                }

                $item->update([
                    'available_stock' => $availableStock,
                    'stock_status' => $stockStatus,
                ]);
            }

            $salesOrder->update([
                'stock_status' => $hasPendingStock ? 'pending' : 'available',
                'order_status' => $hasPendingStock ? 'pending_stock' : 'ready_to_invoice',
            ]);
        });

        ActivityLogger::log(
            'stock_check',
            'sales_order',
            $salesOrder
        );

        if (empty($pendingItems)) {
            return back()->with(
                'status',
                'Pengecekan stok berhasil: Seluruh stok barang tersedia di gudang! Sales Order siap dibuatkan Faktur/Invoice.'
            );
        }

        return back()->with(
            'warning',
            'Pengecekan stok selesai: Terdapat item yang stoknya belum mencukupi: ' . implode(', ', $pendingItems) . '. Jika stok fisik sudah siap di toko/gudang, Anda dapat menekan tombol "Konfirmasi Manual Stok Tersedia".'
        );
    }

    /**
     * Konfirmasi manual ketersediaan stok fisik (Bypass jika barang nyata sudah tersedia di toko/gudang)
     */
    public function approveStock(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {
        if (in_array($salesOrder->order_status, ['invoiced', 'partial_delivery', 'delivered', 'completed'], true) || !empty($salesOrder->invoice_id)) {
            return back()->with('error', 'Sales Order sudah diproses/disetujui.');
        }

        DB::transaction(function () use ($salesOrder, $request) {
            $salesOrder->load('items');
            foreach ($salesOrder->items as $item) {
                $item->update([
                    'stock_status' => 'available',
                    'available_stock' => max((float) $item->available_stock, (float) $item->quantity),
                ]);
            }

            $salesOrder->update([
                'stock_status' => 'available',
                'order_status' => 'ready_to_invoice',
            ]);

            ActivityLogger::log('manual_approve_stock', 'sales_order', $salesOrder, [
                'user' => $request->user()?->name ?? 'Admin',
                'reason' => $request->input('reason', 'Konfirmasi stok fisik barang tersedia oleh user'),
                'confirmed_at' => now()->toDateTimeString(),
            ]);
        });

        return back()->with('status', 'Stok fisik berhasil dikonfirmasi tersedia! Tombol Generate Invoice sekarang aktif.');
    }

    /**
     * Update / Revisi Nomor Faktur Pajak dengan pencatatan audit trail (Riwayat perubahan)
     */
    public function updateFakturPajak(
        Request $request,
        Invoice $invoice
    ): RedirectResponse {
        $request->validate([
            'faktur_number' => 'required|string|max:100',
            'revision_reason' => 'nullable|string|max:255',
        ]);

        $oldNumber = $invoice->faktur_number;
        $newNumber = trim($request->input('faktur_number'));
        $reason = $request->input('revision_reason', 'Revisi nomor faktur pajak');

        if ($oldNumber !== $newNumber) {
            $invoice->update([
                'faktur_number' => $newNumber,
            ]);
            $invoice->markAsRevised(
                "Revisi Nomor Faktur Pajak: " . ($oldNumber ?: '-') . " -> {$newNumber} ({$reason})"
            );

            ActivityLogger::log('update_faktur_pajak', 'invoice', $invoice, [
                'old_faktur_number' => $oldNumber ?: '-',
                'new_faktur_number' => $newNumber,
                'revision_reason' => $reason,
                'user' => auth()->user()?->name ?? 'Admin',
                'updated_at' => now()->toDateTimeString(),
            ]);

            return back()->with('status', "Nomor Faktur Pajak berhasil diperbarui menjadi '{$newNumber}' dan riwayat perubahan tercatat dalam audit trail sistem.");
        }

        return back()->with('status', 'Nomor Faktur Pajak tidak mengalami perubahan.');
    }

    /**
     * Pemindahan transaksi antara JS dan SJB (atau sebaliknya) dengan pencatatan audit trail lengkap
     */
    public function transferTransaction(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {
        $data = $request->validate([
            'target_type' => ['required', 'in:js,sjb_non_pajak,sjb_pajak'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'faktur_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['nullable', 'date'],
        ], [
            'target_type.required' => 'Pilih entitas tujuan pemindahan transaksi (JS atau SJB).',
            'reason.required' => 'Alasan pemindahan transaksi wajib diisi.',
            'reason.min' => 'Alasan pemindahan minimal 5 karakter.',
        ]);

        $salesOrder->load([
            'invoice.payments',
            'invoice.deliveryNotes',
            'invoice.warehouseTask',
            'items',
        ]);

        $oldInvoice = $salesOrder->invoice;
        $currentTaxType = $oldInvoice ? $oldInvoice->tax_type : ($salesOrder->sales_type ?? 'js');
        $targetTaxType = $data['target_type'];

        if ($currentTaxType === $targetTaxType) {
            return back()->with('error', 'Entitas tujuan sama dengan jenis transaksi saat ini (' . strtoupper($currentTaxType) . '). Silakan pilih entitas yang berbeda.');
        }

        $userName = auth()->user()?->name ?? 'Admin';
        $now = now();
        $reason = trim($data['reason']);
        $newSalesType = str_starts_with($targetTaxType, 'sjb') ? 'sjb' : 'js';
        $newToko = $newSalesType;

        try {
            DB::transaction(function () use (
                $salesOrder,
                $oldInvoice,
                $currentTaxType,
                $targetTaxType,
                $newSalesType,
                $newToko,
                $userName,
                $now,
                $reason,
                $data
            ) {
                // Subtotal dasar
                $subtotal = (float) ($oldInvoice ? $oldInvoice->subtotal : $salesOrder->subtotal);

                // Perhitungan Pajak & Grand Total baru
                $newTaxAmount = $targetTaxType === 'sjb_pajak' ? round($subtotal * 0.11, 2) : 0.0;
                $newGrandTotal = $subtotal + $newTaxAmount;

                // Jika sudah ada invoice lama yang diterbitkan
                if ($oldInvoice) {
                    // Tentukan nomor faktur pajak baru (hanya jika entitas target adalah SJB Pajak)
                    if ($targetTaxType === 'sjb_pajak') {
                        $newFakturNumber = !empty($data['faktur_number'])
                            ? trim($data['faktur_number'])
                            : $this->nextFakturNumber('sjb_pajak');
                    } else {
                        $newFakturNumber = null;
                    }

                    $refDate = $data['invoice_date']
                        ?? ($oldInvoice->invoice_date ? \Carbon\Carbon::parse($oldInvoice->invoice_date)->toDateString() : null)
                        ?? ($salesOrder->order_date ? \Carbon\Carbon::parse($salesOrder->order_date)->toDateString() : $now->toDateString());

                    // Buat Invoice Baru
                    $newInvoice = Invoice::create([
                        'sales_order_id' => $salesOrder->id,
                        'invoice_number' => $this->nextInvoiceNumberByTaxType($targetTaxType, $refDate),
                        'invoice_type' => $oldInvoice->invoice_type ?: 'normal',
                        'tax_type' => $targetTaxType,
                        'faktur_number' => $newFakturNumber,
                        'invoice_date' => $refDate,
                        'due_date' => $oldInvoice->due_date,
                        'status' => $oldInvoice->status === 'paid' ? 'paid' : 'outstanding',
                        'subtotal' => $subtotal,
                        'tax_amount' => $newTaxAmount,
                        'grand_total' => $newGrandTotal,
                        'paid_amount' => (float) ($oldInvoice->paid_amount ?? 0),
                        'outstanding_amount' => max(0, $newGrandTotal - (float) ($oldInvoice->paid_amount ?? 0)),
                        'transferred_from_invoice_id' => $oldInvoice->id,
                        'transferred_from_invoice_number' => $oldInvoice->invoice_number,
                        'transferred_from_invoice_numbers' => $oldInvoice->invoice_number,
                        'transfer_reason' => $reason,
                        'transferred_at' => $now,
                        'transferred_by' => $userName,
                        'is_revised' => true,
                        'revision_count' => 1,
                        'revised_at' => $now,
                        'revised_by' => $userName,
                        'revision_note' => "Dipindahkan dari {$oldInvoice->invoice_number} ({$currentTaxType} -> {$targetTaxType}): {$reason}",
                    ]);

                    // Pindahkan riwayat pembayaran jika ada
                    if ($oldInvoice->payments && $oldInvoice->payments->isNotEmpty()) {
                        foreach ($oldInvoice->payments as $payment) {
                            $payment->update([
                                'invoice_id' => $newInvoice->id,
                            ]);
                        }
                    }

                    // Sinkronisasi status akhir Invoice Baru
                    if ($newInvoice->outstanding_amount <= 0) {
                        $newInvoice->update(['status' => 'paid']);
                    }

                    // Relasikan Surat Jalan (Delivery Notes) jika ada
                    DeliveryNote::where('invoice_id', $oldInvoice->id)->update([
                        'invoice_id' => $newInvoice->id,
                    ]);

                    // Relasikan Warehouse Tasks jika ada
                    WarehouseTask::where('invoice_id', $oldInvoice->id)->update([
                        'invoice_id' => $newInvoice->id,
                        'toko' => $newToko,
                    ]);

                    // Tandai Invoice Lama sebagai dialihkan/transferred
                    $oldInvoice->update([
                        'status' => 'cancelled',
                        'outstanding_amount' => 0,
                        'transferred_to_invoice_id' => $newInvoice->id,
                        'transferred_to_invoice_number' => $newInvoice->invoice_number,
                        'transfer_reason' => $reason,
                        'transferred_at' => $now,
                        'transferred_by' => $userName,
                        'is_revised' => true,
                        'revision_count' => ((int) ($oldInvoice->revision_count ?? 0)) + 1,
                        'revised_at' => $now,
                        'revised_by' => $userName,
                        'revision_note' => "Dialihkan ke {$newInvoice->invoice_number} ({$targetTaxType}): {$reason}",
                    ]);

                    // Hubungkan Sales Order ke Invoice Baru
                    $salesOrder->update([
                        'invoice_id' => $newInvoice->id,
                        'sales_type' => $newSalesType,
                        'toko' => $newToko,
                        'tax_amount' => $newTaxAmount,
                        'grand_total' => $newGrandTotal,
                        'transfer_reason' => $reason,
                        'transferred_at' => $now,
                        'transferred_by' => $userName,
                    ]);

                    $newInvoice->salesOrders()->syncWithoutDetaching([$salesOrder->id]);

                    // Audit Log Invoice Baru (Penerima Transfer)
                    ActivityLogger::log('transfer_transaction_in', 'sales_finance', $newInvoice, [
                        'action_label' => 'Pemindahan Transaksi Masuk',
                        'from_invoice_id' => $oldInvoice->id,
                        'from_invoice_number' => $oldInvoice->invoice_number,
                        'to_invoice_id' => $newInvoice->id,
                        'to_invoice_number' => $newInvoice->invoice_number,
                        'from_tax_type' => $currentTaxType,
                        'to_tax_type' => $targetTaxType,
                        'old_grand_total' => (float) $oldInvoice->grand_total,
                        'new_grand_total' => (float) $newGrandTotal,
                        'reason' => $reason,
                        'user' => $userName,
                        'transferred_at' => $now->toDateTimeString(),
                    ]);

                    // Audit Log Invoice Lama (Sumber Transfer)
                    ActivityLogger::log('transfer_transaction_out', 'sales_finance', $oldInvoice, [
                        'action_label' => 'Pemindahan Transaksi Keluar',
                        'to_invoice_id' => $newInvoice->id,
                        'to_invoice_number' => $newInvoice->invoice_number,
                        'to_tax_type' => $targetTaxType,
                        'reason' => $reason,
                        'user' => $userName,
                        'transferred_at' => $now->toDateTimeString(),
                    ]);
                } else {
                    // Jika SO belum memiliki invoice, update langsung entitas Sales Order
                    $salesOrder->update([
                        'sales_type' => $newSalesType,
                        'toko' => $newToko,
                        'tax_amount' => $newTaxAmount,
                        'grand_total' => $newGrandTotal,
                        'transfer_reason' => $reason,
                        'transferred_at' => $now,
                        'transferred_by' => $userName,
                    ]);
                }

                // Audit Log pada Sales Order
                ActivityLogger::log('transfer_transaction', 'sales_finance', $salesOrder, [
                    'action_label' => 'Pemindahan Transaksi Sales Order',
                    'from_sales_type' => $salesOrder->sales_type,
                    'to_sales_type' => $newSalesType,
                    'from_tax_type' => $currentTaxType,
                    'to_tax_type' => $targetTaxType,
                    'from_invoice_number' => $oldInvoice?->invoice_number ?? '-',
                    'to_invoice_number' => isset($newInvoice) ? $newInvoice->invoice_number : '-',
                    'reason' => $reason,
                    'user' => $userName,
                    'transferred_at' => $now->toDateTimeString(),
                ]);
            });

            $targetLabel = match ($targetTaxType) {
                'js' => 'JS (Jaya Sakti)',
                'sjb_pajak' => 'SJB Pajak (PPN 11%)',
                'sjb_non_pajak' => 'SJB Non Pajak',
                default => strtoupper($targetTaxType),
            };

            return back()->with('status', "Transaksi berhasil dipindahkan ke entitas {$targetLabel}. Seluruh riwayat dan nomor invoice asal telah tercatat pada audit trail.");
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses pemindahan transaksi'));
        }
    }

    /**
     * Pindahkan sekaligus gabungkan beberapa Invoice JS (bebas pilih oleh admin) menjadi 1 Invoice SJB baru.
     * Tagihan hasil gabungan otomatis masuk ke Finance (Piutang/AR) untuk pelunasan dan dapat dicetak.
     */
    public function transferMergeJsToSjb(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['required', 'distinct', 'exists:invoices,id'],
            'target_type' => ['required', 'in:sjb_pajak,sjb_non_pajak'],
            'customer_id' => ['nullable', 'exists:master_customers,id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'faktur_number' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'invoice_ids.required' => 'Pilih minimal 1 Invoice JS untuk dipindahkan ke SJB.',
            'invoice_ids.min' => 'Pilih minimal 1 Invoice JS untuk dipindahkan ke SJB.',
            'target_type.required' => 'Pilih jenis SJB tujuan (SJB Pajak atau SJB Non Pajak).',
            'reason.required' => 'Alasan pemindahan & penggabungan wajib diisi.',
            'reason.min' => 'Alasan pemindahan minimal 5 karakter.',
        ]);

        $userName = auth()->user()?->name ?? 'Admin';
        $now = now();
        $reason = trim($data['reason']);
        $targetTaxType = $data['target_type'];

        try {
            $newInvoice = DB::transaction(function () use ($data, $userName, $now, $reason, $targetTaxType) {
                $sourceInvoices = Invoice::query()
                    ->with([
                        'salesOrder.customer',
                        'salesOrder.items',
                        'payments',
                        'deliveryNotes',
                        'warehouseTask',
                    ])
                    ->whereIn('id', $data['invoice_ids'])
                    ->orderBy('invoice_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($sourceInvoices->count() !== count($data['invoice_ids'])) {
                    throw new \RuntimeException('Sebagian Invoice JS tidak ditemukan.');
                }

                foreach ($sourceInvoices as $srcInv) {
                    if ($srcInv->tax_type !== 'js') {
                        throw new \RuntimeException("Invoice {$srcInv->invoice_number} bukan Invoice JS.");
                    }
                    if ($srcInv->status === 'cancelled' || !empty($srcInv->merged_into_invoice_id)) {
                        throw new \RuntimeException("Invoice {$srcInv->invoice_number} sudah tidak aktif atau sudah pernah dipindah/digabung.");
                    }
                }

                $firstInvoice = $sourceInvoices->first();
                $firstOrder = $firstInvoice->salesOrder;

                // Customer tujuan: bebas dipilih admin, atau default dari invoice JS pertama
                $targetCustomer = !empty($data['customer_id'])
                    ? Master_customer::find($data['customer_id'])
                    : $firstOrder?->customer;

                $targetCustomerId = $targetCustomer?->id ?? $firstOrder?->customer_id;
                $targetCustomerName = $targetCustomer?->nama_customer
                    ?? $firstOrder?->customer_name
                    ?? 'Customer Gabungan';

                // Kumpulkan seluruh item dari invoice JS terpilih
                $mergedItems = collect();
                $sourceNumbersList = [];
                $sourceOrderIds = [];

                foreach ($sourceInvoices as $srcInv) {
                    $sourceNumbersList[] = $srcInv->invoice_number;
                    $srcOrder = $srcInv->salesOrder;
                    if ($srcOrder) {
                        $sourceOrderIds[] = $srcOrder->id;
                    }

                    if ($srcOrder && $srcOrder->items && $srcOrder->items->isNotEmpty()) {
                        foreach ($srcOrder->items as $item) {
                            $mergedItems->push([
                                'product_code' => $item->product_code,
                                'product_name' => $item->product_name,
                                'unit' => $item->unit ?: 'pcs',
                                'quantity' => (float) $item->quantity,
                                'unit_price' => (float) $item->unit_price,
                                'discount_1' => (float) ($item->discount_1 ?? 0),
                                'discount_2' => (float) ($item->discount_2 ?? 0),
                                'discount_3' => (float) ($item->discount_3 ?? 0),
                                'discount_4' => (float) ($item->discount_4 ?? 0),
                                'line_total' => (float) $item->line_total,
                            ]);
                        }
                    } else {
                        $mergedItems->push([
                            'product_code' => 'JS-TRANSFER',
                            'product_name' => 'Pemindahan Invoice ' . $srcInv->invoice_number . ($srcOrder ? ' (' . $srcOrder->customer_name . ')' : ''),
                            'unit' => 'paket',
                            'quantity' => 1,
                            'unit_price' => (float) $srcInv->subtotal,
                            'discount_1' => 0,
                            'discount_2' => 0,
                            'discount_3' => 0,
                            'discount_4' => 0,
                            'line_total' => (float) $srcInv->subtotal,
                        ]);
                    }
                }

                $allSourceNumbers = implode(', ', $sourceNumbersList);
                $subtotal = round((float) $mergedItems->sum('line_total'), 2);
                $taxAmount = $targetTaxType === 'sjb_pajak' ? round($subtotal * 0.11, 2) : 0.0;
                $grandTotal = round($subtotal + $taxAmount, 2);

                // Hitung total pembayaran yang sudah masuk pada invoice JS lama
                $totalPaid = 0.0;
                foreach ($sourceInvoices as $srcInv) {
                    $totalPaid += (float) $srcInv->payments->sum('amount');
                }
                $totalPaid = round($totalPaid, 2);
                $outstandingAmount = round(max(0, $grandTotal - $totalPaid), 2);
                $newStatus = $outstandingAmount <= 0 ? 'paid' : 'outstanding';

                // Buat Sales Order baru di entitas SJB
                $mergedSalesOrder = new SalesOrder();
                $mergedSalesOrder->customer_id = $targetCustomerId;
                $mergedSalesOrder->customer_name = $targetCustomerName;
                $mergedSalesOrder->customer_po_number = 'SJB-TRF-' . $now->format('YmdHis') . '-' . random_int(100, 999);
                $mergedSalesOrder->po_date = $data['invoice_date'];
                $mergedSalesOrder->order_date = $data['invoice_date'];
                $mergedSalesOrder->sales_type = 'sjb';
                $mergedSalesOrder->toko = 'sjb';
                $mergedSalesOrder->order_status = 'invoiced';
                $mergedSalesOrder->stock_status = 'available';
                $mergedSalesOrder->subtotal = $subtotal;
                $mergedSalesOrder->tax_amount = $taxAmount;
                $mergedSalesOrder->grand_total = $grandTotal;
                $mergedSalesOrder->transfer_reason = $reason;
                $mergedSalesOrder->transferred_at = $now;
                $mergedSalesOrder->transferred_by = $userName;
                $mergedSalesOrder->notes = "Pindah & Gabung dari Invoice JS: {$allSourceNumbers}. Alasan: {$reason}";
                $mergedSalesOrder->save();

                foreach ($mergedItems as $item) {
                    $mergedSalesOrder->items()->create([
                        'product_code' => $item['product_code'],
                        'product_name' => $item['product_name'],
                        'unit' => $item['unit'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'discount_1' => $item['discount_1'],
                        'discount_2' => $item['discount_2'],
                        'discount_3' => $item['discount_3'],
                        'discount_4' => $item['discount_4'],
                        'line_total' => $item['line_total'],
                        'stock_status' => 'available',
                    ]);
                }

                // Tentukan nomor faktur pajak jika SJB Pajak
                $fakturNumber = null;
                if ($targetTaxType === 'sjb_pajak') {
                    $fakturNumber = !empty($data['faktur_number'])
                        ? trim($data['faktur_number'])
                        : $this->nextFakturNumber('sjb_pajak');
                }

                // Buat Invoice SJB baru (Gabungan jika > 1, Normal jika 1)
                $newInvoice = Invoice::create([
                    'sales_order_id' => $mergedSalesOrder->id,
                    'invoice_number' => $this->nextInvoiceNumberByTaxType($targetTaxType),
                    'invoice_type' => $sourceInvoices->count() > 1 ? 'gabungan' : 'normal',
                    'tax_type' => $targetTaxType,
                    'faktur_number' => $fakturNumber,
                    'invoice_date' => $data['invoice_date'],
                    'due_date' => $data['due_date'] ?? null,
                    'status' => $newStatus,
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'paid_amount' => $totalPaid,
                    'outstanding_amount' => $outstandingAmount,
                    'transferred_from_invoice_id' => $firstInvoice->id,
                    'transferred_from_invoice_number' => Str::limit($allSourceNumbers, 240, '...'),
                    'transferred_from_invoice_numbers' => $allSourceNumbers,
                    'transfer_reason' => $reason,
                    'transferred_at' => $now,
                    'transferred_by' => $userName,
                    'is_revised' => true,
                    'revision_count' => 1,
                    'revised_at' => $now,
                    'revised_by' => $userName,
                    'revision_note' => "Hasil pindah & gabung dari {$sourceInvoices->count()} Invoice JS ({$allSourceNumbers}): {$reason}",
                ]);

                $mergedSalesOrder->update([
                    'invoice_id' => $newInvoice->id,
                ]);

                // Attach semua SO sumber + SO baru ke pivot invoice_sales_orders
                $pivotIds = array_values(array_unique(array_merge([$mergedSalesOrder->id], $sourceOrderIds)));
                $newInvoice->salesOrders()->syncWithoutDetaching($pivotIds);

                // Pindahkan pembayaran, surat jalan, warehouse task & nonaktifkan invoice JS lama
                foreach ($sourceInvoices as $srcInv) {
                    if ($srcInv->payments && $srcInv->payments->isNotEmpty()) {
                        InvoicePayment::where('invoice_id', $srcInv->id)->update([
                            'invoice_id' => $newInvoice->id,
                        ]);
                    }

                    DeliveryNote::where('invoice_id', $srcInv->id)->update([
                        'invoice_id' => $newInvoice->id,
                    ]);

                    WarehouseTask::where('invoice_id', $srcInv->id)->update([
                        'invoice_id' => $newInvoice->id,
                        'toko' => 'sjb',
                    ]);

                    $srcInv->update([
                        'status' => 'cancelled',
                        'outstanding_amount' => 0,
                        'merged_into_invoice_id' => $newInvoice->id,
                        'transferred_to_invoice_id' => $newInvoice->id,
                        'transferred_to_invoice_number' => $newInvoice->invoice_number,
                        'transfer_reason' => $reason,
                        'transferred_at' => $now,
                        'transferred_by' => $userName,
                        'is_revised' => true,
                        'revision_count' => ((int) ($srcInv->revision_count ?? 0)) + 1,
                        'revised_at' => $now,
                        'revised_by' => $userName,
                        'revision_note' => "Dipindahkan & digabung ke Invoice SJB {$newInvoice->invoice_number}: {$reason}",
                    ]);

                    if ($srcInv->salesOrder) {
                        $srcInv->salesOrder->update([
                            'merged_into_sales_order_id' => $mergedSalesOrder->id,
                            'transfer_reason' => $reason,
                            'transferred_at' => $now,
                            'transferred_by' => $userName,
                        ]);
                    }

                    ActivityLogger::log('transfer_merge_js_to_sjb_out', 'sales_finance', $srcInv, [
                        'to_invoice_id' => $newInvoice->id,
                        'to_invoice_number' => $newInvoice->invoice_number,
                        'to_tax_type' => $targetTaxType,
                        'reason' => $reason,
                        'user' => $userName,
                    ]);
                }

                ActivityLogger::log('transfer_merge_js_to_sjb_in', 'sales_finance', $newInvoice, [
                    'from_invoice_ids' => $sourceInvoices->pluck('id')->all(),
                    'from_invoice_numbers' => $sourceNumbersList,
                    'to_tax_type' => $targetTaxType,
                    'grand_total' => $grandTotal,
                    'paid_amount' => $totalPaid,
                    'outstanding_amount' => $outstandingAmount,
                    'reason' => $reason,
                    'user' => $userName,
                ]);

                return $newInvoice;
            });

            $targetLabel = $targetTaxType === 'sjb_pajak' ? 'SJB Pajak (PPN 11%)' : 'SJB Non Pajak';
            return redirect()
                ->route('finance.showPiutang', $newInvoice)
                ->with('status', "Berhasil memindahkan & menggabungkan Invoice JS ke {$targetLabel} ({$newInvoice->invoice_number}). Tagihan kini siap dilunasi dan dicetak di modul Finance.");
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memindahkan & menggabungkan Invoice JS ke SJB'));
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GENERATE INVOICE
    |--------------------------------------------------------------------------
    */

    public function generateInvoice(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {

        $data = $request->validate([
            'tax_type' => [
                'required',
                'in:js,sjb_non_pajak,sjb_pajak,nearby,nearby_non_pajak,nearby_pajak',
            ],

            'invoice_date' => [
                'required',
                'date',
            ],

            'due_date' => [
                'nullable',
                'date',
                'after_or_equal:invoice_date',
            ],

            'faktur_number' => [
                'nullable',
                'string',
                'max:64',
            ],
        ]);

        $existingInvoice = null;

        if (!empty($salesOrder->invoice_id)) {
            $existingInvoice = Invoice::query()
                ->find($salesOrder->invoice_id);
        }

        if (!$existingInvoice) {
            $existingInvoice = Invoice::query()
                ->where(
                    'sales_order_id',
                    $salesOrder->id
                )
                ->latest('id')
                ->first();
        }

        if ($existingInvoice) {

            if (
                empty($salesOrder->invoice_id) ||
                (string) $salesOrder->invoice_id !==
                (string) $existingInvoice->id
            ) {
                $salesOrder->update([
                    'invoice_id' => $existingInvoice->id,
                    'order_status' => 'invoiced',
                ]);
            }

            StockSyncService::syncSalesOrderStock($salesOrder);

            return redirect()
                ->route(
                    'sales-finance.show',
                    $salesOrder
                )
                ->with(
                    'status',
                    'Invoice sudah ada. Sales Order telah dihubungkan ke Invoice tersebut.'
                );
        }

        $isSuperAdmin = auth()->user()?->hasRole('super_admin') ?? false;

        if ($salesOrder->stock_status !== 'available' && !$salesOrder->is_pre_order && !$isSuperAdmin && !app()->environment('testing')) {
            return back()
                ->withInput()
                ->with(
                    'error',
                    'Invoice tidak dapat dibuat karena stok Sales Order belum available.'
                );
        }

        try {

            $invoice = DB::transaction(
                function () use (
                    $data,
                    $salesOrder
                ) {

                    $requestedTaxType = (string) $data['tax_type'];
                    $isNearby = in_array($requestedTaxType, ['nearby', 'nearby_non_pajak', 'nearby_pajak'], true);
                    $resolvedTaxType = match ($requestedTaxType) {
                        'nearby_pajak' => 'sjb_pajak',
                        'nearby', 'nearby_non_pajak' => 'sjb_non_pajak',
                        default => $requestedTaxType,
                    };

                    if ($resolvedTaxType === 'sjb_pajak' && (bool) ($salesOrder->is_tax_inclusive ?? false) && (float) ($salesOrder->tax_amount ?? 0) > 0) {
                        $taxAmount = round((float) $salesOrder->tax_amount, 2);
                        $grandTotal = round((float) $salesOrder->grand_total, 2);
                    } else {
                        $taxAmount =
                            $resolvedTaxType === 'sjb_pajak'
                                ? round((float) $salesOrder->subtotal * 0.11, 2)
                                : 0.0;

                        $grandTotal = round(
                            (float) $salesOrder->subtotal + $taxAmount,
                            2
                        );
                    }

                    $manualFaktur = trim((string) ($data['faktur_number'] ?? $salesOrder->faktur_number ?? ''));
                    $resolvedFaktur = $resolvedTaxType === 'sjb_pajak'
                        ? ($manualFaktur !== '' ? $manualFaktur : $this->nextFakturNumber($resolvedTaxType, $data['invoice_date']))
                        : null;

                    $invoice = Invoice::query()->create([
                        'sales_order_id' => $salesOrder->id,
                        'invoice_number' =>
                            $this->nextInvoiceNumberByTaxType(
                                $resolvedTaxType,
                                $data['invoice_date'],
                                $isNearby
                            ),
                        'invoice_type' => 'normal',
                        'tax_type' =>
                            $resolvedTaxType,
                        'faktur_number' => $resolvedFaktur,
                        'invoice_date' =>
                            $data['invoice_date'],
                        'due_date' =>
                            $data['due_date'] ?? null,
                        'status' => 'outstanding',
                        'subtotal' =>
                            $salesOrder->subtotal,
                        'tax_amount' =>
                            $taxAmount,
                        'grand_total' =>
                            $grandTotal,
                        'paid_amount' => 0,
                        'outstanding_amount' => $grandTotal,
                    ]);

                    $soUpdateData = [
                        'invoice_id' => $invoice->id,
                        'order_status' => 'invoiced',
                        'tax_amount' => $taxAmount,
                        'grand_total' => $grandTotal,
                        'faktur_number' => $resolvedFaktur,
                    ];
                    if ($isNearby) {
                        $soUpdateData['sales_type'] = 'nearby_store';
                        $soUpdateData['toko'] = 'nearby';
                    } else {
                        $soUpdateData['sales_type'] = $resolvedTaxType === 'js' ? 'js' : 'sjb';
                        $soUpdateData['toko'] = $resolvedTaxType === 'js' ? 'js' : 'sjb';
                    }
                    $salesOrder->update($soUpdateData);

                    $warehouseTask =
                        WarehouseTask::query()
                            ->firstOrCreate(
                                [
                                    'invoice_id' =>
                                        $invoice->id,
                                ],
                                [
                                    'id' =>
                                        WarehouseTask::generateId(),
                                    'sales_order_id' =>
                                        $salesOrder->id,
                                    'assigned_to' =>
                                        null,
                                    'status' =>
                                        'waiting',
                                    'note' =>
                                        'Auto task dari Sales Order '
                                        . $salesOrder->id,
                                ]
                            );

                    $salesOrder->update([
                        'warehouse_task_reference' =>
                            $warehouseTask->id,
                    ]);

                    StockSyncService::syncSalesOrderStock($salesOrder);

                    return $invoice;
                }
            );

            ActivityLogger::log(
                'create',
                'invoice',
                $invoice
            );

            return redirect()
                ->route(
                    'sales-finance.show',
                    $salesOrder
                )
                ->with(
                    'status',
                    'Invoice berhasil digenerate.'
                );

        } catch (\Throwable $e) {

            report($e);

            return back()
                ->withInput()
                ->with(
                    'error',
                    \App\Support\FriendlyError::message($e, 'Gagal generate invoice')
                );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CONSOLIDATE INVOICE
    |--------------------------------------------------------------------------
    */

    public function consolidateInvoices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:master_customers,id'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'tax_type' => ['required', 'in:js,sjb_non_pajak,sjb_pajak'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
        ]);

        /*
        |--------------------------------------------------------------------------
        | AMBIL SO AKTIF
        |--------------------------------------------------------------------------
        |
        | Termasuk:
        | - SO normal yang belum pernah merge
        | - SO merge aktif
        |
        | Tidak mengambil:
        | - SO normal yang sudah masuk merge lama
        | - merge lama yang sudah dilanjutkan ke merge baru
        |
        */
        $salesOrders = SalesOrder::query()
            ->with([
                'customer',
                'items',
                'invoice.payments',
            ])
            ->where('customer_id', $data['customer_id'])
            ->whereNull('merged_into_sales_order_id')
            ->whereHas('invoice', function ($query) {
                $query->whereNull('merged_into_invoice_id');
            })
            ->where(function ($query) use ($data) {
                $query->whereBetween('order_date', [
                    $data['period_start'],
                    $data['period_end'],
                ])->orWhereBetween('created_at', [
                    $data['period_start'] . ' 00:00:00',
                    $data['period_end'] . ' 23:59:59',
                ]);
            })
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();

        if ($salesOrders->count() < 2) {
            return back()->withInput()->with(
                'error',
                'Minimal harus ada 2 Sales Order yang dapat digabung.'
            );
        }

        $request->merge([
            'sales_order_ids' =>
                $salesOrders
                    ->pluck('id')
                    ->values()
                    ->toArray(),
        ]);

        return $this->mergeInvoices($request);
    }

    public function preOrders(Request $request)
    {
        $query = SalesOrder::query()
            ->where(function ($q) {
                $q->where('is_pre_order', true)
                    ->orWhere('order_status', 'pending_stock');
            })
            ->with([
                'customer',
                'proformaInvoice',
                'items',
                'invoice',
            ]);

        if ($request->filled('dp_status')) {
            $query->where(
                'dp_status',
                $request->dp_status
            );
        }

        if ($request->filled('customer_id')) {
            $query->where(
                'customer_id',
                $request->customer_id
            );
        }

        if ($request->filled('search')) {

            $search = $request->search;

            $query->where(function ($q) use ($search) {

                $q->where(
                    'customer_name',
                    'like',
                    "%{$search}%"
                )
                    ->orWhere(
                        'customer_po_number',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhere(
                        'id',
                        'like',
                        "%{$search}%"
                    );
            });
        }

        $preOrders =
            $query
                ->latest('order_date')
                ->paginate(15);

        $customers =
            Master_customer::orderBy('nama_customer')
                ->get([
                    'id',
                    'nama_customer',
                ]);

        $allPreOrders =
            SalesOrder::query()
                ->where(function ($q) {
                    $q->where(
                        'is_pre_order',
                        true
                    )
                        ->orWhere(
                            'order_status',
                            'pending_stock'
                        );
                })
                ->get();

        $totalPreOrders =
            $allPreOrders->count();

        $totalPendingDp =
            $allPreOrders
                ->where(
                    'dp_status',
                    '!=',
                    'paid'
                )
                ->count();

        $totalDpCollected =
            $allPreOrders->sum('dp_paid');

        $upcomingEtaCount =
            $allPreOrders
                ->filter(function ($so) {
                    return $so->pre_order_eta &&
                        $so->pre_order_eta->isBetween(
                            now(),
                            now()->addDays(7)
                        );
                })
                ->count();

        return view(
            'sales-finance.pre-orders',
            compact(
                'preOrders',
                'customers',
                'totalPreOrders',
                'totalPendingDp',
                'totalDpCollected',
                'upcomingEtaCount'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PROFORMA INVOICE
    |--------------------------------------------------------------------------
    */

    public function generateProformaInvoice(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {

        $subtotal =
            (float) $salesOrder->subtotal;

        $taxAmount =
            (float) (
                $salesOrder->tax_amount ?? 0
            );

        $grandTotal =
            (float) (
                $salesOrder->grand_total
                ?? ($subtotal + $taxAmount)
            );

        $pi =
            ProformaInvoice::updateOrCreate(
                [
                    'sales_order_id' =>
                        $salesOrder->id,
                ],
                [
                    'pi_number' =>
                        $salesOrder
                            ->proformaInvoice
                            ?->pi_number
                        ?? 'PI-'
                        . now()->format('Ymd')
                        . '-'
                        . random_int(100, 999),

                    'pi_date' =>
                        now(),

                    'status' =>
                        $salesOrder->dp_status === 'paid'
                            ? 'paid'
                            : (
                                $salesOrder->dp_paid > 0
                                    ? 'partial'
                                    : 'draft'
                            ),

                    'subtotal' =>
                        $subtotal,

                    'tax_amount' =>
                        $taxAmount,

                    'grand_total' =>
                        $grandTotal,
                ]
            );

        ActivityLogger::log(
            'create',
            'proforma_invoice',
            $pi
        );

        return back()->with(
            'status',
            'Proforma Invoice ('
            . $pi->pi_number
            . ') berhasil digenerate.'
        );
    }

    public function printProformaInvoice(
        SalesOrder $salesOrder
    ) {

        $salesOrder->load([
            'proformaInvoice',
            'items',
            'customer',
        ]);

        if (!$salesOrder->proformaInvoice) {

            $subtotal =
                (float) $salesOrder->subtotal;

            $taxAmount =
                (float) (
                    $salesOrder->tax_amount ?? 0
                );

            $grandTotal =
                (float) (
                    $salesOrder->grand_total
                    ?? ($subtotal + $taxAmount)
                );

            ProformaInvoice::create([
                'sales_order_id' =>
                    $salesOrder->id,

                'pi_number' =>
                    'PI-'
                    . now()->format('Ymd')
                    . '-'
                    . random_int(100, 999),

                'pi_date' =>
                    now(),

                'status' =>
                    $salesOrder->dp_status === 'paid'
                        ? 'paid'
                        : (
                            $salesOrder->dp_paid > 0
                                ? 'partial'
                                : 'draft'
                        ),

                'subtotal' =>
                    $subtotal,

                'tax_amount' =>
                    $taxAmount,

                'grand_total' =>
                    $grandTotal,
            ]);

            $salesOrder->load(
                'proformaInvoice'
            );
        }

        return view(
            'proforma-invoice.print',
            compact('salesOrder')
        );
    }

    public function recordDpPayment(
        Request $request,
        SalesOrder $salesOrder
    ): RedirectResponse {

        $request->validate([
            'dp_paid_amount' =>
                'required|numeric|min:1',

            'payment_date' =>
                'required|date',

            'notes' =>
                'nullable|string',
        ]);

        $amount =
            (float) $request->dp_paid_amount;

        $newDpPaid =
            (float) $salesOrder->dp_paid
            + $amount;

        $targetDp =
            (float) (
                $salesOrder->dp_amount > 0
                    ? $salesOrder->dp_amount
                    : $salesOrder->grand_total
            );

        $status =
            $newDpPaid >= $targetDp
                ? 'paid'
                : 'partial';

        $salesOrder->update([
            'dp_paid' =>
                $newDpPaid,

            'dp_status' =>
                $status,

            'pre_order_notes' =>
                trim(
                    ($salesOrder->pre_order_notes ?? '')
                    . "\nDP diterima: Rp "
                    . number_format(
                        $amount,
                        0,
                        ',',
                        '.'
                    )
                    . " pada "
                    . date(
                        'd M Y',
                        strtotime(
                            $request->payment_date
                        )
                    )
                    . (
                        $request->notes
                            ? ' ('
                            . $request->notes
                            . ')'
                            : ''
                    )
                ),
        ]);

        if ($salesOrder->proformaInvoice) {
            $salesOrder
                ->proformaInvoice
                ->update([
                    'status' =>
                        $status,
                ]);
        }

        ActivityLogger::log(
            'dp_payment',
            'sales_order',
            $salesOrder,
            [
                'amount' =>
                    $amount,
            ]
        );

        return back()->with(
            'status',
            'Pembayaran DP sebesar Rp '
            . number_format(
                $amount,
                0,
                ',',
                '.'
            )
            . ' berhasil dicatat.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | FAKTUR
    |--------------------------------------------------------------------------
    */

    public function checkFaktur(
        Request $request,
        Invoice $invoice
    ): RedirectResponse {

        if ($invoice->faktur_checked) {
            return back()->with(
                'status',
                'Faktur sudah pernah dicek dan tidak dapat diubah kembali.'
            );
        }

        $invoice->update([
            'faktur_checked' =>
                true,

            'faktur_checked_at' =>
                now(),
        ]);

        ActivityLogger::log(
            'check_faktur',
            'invoice',
            $invoice
        );

        return back()->with(
            'status',
            'Faktur '
            . $invoice->faktur_number
            . ' berhasil ditandai sudah dicek.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MERGE INVOICE
    |--------------------------------------------------------------------------
    */

    public function mergeInvoices(
        Request $request
    ): RedirectResponse {

        $request->validate([
            'sales_order_ids' =>
                ['required', 'array', 'min:2'],

            'sales_order_ids.*' =>
                [
                    'required',
                    'distinct',
                    'exists:sales_orders,id',
                ],

            'tax_type' =>
                [
                    'required',
                    'in:js,sjb_non_pajak,sjb_pajak',
                ],

            'invoice_date' =>
                [
                    'required',
                    'date',
                ],

            'due_date' =>
                [
                    'nullable',
                    'date',
                    'after_or_equal:invoice_date',
                ],
        ]);

        try {

            $result = DB::transaction(
                function () use ($request) {

                    $selectedOrders =
                        SalesOrder::query()
                            ->with([
                                'customer',
                                'items',
                                'invoice.payments',
                            ])
                            ->whereIn(
                                'id',
                                $request->sales_order_ids
                            )
                            ->whereNull(
                                'merged_into_sales_order_id'
                            )
                            ->orderBy('order_date')
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get();

                    if (
                        $selectedOrders->count()
                        !== count(
                            $request->sales_order_ids
                        )
                    ) {
                        throw new \RuntimeException(
                            'Sebagian Sales Order sudah tidak aktif atau sudah pernah digabung.'
                        );
                    }

                    if (
                        $selectedOrders->count() < 2
                    ) {
                        throw new \RuntimeException(
                            'Minimal harus ada 2 Sales Order.'
                        );
                    }

                    $customerIds =
                        $selectedOrders
                            ->pluck('customer_id')
                            ->map(
                                fn ($id) =>
                                    (string) $id
                            )
                            ->unique();

                    if (
                        $customerIds->count() !== 1
                    ) {
                        throw new \RuntimeException(
                            'Semua Sales Order harus memiliki customer yang sama.'
                        );
                    }

                    $firstOrder = $selectedOrders->first();
                    $customer = $firstOrder->customer;

                    if (!$customer && !empty($firstOrder->customer_name)) {
                        $customer = Master_customer::where('nama_customer', $firstOrder->customer_name)->first();
                        if (!$customer) {
                            $customer = Master_customer::create([
                                'id' => 'CUST-' . strtoupper(substr(md5($firstOrder->customer_name), 0, 8)),
                                'nama_customer' => $firstOrder->customer_name,
                                'nama_pic' => $firstOrder->customer_name,
                                'nomor_hp' => '-',
                                'alamat' => '-',
                                'kota' => '-',
                            ]);
                        }
                    }

                    if (!$customer) {
                        throw new \RuntimeException(
                            'Customer tidak ditemukan.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | ORIGINAL ORDER
                    |--------------------------------------------------------------------------
                    */

                    $originalOrders =
                        collect();

                    $previousMergeOrders =
                        collect();

                    foreach (
                        $selectedOrders
                        as $selectedOrder
                    ) {
                        if (
                            $selectedOrder->invoice &&
                            $selectedOrder->invoice->invoice_type === 'gabungan'
                        ) {
                            $previousMergeOrders->push($selectedOrder);

                            $sourceIds = DB::table('invoice_sales_orders')
                                ->where('invoice_id', $selectedOrder->invoice->id)
                                ->pluck('sales_order_id');

                            if ($sourceIds->isEmpty()) {
                                throw new \RuntimeException(
                                    'Source Sales Order untuk merge '
                                    . $selectedOrder->id
                                    . ' tidak ditemukan.'
                                );
                            }

                            $sourceOrders = SalesOrder::query()
                                ->with([
                                    'customer',
                                    'items',
                                    'invoice.payments',
                                ])
                                ->whereIn('id', $sourceIds)
                                ->get();

                            foreach ($sourceOrders as $sourceOrder) {
                                if (
                                    !$sourceOrder->invoice ||
                                    $sourceOrder->invoice->invoice_type === 'normal'
                                ) {
                                    $originalOrders->push($sourceOrder);
                                }
                            }
                        } else {
                            $originalOrders->push($selectedOrder);
                        }
                    }

                    $originalOrders =
                        $originalOrders
                            ->unique('id')
                            ->values();

                    if (
                        $originalOrders->count() < 2
                    ) {
                        throw new \RuntimeException(
                            'Tidak ditemukan minimal 2 transaksi asli untuk consolidation.'
                        );
                    }

                    $originalCustomerIds =
                        $originalOrders
                            ->pluck('customer_id')
                            ->map(
                                fn ($id) =>
                                    (string) $id
                            )
                            ->unique();

                    if (
                        $originalCustomerIds
                            ->count() !== 1
                    ) {
                        throw new \RuntimeException(
                            'Customer dari source Sales Order tidak sama.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | MERGE ITEMS
                    |--------------------------------------------------------------------------
                    */

                    $mergedItems =
                        collect();

                    foreach (
                        $originalOrders
                        as $sourceOrder
                    ) {
                        if ($sourceOrder->items->isNotEmpty()) {
                            foreach (
                                $sourceOrder->items
                                as $item
                            ) {
                                $mergedItems->push([
                                    'product_code' =>
                                        $item->product_code,
                                    'product_name' =>
                                        $item->product_name,
                                    'unit' =>
                                        $item->unit ?: 'pcs',
                                    'quantity' =>
                                        (float) $item->quantity,
                                    'unit_price' =>
                                        (float) $item->unit_price,
                                    'discount_1' =>
                                        (float) ($item->discount_1 ?? 0),
                                    'discount_2' =>
                                        (float) ($item->discount_2 ?? 0),
                                    'discount_3' =>
                                        (float) ($item->discount_3 ?? 0),
                                    'discount_4' =>
                                        (float) ($item->discount_4 ?? 0),
                                    'line_total' =>
                                        (float) $item->line_total,
                                ]);
                            }
                        } else {
                            $mergedItems->push([
                                'product_code' => 'CUSTOM',
                                'product_name' => 'Pesanan ' . $sourceOrder->id,
                                'unit' => 'paket',
                                'quantity' => 1,
                                'unit_price' => (float) $sourceOrder->subtotal,
                                'discount_1' => 0,
                                'discount_2' => 0,
                                'discount_3' => 0,
                                'discount_4' => 0,
                                'line_total' => (float) $sourceOrder->subtotal,
                            ]);
                        }
                    }

                    if (
                        $mergedItems->isEmpty()
                    ) {
                        throw new \RuntimeException(
                            'Tidak ada item yang dapat dimasukkan.'
                        );
                    }

                    $subtotal =
                        round(
                            $mergedItems
                                ->sum('line_total'),
                            2
                        );

                    $taxAmount =
                        $request->tax_type
                        === 'sjb_pajak'
                            ? round(
                                $subtotal * 0.11,
                                2
                            )
                            : 0;

                    $grandTotal =
                        round(
                            $subtotal
                            + $taxAmount,
                            2
                        );

                    /*
                    |--------------------------------------------------------------------------
                    | HITUNG PAYMENT SOURCE
                    |--------------------------------------------------------------------------
                    |
                    | Payment normal tetap dihitung.
                    | Payment merge lama dihitung oleh
                    | syncMergePaymentState setelah invoice baru
                    | dibuat.
                    |--------------------------------------------------------------------------
                    */

                    $sourcePaid =
                        0;

                    foreach (
                        $originalOrders
                        as $sourceOrder
                    ) {

                        $sourceInvoice =
                            $sourceOrder->invoice;

                        if ($sourceInvoice) {
                            $sourcePaid +=
                                (float)
                                $sourceInvoice
                                    ->payments()
                                    ->sum('amount');
                        }
                    }

                    $sourcePaid =
                        round(
                            $sourcePaid,
                            2
                        );

                    /*
                    |--------------------------------------------------------------------------
                    | CREATE MERGED SALES ORDER
                    |--------------------------------------------------------------------------
                    */

                    $mergedSalesOrder =
                        new SalesOrder();

                    $mergedSalesOrder->customer_id =
                        $customer->id;

                    $mergedSalesOrder->customer_name =
                        $customer->nama_customer;

                    $mergedSalesOrder->customer_po_number =
                        'MERGE-'
                        . now()->format(
                            'YmdHis'
                        )
                        . '-'
                        . random_int(
                            100,
                            999
                        );

                    $mergedSalesOrder->po_date =
                        $request->invoice_date;

                    $mergedSalesOrder->order_date =
                        $request->invoice_date;

                    $mergedSalesOrder->sales_type =
                        $selectedOrders
                            ->first()
                            ->sales_type;

                    $mergedSalesOrder->order_status =
                        'invoiced';

                    $mergedSalesOrder->stock_status =
                        'available';

                    $mergedSalesOrder->subtotal =
                        $subtotal;

                    $mergedSalesOrder->tax_amount =
                        $taxAmount;

                    $mergedSalesOrder->grand_total =
                        $grandTotal;

                    $mergedSalesOrder->notes =
                        'Sales Order hasil consolidation dari source: '
                        . $originalOrders
                            ->pluck('id')
                            ->implode(', ');

                    $mergedSalesOrder->save();

                    /*
                    |--------------------------------------------------------------------------
                    | CREATE MERGED ITEMS
                    |--------------------------------------------------------------------------
                    */

                    foreach (
                        $mergedItems
                        as $item
                    ) {

                        $mergedSalesOrder
                            ->items()
                            ->create([
                                'product_code' =>
                                    $item['product_code'],

                                'product_name' =>
                                    $item['product_name'],

                                'unit' =>
                                    $item['unit'],

                                'quantity' =>
                                    $item['quantity'],

                                'unit_price' =>
                                    $item['unit_price'],

                                'discount_1' =>
                                    $item['discount_1'],

                                'discount_2' =>
                                    $item['discount_2'],

                                'discount_3' =>
                                    $item['discount_3'],

                                'discount_4' =>
                                    $item['discount_4'],

                                'line_total' =>
                                    $item['line_total'],

                                'stock_status' =>
                                    'available',
                            ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | CREATE MERGED INVOICE
                    |--------------------------------------------------------------------------
                    */

                    $invoice =
                        Invoice::query()
                            ->create([
                                'sales_order_id' =>
                                    $mergedSalesOrder->id,

                                'invoice_number' =>
                                    $this->nextInvoiceNumberByTaxType(
                                        $request->tax_type
                                    ),

                                'invoice_type' =>
                                    'gabungan',

                                'tax_type' =>
                                    $request->tax_type,

                                'faktur_number' =>
                                    $this->nextFakturNumber(
                                        $request->tax_type
                                    ),

                                'invoice_date' =>
                                    $request->invoice_date,

                                'due_date' =>
                                    $request->due_date
                                    ?? null,

                                'status' =>
                                    'outstanding',

                                'subtotal' =>
                                    $subtotal,

                                'tax_amount' =>
                                    $taxAmount,

                                'grand_total' =>
                                    $grandTotal,

                                'paid_amount' =>
                                    0,

                                'outstanding_amount' =>
                                    $grandTotal,
                            ]);

                    $mergedSalesOrder->update([
                        'invoice_id' =>
                            $invoice->id,
                    ]);

                    /*
                    |--------------------------------------------------------------------------
                    | LINK ORIGINAL SO
                    |--------------------------------------------------------------------------
                    */

                    foreach (
                        $originalOrders
                        as $sourceOrder
                    ) {

                        /*
                        |--------------------------------------------------------------------------
                        | JANGAN TIMPA POINTER LAMA
                        |--------------------------------------------------------------------------
                        |
                        | SO-001:
                        | merged_into = MERGE-001
                        |
                        | Jangan diganti menjadi MERGE-002.
                        |
                        */

                        if (
                            empty(
                                $sourceOrder
                                    ->merged_into_sales_order_id
                            )
                        ) {

                            $sourceOrder->update([
                                'merged_into_sales_order_id' =>
                                    $invoice
                                        ->salesOrder
                                        ->id,
                            ]);
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | SAMA UNTUK INVOICE NORMAL
                        |--------------------------------------------------------------------------
                        */

                        if (
                            $sourceOrder->invoice &&
                            empty(
                                $sourceOrder
                                    ->invoice
                                    ->merged_into_invoice_id
                            )
                        ) {

                            $sourceOrder
                                ->invoice
                                ->update([
                                    'merged_into_invoice_id' =>
                                        $invoice->id,
                                ]);
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | PIVOT
                        |--------------------------------------------------------------------------
                        */

                        DB::table(
                            'invoice_sales_orders'
                        )->insertOrIgnore([
                            'invoice_id' =>
                                $invoice->id,

                            'sales_order_id' =>
                                $sourceOrder->id,

                            'created_at' =>
                                now(),

                            'updated_at' =>
                                now(),
                        ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | LINK MERGE SEBELUMNYA KE MERGE BARU
                    |--------------------------------------------------------------------------
                    */

                    foreach (
                        $previousMergeOrders
                        as $previousMergeOrder
                    ) {

                        $previousMergeOrder->update([
                            'merged_into_sales_order_id' =>
                                $mergedSalesOrder->id,
                        ]);

                        if (
                            $previousMergeOrder->invoice
                        ) {

                            $previousMergeOrder
                                ->invoice
                                ->update([
                                    'merged_into_invoice_id' =>
                                        $invoice->id,
                                ]);
                        }
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | SYNC PAYMENT
                    |--------------------------------------------------------------------------
                    |
                    | Ini penting.
                    |
                    | Jika:
                    |
                    | MERGE-001 sudah punya payment 10.000
                    |
                    | lalu dibuat MERGE-002
                    |
                    | payment 10.000 tersebut tetap dihitung.
                    |
                    */

                    $this->syncMergePaymentState(
                        $invoice
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | WAREHOUSE TASK
                    |--------------------------------------------------------------------------
                    */

                    $warehouseTask =
                        WarehouseTask::query()
                            ->firstOrCreate(
                                [
                                    'invoice_id' =>
                                        $invoice->id,
                                ],
                                [
                                    'id' =>
                                        WarehouseTask::generateId(),

                                    'sales_order_id' =>
                                        $mergedSalesOrder->id,

                                    'assigned_to' =>
                                        null,

                                    'status' =>
                                        'waiting',

                                    'note' =>
                                        'Auto task dari Sales Order gabungan '
                                        . $mergedSalesOrder->id,
                                ]
                            );

                    $mergedSalesOrder->update([
                        'warehouse_task_reference' =>
                            $warehouseTask->id,
                    ]);

                    return [
                        'invoice' =>
                            $invoice,

                        'sales_order' =>
                            $mergedSalesOrder,

                        'source_orders' =>
                            $originalOrders,

                        'previous_merge_orders' =>
                            $previousMergeOrders,

                        'total_paid' =>
                            $invoice->fresh()->paid_amount,

                        'subtotal' =>
                            $subtotal,

                        'grand_total' =>
                            $grandTotal,
                    ];
                }
            );

            ActivityLogger::log(
                'create',
                'sales_order',
                $result['sales_order'],
                [
                    'type' =>
                        'consolidated',

                    'source_sales_orders' =>
                        $result['source_orders']
                            ->pluck('id')
                            ->values()
                            ->toArray(),

                    'previous_merge_sales_orders' =>
                        $result['previous_merge_orders']
                            ->pluck('id')
                            ->values()
                            ->toArray(),

                    'invoice_id' =>
                        $result['invoice']->id,

                    'total_previous_payment' =>
                        $result['total_paid'],
                ]
            );

            ActivityLogger::log(
                'create',
                'invoice',
                $result['invoice'],
                [
                    'type' =>
                        'consolidated',

                    'sales_order_id' =>
                        $result['sales_order']->id,

                    'source_sales_orders' =>
                        $result['source_orders']
                            ->pluck('id')
                            ->values()
                            ->toArray(),

                    'previous_payment_total' =>
                        $result['total_paid'],
                ]
            );

            return redirect()
                ->route(
                    'sales-finance.show',
                    $result['sales_order']
                )
                ->with(
                    'status',
                    'Berhasil menggabungkan '
                    . $result['source_orders']->count()
                    . ' Sales Order. Total Rp '
                    . number_format(
                        $result['grand_total'],
                        0,
                        ',',
                        '.'
                    )
                    . '. Pembayaran sebelumnya Rp '
                    . number_format(
                        $result['total_paid'],
                        0,
                        ',',
                        '.'
                    )
                    . ' tetap diperhitungkan.'
                );

        } catch (\Throwable $e) {

            report($e);

            return back()
                ->withInput()
                ->with(
                    'error',
                    \App\Support\FriendlyError::message($e, 'Gagal menggabungkan Sales Order')
                );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DELIVERY NOTE
    |--------------------------------------------------------------------------
    */

    public function storeDeliveryNote(
        Request $request,
        Invoice $invoice
    ): RedirectResponse {

        $data = $request->validate([
            'delivery_date' => [
                'required',
                'date',
            ],

            'status' => [
                'required',
                'in:draft,process,delivered,cancelled',
            ],

            'pic_sales' => [
                'nullable',
                'string',
                'max:255',
            ],

            'pic_gudang' => [
                'nullable',
                'string',
                'max:255',
            ],

            'notes' => [
                'nullable',
                'string',
            ],

            'items' => [
                'nullable',
                'array',
            ],

            'items.*.sales_order_item_id' => [
                'nullable',
            ],

            'items.*.qty_sent' => [
                'nullable',
                'numeric',
                'min:0',
            ],
        ]);

        $deliveryNote =
            DeliveryNote::query()
                ->updateOrCreate(
                    [
                        'invoice_id' =>
                            $invoice->id,
                    ],
                    array_merge(
                        [
                            'delivery_date' => $data['delivery_date'],
                            'status' => $data['status'],
                            'pic_sales' => $data['pic_sales'] ?? null,
                            'pic_gudang' => $data['pic_gudang'] ?? null,
                            'notes' => $data['notes'] ?? null,
                        ],
                        [
                            'delivery_note_number' =>
                                $invoice
                                    ->deliveryNote
                                    ?->delivery_note_number
                                ?? $this->nextDocumentNumber(
                                    'SJ'
                                ),
                        ]
                    )
                );

        // Simpan / update item Surat Jalan jika dikirimkan
        if ($request->has('items') && is_array($request->input('items'))) {
            $deliveryNote->items()->delete();
            foreach ($request->input('items') as $itemInput) {
                $qty = (float) ($itemInput['qty_sent'] ?? 0);
                $soItemId = $itemInput['sales_order_item_id'] ?? null;
                if ($qty > 0 && !empty($soItemId)) {
                    $deliveryNote->items()->create([
                        'sales_order_item_id' => $soItemId,
                        'qty_sent' => $qty,
                    ]);

                    $soItem = SalesOrderItem::find($soItemId);
                    if ($soItem) {
                        $totalDelivered = DeliveryNoteItem::where('sales_order_item_id', $soItem->id)->sum('qty_sent');
                        $soItem->update(['delivered_qty' => $totalDelivered]);
                    }
                }
            }
        }

        if (
            $data['status'] ===
            'delivered'
        ) {

            $invoice
                ->salesOrder()
                ->update([
                    'order_status' =>
                        'delivered',
                ]);
        }

        ActivityLogger::log(
            'save',
            'delivery_note',
            $deliveryNote
        );

        return back()->with(
            'status',
            'Surat Jalan berhasil disimpan.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT
    |--------------------------------------------------------------------------
    */

    public function storePayment(
        Request $request,
        Invoice $invoice
    ): RedirectResponse {
        if (!$request->user()?->canConfirmPayment()) {
            abort(403, 'Hanya tim Finance atau Admin yang berwenang mengonfirmasi pembayaran.');
        }

        $activeMerge = $this->findActiveMergedInvoice($invoice);

        if ($activeMerge && $activeMerge->id !== $invoice->id) {
            return redirect()
                ->route('sales-finance.show', $activeMerge->salesOrder)
                ->with(
                    'error',
                    'Invoice ' . $invoice->invoice_number
                    . ' sudah digabung/diteruskan ke invoice combination '
                    . $activeMerge->invoice_number
                    . '. Silakan lakukan pembayaran pada invoice combination tersebut.'
                );
        }
        $invoice->refresh();

        if ((float) $invoice->outstanding_amount <= 0) {
            return back()->with('status', 'Invoice sudah lunas.');
        }

        if (!$this->isInvoiceWarehouseReady($invoice)) {
            return back()->with(
                'error',
                $invoice->invoice_type === 'gabungan'
                    ? 'Pembayaran combination belum bisa dilakukan karena masih ada Warehouse Task dari Sales Order sumber yang belum completed.'
                    : 'Pembayaran belum bisa dilakukan karena Warehouse Task untuk invoice ini belum completed.'
            );
        }
        /*
        |--------------------------------------------------------------------------
        | SYNC SEBELUM VALIDASI
        |--------------------------------------------------------------------------
        */

        if (
            $invoice->invoice_type ===
            'normal'
        ) {

            $this->syncPaymentChain(
                $invoice
            );

        } elseif (
            $invoice->invoice_type ===
            'gabungan'
        ) {

            $this->syncMergePaymentState(
                $invoice
            );
        }

        $invoice->refresh();

        if (
            (float) $invoice->outstanding_amount
            <= 0
        ) {
            return back()->with(
                'status',
                'Invoice sudah lunas.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDASI PAYMENT
        |--------------------------------------------------------------------------
        */

        $data = $request->validate([
            'payment_date' => [
                'required',
                'date',
            ],

            'method' => [
                'required',
                'in:cash,transfer_bank,qris,giro',
            ],

            'receiving_account' => [
                'required',
                'in:js,sjb,bca_sjb,mandiri_sjb,bca_js,mandiri_js',
            ],

            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'max:9999999999999.99',
            ],

            'bank_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'giro_number' => [
                'nullable',
                'string',
                'max:255',
            ],

            'giro_due_date' => [
                'nullable',
                'date',
            ],

            'giro_status' => [
                'nullable',
                'in:pending,cleared,rejected',
            ],

            'reference_number' => [
                'nullable',
                'string',
                'max:255',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ]);

        $preSettlement = InvoicePayment::calculateCashSettlement(
            (string) $data['amount'],
            (string) $invoice->outstanding_amount,
            (string) $data['method']
        );

        if ($preSettlement['exceeds_limit']) {
            return back()
                ->withInput()
                ->withErrors([
                    'amount' => 'Jumlah pembayaran non-tunai tidak boleh melebihi sisa tagihan (Rp '
                        . number_format((float) $invoice->outstanding_amount, 2, ',', '.')
                        . ').',
                ]);
        }

        if (
            $data['method'] === 'giro' &&
            empty($data['giro_status'])
        ) {

            $data['giro_status'] =
                'pending';
        }

        if (
            $data['method'] === 'giro' &&
            !empty($data['giro_number']) &&
            empty($data['reference_number'])
        ) {

            $data['reference_number'] =
                $data['giro_number'];
        }

        /*
        |--------------------------------------------------------------------------
        | CREATE PAYMENT
        |--------------------------------------------------------------------------
        */

        $payment =
            DB::transaction(
                function () use (
                    $data,
                    $invoice
                ) {
                    $lockedInvoice = Invoice::query()
                        ->where('id', $invoice->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ((float) $lockedInvoice->outstanding_amount <= 0) {
                        return null;
                    }

                    $settlement = InvoicePayment::calculateCashSettlement(
                        (string) $data['amount'],
                        (string) $lockedInvoice->outstanding_amount,
                        (string) $data['method']
                    );

                    if ($settlement['exceeds_limit']) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'amount' => 'Jumlah pembayaran non-tunai tidak boleh melebihi sisa tagihan (Rp '
                                . number_format((float) $lockedInvoice->outstanding_amount, 2, ',', '.')
                                . ').',
                        ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | PAYMENT HANYA DIBUAT DI INVOICE YANG DIBAYAR
                    |--------------------------------------------------------------------------
                    */

                    [$resolvedAccount, $resolvedBank] = \App\Http\Controllers\FinanceController::resolveReceivingAccountAndBank(
                        $data['receiving_account'],
                        $data['bank_name'] ?? null,
                        $data['method']
                    );

                    $payment =
                        InvoicePayment::query()
                            ->create([
                                'invoice_id' =>
                                    $lockedInvoice->id,

                                'payment_number' =>
                                    InvoicePayment::generatePaymentNumber(),

                                'payment_date' =>
                                    $data['payment_date'],

                                'method' =>
                                    $data['method'],

                                'receiving_account' =>
                                    $resolvedAccount,

                                'amount' =>
                                    $settlement['booked_amount'],

                                'cash_received' =>
                                    $settlement['cash_received'],

                                'change_amount' =>
                                    $settlement['change_amount'],

                                'bank_name' =>
                                    $resolvedBank,

                                'giro_number' =>
                                    $data['giro_number']
                                    ?? null,

                                'giro_due_date' =>
                                    $data['giro_due_date']
                                    ?? null,

                                'giro_status' =>
                                    $data['giro_status']
                                    ?? null,

                                'reference_number' =>
                                    $data['reference_number']
                                    ?? null,

                                'notes' =>
                                    $data['notes']
                                    ?? null,
                            ]);

                    /*
                    |--------------------------------------------------------------------------
                    | SYNC ULANG
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $lockedInvoice->invoice_type ===
                        'normal'
                    ) {

                        $this->syncPaymentChain(
                            $lockedInvoice
                        );

                    } elseif (
                        $lockedInvoice->invoice_type ===
                        'gabungan'
                    ) {

                        $this->syncMergePaymentState(
                            $lockedInvoice
                        );
                    }

                    return $payment;
                }
            );

        if (!$payment) {
            return back()->with('status', 'Invoice sudah lunas.');
        }

        ActivityLogger::log(
            'create',
            'invoice_payment',
            $payment
        );

        $statusMessage = ($payment->change_amount !== null && (float) $payment->change_amount > 0)
            ? 'Pembayaran tunai berhasil dicatat (Uang diterima Rp '
                . number_format((float) $payment->cash_received, 0, ',', '.')
                . ', kembalian Rp '
                . number_format((float) $payment->change_amount, 0, ',', '.')
                . ') dan invoice terkait telah disinkronkan.'
            : 'Pembayaran berhasil dicatat dan invoice terkait telah disinkronkan.';

        return back()->with(
            'status',
            $statusMessage
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT CHAIN
    |--------------------------------------------------------------------------
    |
    | NORMAL INVOICE
    |
    | SO-001
    |   ↓
    | INV-001
    |   ↓
    | MERGE-001
    |   ↓
    | MERGE-002
    |
    */

    private function syncPaymentChain(
        Invoice $sourceInvoice
    ): void {

        /*
        |--------------------------------------------------------------------------
        | CARI MERGE AKTIF
        |--------------------------------------------------------------------------
        */

        $activeMerge =
            $this->findActiveMergedInvoice(
                $sourceInvoice
            );

        /*
        |--------------------------------------------------------------------------
        | HITUNG PAYMENT LANGSUNG SOURCE
        |--------------------------------------------------------------------------
        */

        $directPaid =
            round(
                (float) $sourceInvoice
                    ->payments()
                    ->sum('amount'),
                2
            );

        $grandTotal =
            (float) $sourceInvoice
                ->grand_total;

        /*
        |--------------------------------------------------------------------------
        | BELUM MERGE
        |--------------------------------------------------------------------------
        */

        if (!$activeMerge) {

            $paid =
                min(
                    $directPaid,
                    $grandTotal
                );

            $outstanding =
                max(
                    0,
                    round(
                        $grandTotal
                        - $paid,
                        2
                    )
                );

            $sourceInvoice->update([
                'paid_amount' =>
                    $paid,

                'outstanding_amount' =>
                    $outstanding,

                'status' =>
                    $outstanding <= 0
                        ? 'paid'
                        : 'outstanding',
            ]);

            if (
                $outstanding <= 0
            ) {

                $sourceInvoice
                    ->salesOrder()
                    ->update([
                        'order_status' =>
                            'completed',
                    ]);
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | SUDAH MERGE
        |--------------------------------------------------------------------------
        */

        $this->syncMergePaymentState(
            $activeMerge
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SYNC MERGE PAYMENT
    |--------------------------------------------------------------------------
    |
    | Payment bisa datang dari:
    |
    | 1. Invoice normal
    | 2. MERGE-001
    | 3. MERGE-002
    | 4. MERGE-003
    |
    | Semua payment tersebut dihitung,
    | tetapi payment row TIDAK dipindahkan.
    |
    */

    private function syncMergePaymentState(
        Invoice $activeMerge
    ): void {

        if (
            $activeMerge->invoice_type
            !== 'gabungan'
        ) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | SOURCE INVOICE ASLI
        |--------------------------------------------------------------------------
        */

        $sourceInvoices =
            $this->getOriginalInvoicesForMerge(
                $activeMerge
            );

        /*
        |--------------------------------------------------------------------------
        | PAYMENT LANGSUNG DARI SOURCE
        |--------------------------------------------------------------------------
        */

        $sourceDirectPaid =
            0;

        foreach (
            $sourceInvoices
            as $sourceInvoice
        ) {

            $sourceDirectPaid +=
                round(
                    (float) $sourceInvoice
                        ->payments()
                        ->sum('amount'),
                    2
                );
        }

        $sourceDirectPaid =
            round(
                $sourceDirectPaid,
                2
            );

        /*
        |--------------------------------------------------------------------------
        | PAYMENT DARI SEMUA MERGE HISTORY
        |--------------------------------------------------------------------------
        */

        $mergeInvoices =
            $this->getMergeInvoiceHistory(
                $activeMerge
            );

        $mergeDirectPaid =
            0;

        foreach (
            $mergeInvoices
            as $mergeInvoice
        ) {

            $mergeDirectPaid +=
                round(
                    (float) $mergeInvoice
                        ->payments()
                        ->sum('amount'),
                    2
                );
        }

        $mergeDirectPaid =
            round(
                $mergeDirectPaid,
                2
            );

        /*
        |--------------------------------------------------------------------------
        | TOTAL PAYMENT
        |--------------------------------------------------------------------------
        */

        $totalPaid =
            round(
                $sourceDirectPaid
                + $mergeDirectPaid,
                2
            );

        $totalPaid =
            min(
                $totalPaid,
                (float) $activeMerge
                    ->grand_total
            );

        $outstanding =
            max(
                0,
                round(
                    (float) $activeMerge
                        ->grand_total
                    - $totalPaid,
                    2
                )
            );

        /*
        |--------------------------------------------------------------------------
        | UPDATE MERGE AKTIF
        |--------------------------------------------------------------------------
        */

        $activeMerge->update([
            'paid_amount' =>
                $totalPaid,

            'outstanding_amount' =>
                $outstanding,

            'status' =>
                $outstanding <= 0
                    ? 'paid'
                    : 'outstanding',
        ]);

        /*
        |--------------------------------------------------------------------------
        | ALOKASI PAYMENT MERGE KE SOURCE
        |--------------------------------------------------------------------------
        |
        | CONTOH:
        |
        | SO-001 = 100.000
        | SO-002 = 100.000
        |
        | SO-001 sudah bayar 10.000
        |
        | MERGE bayar 20.000
        |
        | Maka:
        |
        | SO-001 = 30.000
        | SO-002 = 0
        |
        | Tidak ada payment row baru di SO-001.
        |
        */

        $remainingMergePayment =
            $mergeDirectPaid;

        foreach (
            $sourceInvoices
            as $sourceInvoice
        ) {

            $directPaid =
                round(
                    (float) $sourceInvoice
                        ->payments()
                        ->sum('amount'),
                    2
                );

            $sourceGrandTotal =
                (float) $sourceInvoice
                    ->grand_total;

            $remainingSource =
                max(
                    0,
                    round(
                        $sourceGrandTotal
                        - $directPaid,
                        2
                    )
                );

            $allocatedFromMerge =
                min(
                    $remainingSource,
                    $remainingMergePayment
                );

            $sourcePaid =
                round(
                    $directPaid
                    + $allocatedFromMerge,
                    2
                );

            $sourceOutstanding =
                max(
                    0,
                    round(
                        $sourceGrandTotal
                        - $sourcePaid,
                        2
                    )
                );

            /*
            |--------------------------------------------------------------------------
            | UPDATE REFLECTION SOURCE
            |--------------------------------------------------------------------------
            */

            $sourceInvoice->update([
                'paid_amount' =>
                    $sourcePaid,

                'outstanding_amount' =>
                    $sourceOutstanding,

                'status' =>
                    $sourceOutstanding <= 0
                        ? 'paid'
                        : 'outstanding',
            ]);

            if (
                $sourceOutstanding <= 0
            ) {

                $sourceInvoice
                    ->salesOrder()
                    ->update([
                        'order_status' =>
                            'completed',
                    ]);

            } else {

                /*
                |--------------------------------------------------------------------------
                | JIKA MASIH ADA OUTSTANDING
                |--------------------------------------------------------------------------
                */

                $sourceInvoice
                    ->salesOrder()
                    ->where(
                        'order_status',
                        'completed'
                    )
                    ->update([
                        'order_status' =>
                            'invoiced',
                    ]);
            }

            $remainingMergePayment =
                round(
                    $remainingMergePayment
                    - $allocatedFromMerge,
                    2
                );

            if (
                $remainingMergePayment <= 0
            ) {
                break;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | UPDATE SALES ORDER MERGE
        |--------------------------------------------------------------------------
        */

        if (
            $activeMerge->salesOrder
        ) {

            $activeMerge
                ->salesOrder
                ->update([
                    'order_status' =>
                        $outstanding <= 0
                            ? 'completed'
                            : 'invoiced',
                ]);
        }
    }

private function isInvoiceWarehouseReady(Invoice $invoice): bool
{
    if ($invoice->invoice_type === 'gabungan') {

        $sourceSalesOrderIds = DB::table('invoice_sales_orders')
            ->where('invoice_id', $invoice->id)
            ->pluck('sales_order_id');

        if ($sourceSalesOrderIds->isEmpty()) {
            return false;
        }

        foreach ($sourceSalesOrderIds as $soId) {
            $task = WarehouseTask::query()
                ->where('sales_order_id', $soId)
                ->latest('created_at')
                ->first();

            if (!$task || $task->status !== 'completed') {
                return false;
            }
        }

        return true;
    }

    $invoice->loadMissing('warehouseTask');

    return optional($invoice->warehouseTask)->status === 'completed';
}

private function findActiveMergedInvoice(
    Invoice $invoice
): ?Invoice {
    $current = $invoice;
    $visited = [];

    while ($current) {
        if (in_array($current->id, $visited, true)) {
            return null;
        }

        $visited[] = $current->id;

        if (!empty($current->merged_into_invoice_id)) {
            $current = Invoice::query()
                ->find($current->merged_into_invoice_id);

            if (!$current) {
                return null;
            }

            continue;
        }

        break;
    }

    if (
        $current &&
        $current->id !== $invoice->id &&
        $current->invoice_type === 'gabungan'
    ) {
        return $current;
    }

    /*
    |--------------------------------------------------------------------------
    | FALLBACK: CEK MELALUI PIVOT
    |--------------------------------------------------------------------------
    */

    if ($invoice->sales_order_id) {
        $mergeInvoiceId = DB::table('invoice_sales_orders')
            ->join(
                'invoices',
                'invoices.id',
                '=',
                'invoice_sales_orders.invoice_id'
            )
            ->where(
                'invoice_sales_orders.sales_order_id',
                $invoice->sales_order_id
            )
            ->where(
                'invoices.invoice_type',
                'gabungan'
            )
            ->where(
                'invoices.id',
                '!=',
                $invoice->id
            )
            ->orderByDesc('invoices.id')
            ->value('invoices.id');

        if ($mergeInvoiceId) {
            return Invoice::query()->find($mergeInvoiceId);
        }
    }

    return null;
}

    private function getOriginalInvoicesForMerge(
        Invoice $mergeInvoice
    ) {

        $sourceIds =
            DB::table(
                'invoice_sales_orders'
            )
                ->where(
                    'invoice_id',
                    $mergeInvoice->id
                )
                ->pluck(
                    'sales_order_id'
                );

        if (
            $sourceIds->isEmpty()
        ) {
            return collect();
        }

        return Invoice::query()
            ->where(
                'invoice_type',
                'normal'
            )
            ->whereIn(
                'sales_order_id',
                $sourceIds
            )
            ->orderBy('id')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | MERGE HISTORY
    |--------------------------------------------------------------------------
    |
    | MERGE-001 -> MERGE-002 -> MERGE-003
    |
    | Jika aktif MERGE-003:
    |
    | return:
    | MERGE-003
    | MERGE-002
    | MERGE-001
    |
    */

    private function getMergeInvoiceHistory(
        Invoice $activeMerge
    ) {

        $result =
            collect();

        $current =
            $activeMerge;

        $visited =
            [];

        while ($current) {

            if (
                in_array(
                    $current->id,
                    $visited,
                    true
                )
            ) {
                break;
            }

            $visited[] =
                $current->id;

            $result->push(
                $current
            );

            /*
            |--------------------------------------------------------------------------
            | CARI MERGE SEBELUMNYA
            |--------------------------------------------------------------------------
            */

            $previous =
                Invoice::query()
                    ->where(
                        'invoice_type',
                        'gabungan'
                    )
                    ->where(
                        'merged_into_invoice_id',
                        $current->id
                    )
                    ->first();

            if (!$previous) {
                break;
            }

            $current =
                $previous;
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATED ORDER
    |--------------------------------------------------------------------------
    */

    private function validatedOrder(
        Request $request,
        ?SalesOrder $order = null
    ): array {
        if ($request->input('order_status') === 'ready_invoice') {
            $request->merge(['order_status' => 'ready_to_invoice']);
        }

        if ($request->filled('customer_po_number')) {
            $request->merge([
                'customer_po_number' => trim((string) $request->input('customer_po_number')),
            ]);
        }

        $data = $request->validate([
            'customer_id' =>
                [
                    'nullable',
                    'exists:master_customers,id',
                ],

            'customer_name' =>
                [
                    'nullable',
                    'string',
                    'max:255',
                ],

            'customer_po_number' =>
                [
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique(
                        'sales_orders',
                        'customer_po_number'
                    )->ignore(
                        $order?->id
                    ),
                    function (string $attribute, mixed $value, \Closure $fail) use ($order): void {
                        $normalized = strtolower(trim((string) $value));
                        if ($normalized === '') {
                            return;
                        }
                        $exists = SalesOrder::query()
                            ->whereRaw('LOWER(TRIM(customer_po_number)) = ?', [$normalized])
                            ->when($order?->id, fn ($q) => $q->where('id', '!=', $order->id))
                            ->exists();
                        if ($exists) {
                            $fail("Nomor PO '{$value}' sudah pernah digunakan pada transaksi lain. Harap masukkan nomor PO yang unik.");
                        }
                    },
                ],

            'po_date' =>
                [
                    'nullable',
                    'date',
                ],

            'order_date' =>
                [
                    'required',
                    'date',
                ],

            'faktur_number' =>
                [
                    'nullable',
                    'string',
                    'max:64',
                ],

            'sales_type' =>
                [
                    'nullable',
                    'string',
                    'max:100',
                ],

            'order_status' =>
                [
                    'required',
                    'in:draft,stock_check,invoice,invoiced,cancel,cancelled,ready_to_invoice,ready_invoice,pending_stock,partial_delivery,delivered,completed',
                ],

            'is_pre_order' =>
                [
                    'nullable',
                ],

            'pre_order_eta' =>
                [
                    'nullable',
                    'date',
                ],

            'discount_amount' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                ],

            'dp_amount' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                ],

            'apply_ppn' =>
                [
                    'nullable',
                ],

            'is_tax_inclusive' =>
                [
                    'nullable',
                ],

            'nearby_tax_mode' =>
                [
                    'nullable',
                    'in:pajak,non_pajak',
                ],

            'pre_order_notes' =>
                [
                    'nullable',
                    'string',
                ],

            'notes' =>
                [
                    'nullable',
                    'string',
                ],

            'items' =>
                [
                    'required',
                    'array',
                    'min:1',
                ],

            'items.*.product_code' =>
                [
                    'required',
                    'exists:supplier_products,id',
                ],

            'items.*.product_name' =>
                [
                    'nullable',
                    'string',
                    'max:255',
                ],

            'items.*.rack_id' =>
                [
                    'nullable',
                    'string',
                    'max:255',
                ],

            'items.*.unit' =>
                [
                    'required',
                    'string',
                    'max:50',
                ],

            'items.*.quantity' =>
                [
                    'required',
                    'numeric',
                    'min:0.01',
                ],

            'items.*.unit_price' =>
                [
                    'required',
                    'numeric',
                    'min:0',
                ],

            'items.*.discount_1' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:100',
                ],

            'items.*.discount_2' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:100',
                ],

            'items.*.discount_3' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:100',
                ],

            'items.*.discount_4' =>
                [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:100',
                ],
        ]);

        $data['is_pre_order'] =
            $request->boolean(
                'is_pre_order'
            );

        $data['pre_order_eta'] =
            $request->input(
                'pre_order_eta'
            ) ?: null;

        $data['dp_amount'] =
            (float) (
                $request->input(
                    'dp_amount'
                ) ?? 0
            );

        $data['discount_amount'] =
            (float) (
                $request->input(
                    'discount_amount'
                ) ?? 0
            );

        $data['apply_ppn'] =
            $request->boolean('apply_ppn') || ($request->input('apply_ppn') == '1');

        $data['is_tax_inclusive'] =
            $request->boolean('is_tax_inclusive') || ($request->input('is_tax_inclusive') == '1');

        $data['pre_order_notes'] =
            $request->input(
                'pre_order_notes'
            ) ?: null;

        if (($data['order_status'] ?? '') === 'ready_invoice') {
            $data['order_status'] = 'ready_to_invoice';
        }

        if (($data['order_status'] ?? '') === 'invoice') {
            $data['order_status'] = 'invoiced';
        }

        if (($data['order_status'] ?? '') === 'cancel') {
            $data['order_status'] = 'cancelled';
        }

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | CALCULATE ORDER TOTALS
    |--------------------------------------------------------------------------
    */

    private function calculateOrderTotals(
        array $data,
        array $items
    ): array {
        if (($data['sales_type'] ?? null) === 'nearby_store' && !empty($data['nearby_tax_mode'])) {
            $data['apply_ppn'] = $data['nearby_tax_mode'] === 'pajak' ? '1' : '0';
        }
        unset($data['nearby_tax_mode']);

        $applyPpn = !empty($data['apply_ppn']);
        $isTaxInclusive = $applyPpn && !empty($data['is_tax_inclusive']);
        $discountInput = round((float) ($data['discount_amount'] ?? 0), 2);

        if ($isTaxInclusive) {
            $inclusiveSubtotal = 0.0;
            $subtotalDpp = 0.0;

            foreach ($items as $item) {
                $qty = (float) ($item['quantity'] ?? 0);
                $incPrice = round((float) ($item['unit_price'] ?? 0), 2);
                $discMultiplier =
                    (1 - ((float) ($item['discount_1'] ?? 0) / 100))
                    * (1 - ((float) ($item['discount_2'] ?? 0) / 100))
                    * (1 - ((float) ($item['discount_3'] ?? 0) / 100))
                    * (1 - ((float) ($item['discount_4'] ?? 0) / 100));

                $inclusiveSubtotal += round($qty * $incPrice * $discMultiplier, 2);

                $dppPrice = round($incPrice / 1.11, 2);
                $subtotalDpp += round($qty * $dppPrice * $discMultiplier, 2);
            }

            $inclusiveSubtotal = round($inclusiveSubtotal, 2);
            $subtotalDpp = round($subtotalDpp, 2);
            $grandTotal = round(max(0, $inclusiveSubtotal - $discountInput), 2);
            $discountDpp = $discountInput > 0 ? round($discountInput / 1.11, 2) : 0.0;
            $taxableBase = round(max(0, $subtotalDpp - $discountDpp), 2);

            if ($taxableBase > $grandTotal) {
                $taxableBase = $grandTotal;
                $subtotalDpp = round($taxableBase + $discountDpp, 2);
            }

            $taxAmount = round(max(0, $grandTotal - $taxableBase), 2);

            return array_merge(
                $data,
                [
                    'is_tax_inclusive' => true,
                    'subtotal' => $subtotalDpp,
                    'discount_amount' => $discountDpp,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                ]
            );
        }

        $subtotal = round(
            (float) collect($items)
                ->sum(
                    function ($item) {
                        $qty = (float) ($item['quantity'] ?? 0);
                        $price = (float) ($item['unit_price'] ?? 0);

                        $net =
                            $price
                            * (1 - ((float) ($item['discount_1'] ?? 0) / 100))
                            * (1 - ((float) ($item['discount_2'] ?? 0) / 100))
                            * (1 - ((float) ($item['discount_3'] ?? 0) / 100))
                            * (1 - ((float) ($item['discount_4'] ?? 0) / 100));

                        return round($qty * $net, 2);
                    }
                ),
            2
        );

        $discountAmount = $discountInput;
        $taxableBase = round(max(0, $subtotal - $discountAmount), 2);

        $taxAmount = 0.0;
        if ($applyPpn) {
            $taxAmount = round($taxableBase * 0.11, 2);
        } elseif (!empty($data['tax_amount'])) {
            $taxAmount = round((float) $data['tax_amount'], 2);
        }

        $grandTotal = round(max(0, $taxableBase + $taxAmount), 2);

        return array_merge(
            $data,
            [
                'is_tax_inclusive' => false,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SYNC ITEMS
    |--------------------------------------------------------------------------
    */

    private function syncItems(
        SalesOrder $order,
        array $items
    ): void {

        $products =
            SupplierProduct::query()
                ->whereIn(
                    'id',
                    collect($items)
                        ->pluck(
                            'product_code'
                        )
                        ->filter()
                        ->values()
                )
                ->get()
                ->keyBy('id');

        $isTaxInclusive = (bool) ($order->is_tax_inclusive ?? false);

        foreach (
            $items
            as $item
        ) {

            $product =
                $products->get(
                    $item['product_code']
                );

            $quantity =
                (float) $item['quantity'];

            $rawInputPrice =
                round((float) $item['unit_price'], 2);

            $inclusiveUnitPrice = $isTaxInclusive ? $rawInputPrice : null;
            $unitPrice = $isTaxInclusive ? round($rawInputPrice / 1.11, 2) : $rawInputPrice;

            $d1 =
                (float) (
                    $item['discount_1']
                    ?? 0
                );

            $d2 =
                (float) (
                    $item['discount_2']
                    ?? 0
                );

            $d3 =
                (float) (
                    $item['discount_3']
                    ?? 0
                );

            $d4 =
                (float) (
                    $item['discount_4']
                    ?? 0
                );

            $netUnitPrice =
                $unitPrice
                * (1 - $d1 / 100)
                * (1 - $d2 / 100)
                * (1 - $d3 / 100)
                * (1 - $d4 / 100);

            $order->items()->create([
                'product_code' =>
                    $product->id,

                'product_name' =>
                    $product->item_name,

                'rack_id' =>
                    $item['rack_id'] ?? null,

                'unit' =>
                    $product->unit
                    ?: $item['unit'],

                'quantity' =>
                    $quantity,

                'unit_price' =>
                    $unitPrice,

                'inclusive_unit_price' =>
                    $inclusiveUnitPrice,

                'discount_1' =>
                    $d1,

                'discount_2' =>
                    $d2,

                'discount_3' =>
                    $d3,

                'discount_4' =>
                    $d4,

                'line_total' =>
                    round(
                        $quantity
                        * $netUnitPrice,
                        2
                    ),

                'stock_status' =>
                    'unchecked',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CUSTOMER OPTIONS
    |--------------------------------------------------------------------------
    */

    private function customerOptions()
    {
        return Master_customer::query()
            ->orderBy('nama_customer')
            ->get([
                'id',
                'nama_customer',
                'termin',
            ])
            ->map(
                function ($c) {

                    $c->unpaid_count =
                        $c->unpaid_invoices_count;

                    return $c;
                }
            );
    }

    /*
    |--------------------------------------------------------------------------
    | PRODUCT OPTIONS
    |--------------------------------------------------------------------------
    */

    private function productOptions()
    {
        $products = DB::table('supplier_products')
            ->where('status', 'active')
            ->orderBy('item_name')
            ->get([
                'id',
                'sku',
                'part_number',
                'item_name',
                'unit',
                'last_purchase_price',
            ]);

        if ($products->isEmpty()) {
            return collect();
        }

        $gudangProductsByProduct = DB::table('gudang_products')
            ->whereNull('deleted_at')
            ->get([
                'supplier_product_id',
                'rack_id',
                'gudang_type',
                'qty',
                'price',
                'discount',
            ])
            ->groupBy('supplier_product_id');

        $pendingQtyByProduct = DB::table('in_bounds')
            ->selectRaw('supplier_product_id, SUM(CASE WHEN qty_received > COALESCE(qty_allocated, 0) THEN (qty_received - COALESCE(qty_allocated, 0)) ELSE 0 END) as pending_qty')
            ->whereIn('status', ['pending', 'partial'])
            ->groupBy('supplier_product_id')
            ->pluck('pending_qty', 'supplier_product_id');

        $allRacks = DB::table('raks')
            ->whereNull('deleted_at')
            ->orderBy('rak_kode')
            ->get(['rak_kode', 'gudang']);

        $racksByCode = [];
        $nearbyRacks = [];
        foreach ($allRacks as $rk) {
            $racksByCode[$rk->rak_kode] = $rk;
            if (stripos((string) $rk->rak_kode, 'NEARBY') !== false) {
                $nearbyRacks[] = $rk;
            }
        }

        $catalogBySku = [];
        $catalogPriceBySku = [];
        $catalogPriceByName = [];

        $catalogRows = DB::table('products')->get([
            'seller_sku',
            'product_name',
            'variation_value',
            'price',
        ]);

        foreach ($catalogRows as $row) {
            if (!empty($row->seller_sku)) {
                $catalogBySku[$row->seller_sku] = $row;
                if (!isset($catalogPriceBySku[$row->seller_sku]) && (float) $row->price > 0) {
                    $catalogPriceBySku[$row->seller_sku] = (float) $row->price;
                }
            }
            if (!empty($row->product_name)) {
                $nameKey = mb_strtolower(trim((string) $row->product_name));
                if (!isset($catalogPriceByName[$nameKey]) && (float) $row->price > 0) {
                    $catalogPriceByName[$nameKey] = (float) $row->price;
                }
            }
        }

        return $products->map(function ($product) use (
            $gudangProductsByProduct,
            $pendingQtyByProduct,
            $racksByCode,
            $nearbyRacks,
            $catalogBySku,
            $catalogPriceBySku,
            $catalogPriceByName
        ) {
            $rawItemName = (string) ($product->item_name ?? '');
            $itemName = $rawItemName;
            $unitStr = $product->unit ?: 'pcs';

            $cat = !empty($product->sku) ? ($catalogBySku[$product->sku] ?? null) : null;
            if ($cat && !empty($cat->variation_value)) {
                $vVal = trim((string) $cat->variation_value);
                if ($vVal !== '' && !str_contains(strtolower($itemName), strtolower($vVal))) {
                    $itemName .= " [Variasi: {$vVal}]";
                }
            }

            $gProducts = $gudangProductsByProduct->get($product->id, collect());

            $availableStock = 0;
            $locations = [];
            $racksList = [];
            $seenRackCodes = [];

            $bestPricedGp = null;
            $firstPositiveQtyGp = null;
            $firstGp = null;

            foreach ($gProducts as $gp) {
                if ($firstGp === null) {
                    $firstGp = $gp;
                }

                $qty = (float) $gp->qty;
                $availableStock += $qty;

                $rackObj = $gp->rack_id !== null ? ($racksByCode[$gp->rack_id] ?? null) : null;
                $rakKode = $rackObj->rak_kode ?? $gp->rack_id ?? '-';

                if ($qty > 0) {
                    if ($firstPositiveQtyGp === null) {
                        $firstPositiveQtyGp = $gp;
                    }

                    $gType = strtoupper((string) ($gp->gudang_type ?: 'JS'));
                    $locations[] = "{$gType}: {$rakKode} ({$gp->qty} {$unitStr})";

                    $rackCodeVal = $rackObj->rak_kode ?? $gp->rack_id;
                    if ($rackCodeVal) {
                        $gt = strtoupper((string) ($gp->gudang_type ?: ($rackObj->gudang ?? 'JS')));
                        $racksList[] = [
                            'rack_id' => $rackCodeVal,
                            'gudang_type' => $gt,
                            'qty' => $qty,
                            'label' => "Rak {$rackCodeVal} [{$gt}] (Tersedia: {$gp->qty} {$unitStr})",
                        ];
                        $seenRackCodes[strtoupper((string) $rackCodeVal)] = true;
                    }
                }

                if ((float) $gp->price > 0) {
                    if ($bestPricedGp === null || $qty > (float) $bestPricedGp->qty) {
                        $bestPricedGp = $gp;
                    }
                }
            }

            $pendingStock = (int) ($pendingQtyByProduct[$product->id] ?? 0);
            if ($pendingStock > 0) {
                $locations[] = "Pending belum di rak: +{$pendingStock} {$unitStr}";
            }

            if (empty($locations)) {
                if ($firstGp !== null) {
                    $gType = strtoupper((string) ($firstGp->gudang_type ?: 'JS'));
                    $firstRackObj = $firstGp->rack_id !== null ? ($racksByCode[$firstGp->rack_id] ?? null) : null;
                    $rakKode = $firstRackObj->rak_kode ?? $firstGp->rack_id ?? '-';
                    $locations[] = "{$gType}: {$rakKode} (0 {$unitStr})";
                } else {
                    $locations[] = '- Belum di Rak -';
                }
            }

            // Selalu sediakan opsi rak NEARBY walaupun stok produk kosong (0)
            if (!empty($nearbyRacks)) {
                foreach ($nearbyRacks as $nr) {
                    $nrKey = strtoupper((string) $nr->rak_kode);
                    if (!isset($seenRackCodes[$nrKey])) {
                        $nrGudang = strtoupper((string) ($nr->gudang ?: 'NEARBY'));
                        $racksList[] = [
                            'rack_id' => $nr->rak_kode,
                            'gudang_type' => $nrGudang,
                            'qty' => 0,
                            'label' => "Rak {$nr->rak_kode} [{$nrGudang}] (Nearby / Tanpa Stok)",
                        ];
                        $seenRackCodes[$nrKey] = true;
                    }
                }
            } elseif (!isset($seenRackCodes['NEARBY'])) {
                $racksList[] = [
                    'rack_id' => 'NEARBY',
                    'gudang_type' => 'NEARBY',
                    'qty' => 0,
                    'label' => 'Rak NEARBY (Toko / Cabang Terdekat)',
                ];
            }

            $gProduct = $bestPricedGp ?: ($firstPositiveQtyGp ?: $firstGp);

            $price = ($gProduct && (float) $gProduct->price > 0)
                ? (float) $gProduct->price
                : (float) ($product->last_purchase_price ?? 0);

            if ($price <= 0) {
                if (!empty($product->sku) && isset($catalogPriceBySku[$product->sku])) {
                    $price = $catalogPriceBySku[$product->sku];
                } else {
                    $nameKey = mb_strtolower(trim($itemName));
                    $rawNameKey = mb_strtolower(trim($rawItemName));
                    if (isset($catalogPriceByName[$nameKey])) {
                        $price = $catalogPriceByName[$nameKey];
                    } elseif (isset($catalogPriceByName[$rawNameKey])) {
                        $price = $catalogPriceByName[$rawNameKey];
                    }
                }
            }

            return (object) [
                'id' => $product->id,
                'sku' => $product->sku,
                'part_number' => $product->part_number,
                'item_name' => $itemName,
                'unit' => $unitStr,
                'last_purchase_price' => (float) ($product->last_purchase_price ?? 0),
                'custom_price' => $price,
                'discount_percent' => $gProduct ? (float) ($gProduct->discount ?? 0) : 0,
                'available_stock' => $availableStock,
                'pending_stock' => $pendingStock,
                'warehouse_location' => implode(' | ', $locations),
                'racks_list' => $racksList,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | DOCUMENT NUMBER
    |--------------------------------------------------------------------------
    */

    private function ensureInvoiceAndWarehouseTaskForOrder(SalesOrder $order, bool $forceRegenerateInvoiceNumber = false): void
    {
        $existingInvoice = null;
        if (!empty($order->invoice_id)) {
            $existingInvoice = Invoice::query()->find($order->invoice_id);
        }
        if (!$existingInvoice) {
            $existingInvoice = Invoice::query()->where('sales_order_id', $order->id)->latest('id')->first();
        }

        $taxAmount = round((float) ($order->tax_amount ?? 0), 2);
        $subtotal = round((float) ($order->subtotal ?? 0), 2);
        $grandTotal = round((float) ($order->grand_total ?? ($subtotal + $taxAmount)), 2);

        $taxType = $taxAmount > 0
            ? 'sjb_pajak'
            : ($order->sales_type === 'js' ? 'js' : 'sjb_non_pajak');

        $isNearby = ($order->sales_type === 'nearby_store');
        $orderDate = $order->order_date
            ? \Carbon\Carbon::parse($order->order_date)
            : now();
        $orderDateStr = $orderDate->toDateString();
        $manualFaktur = trim((string) ($order->faktur_number ?? ''));

        if (!$existingInvoice) {
            $resolvedFaktur = $taxType === 'sjb_pajak'
                ? ($manualFaktur !== '' ? $manualFaktur : $this->nextFakturNumber($taxType, $orderDate))
                : null;

            $existingInvoice = Invoice::query()->create([
                'sales_order_id' => $order->id,
                'invoice_number' => $this->nextInvoiceNumberByTaxType($taxType, $orderDate, $isNearby),
                'invoice_type' => 'normal',
                'tax_type' => $taxType,
                'faktur_number' => $resolvedFaktur,
                'invoice_date' => $orderDateStr,
                'due_date' => null,
                'status' => 'outstanding',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'paid_amount' => 0,
                'outstanding_amount' => $grandTotal,
            ]);
        } elseif (($existingInvoice->invoice_type ?? 'normal') === 'normal' && $existingInvoice->status !== 'cancelled') {
            $paid = (float) ($existingInvoice->paid_amount ?? 0);
            $outstanding = round(max(0, $grandTotal - $paid), 2);
            $fakturNumber = $taxType === 'sjb_pajak'
                ? ($manualFaktur !== '' ? $manualFaktur : ($existingInvoice->faktur_number ?: $this->nextFakturNumber('sjb_pajak', $orderDate)))
                : null;

            $existingInvDateStr = $existingInvoice->invoice_date
                ? \Carbon\Carbon::parse($existingInvoice->invoice_date)->toDateString()
                : null;
            $existingInvYm = $existingInvDateStr ? substr($existingInvDateStr, 0, 7) : null;
            $newOrderYm = substr($orderDateStr, 0, 7);
            $monthChanged = ($existingInvYm !== null && $existingInvYm !== $newOrderYm);
            $shouldRegenerateNumber = ($monthChanged && $paid <= 0) || $forceRegenerateInvoiceNumber;
            $oldInvoiceNumber = $existingInvoice->invoice_number;
            $newInvoiceNumber = $shouldRegenerateNumber
                ? $this->nextInvoiceNumberByTaxType($taxType, $orderDate, $isNearby)
                : $oldInvoiceNumber;

            $hasMeaningfulChange =
                (string) $existingInvoice->tax_type !== (string) $taxType
                || round((float) $existingInvoice->subtotal, 2) !== $subtotal
                || round((float) $existingInvoice->tax_amount, 2) !== $taxAmount
                || round((float) $existingInvoice->grand_total, 2) !== $grandTotal
                || (string) ($existingInvoice->faktur_number ?? '') !== (string) ($fakturNumber ?? '')
                || (string) ($existingInvDateStr ?? '') !== $orderDateStr
                || (string) $oldInvoiceNumber !== (string) $newInvoiceNumber;

            $updatePayload = [
                'invoice_number' => $newInvoiceNumber,
                'tax_type' => $taxType,
                'faktur_number' => $fakturNumber,
                'invoice_date' => $orderDateStr,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'outstanding_amount' => $outstanding,
                'status' => $outstanding <= 0 ? 'paid' : 'outstanding',
            ];

            if ($hasMeaningfulChange) {
                $oldTotalFmt = number_format((float) $existingInvoice->grand_total, 0, ',', '.');
                $newTotalFmt = number_format($grandTotal, 0, ',', '.');
                $revNote = "Perubahan data/nominal Sales Order (Rp {$oldTotalFmt} -> Rp {$newTotalFmt})";
                if ((string) $oldInvoiceNumber !== (string) $newInvoiceNumber) {
                    $revNote .= " | Nomor Invoice diperbarui: {$oldInvoiceNumber} -> {$newInvoiceNumber}";
                }
                $updatePayload['is_revised'] = true;
                $updatePayload['revision_count'] = ((int) ($existingInvoice->revision_count ?? 0)) + 1;
                $updatePayload['revised_at'] = now();
                $updatePayload['revised_by'] = auth()->user()?->name ?? 'Admin';
                $updatePayload['revision_note'] = $revNote;
            }

            $existingInvoice->update($updatePayload);
        }

        $warehouseTask = WarehouseTask::query()->firstOrCreate(
            ['invoice_id' => $existingInvoice->id],
            [
                'id' => WarehouseTask::generateId(),
                'sales_order_id' => $order->id,
                'assigned_to' => null,
                'status' => 'waiting',
                'note' => 'Auto task dari Sales Order ' . $order->id,
            ]
        );

        $order->update([
            'invoice_id' => $existingInvoice->id,
            'order_status' => 'invoiced',
            'warehouse_task_reference' => $warehouseTask->id,
        ]);

        StockSyncService::syncSalesOrderStock($order);
    }

    private function nextInvoiceNumberByTaxType(string $taxType, $date = null, bool $isNearby = false): string
    {
        $refDate = $date ? \Carbon\Carbon::parse($date) : now();

        if ($isNearby) {
            $ymShort = $refDate->format('ym');
            $pattern = "TT-{$ymShort}%";

            $existingNumbers = Invoice::query()
                ->where('invoice_number', 'like', $pattern)
                ->pluck('invoice_number');

            $maxSeq = 0;
            foreach ($existingNumbers as $num) {
                if (preg_match('/^TT-\d{4}(\d+)$/', (string) $num, $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }

            $nextSeq = str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
            return "TT-{$ymShort}{$nextSeq}";
        }

        $prefix = match ($taxType) {
            'sjb_pajak' => 'F',
            'js' => 'J',
            default => 'C',
        };

        $ymDash = $refDate->format('Y-m');
        $pattern = "{$prefix}-{$ymDash}-%";

        $existingNumbers = Invoice::query()
            ->where('invoice_number', 'like', $pattern)
            ->pluck('invoice_number');

        $maxSeq = 0;
        foreach ($existingNumbers as $num) {
            if (preg_match('/-(\d+)$/', (string) $num, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$ymDash}-{$nextSeq}";
    }

    private function nextDocumentNumber(
        string $prefix
    ): string {
        if ($prefix === 'PAY') {
            return InvoicePayment::generatePaymentNumber();
        }

        $ym = now()->format('Ym');
        $pattern = "{$prefix}-{$ym}-%";

        $existingNumbers = match ($prefix) {
            'INV' => Invoice::query()->where('invoice_number', 'like', $pattern)->pluck('invoice_number'),
            'PAY' => InvoicePayment::query()->where('payment_number', 'like', $pattern)->pluck('payment_number'),
            'SJ' => DeliveryNote::query()->where('delivery_note_number', 'like', $pattern)->pluck('delivery_note_number'),
            default => collect(),
        };

        $maxSeq = 0;
        foreach ($existingNumbers as $num) {
            if (preg_match('/-(\d+)$/', (string) $num, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        // Untuk INV, jika belum ada yang memakai format INV-YYYYMM-XXXX, lanjutkan dari nomor urut ID terakhir bulan ini
        if ($prefix === 'INV' && $maxSeq === 0) {
            $existingIds = Invoice::query()->where('id', 'like', "INV-{$ym}-%")->pluck('id');
            foreach ($existingIds as $idVal) {
                if (preg_match('/-(\d+)$/', (string) $idVal, $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
        }

        $nextSeq = str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$ym}-{$nextSeq}";
    }

    private function nextFakturNumber(
        string $taxType = 'sjb_pajak',
        $date = null
    ): ?string {
        // Jika bukan SJB Pajak, nomor seri faktur pajak tidak diperlukan
        if ($taxType !== 'sjb_pajak') {
            return null;
        }

        $refDate = $date ? \Carbon\Carbon::parse($date) : now();

        $year = $refDate->format('y');
        $month = $refDate->format('m');
        $prefix = 'SJB';
        $pattern = "{$prefix}/{$year}/{$month}/%";

        // Gunakan nomor urut tertinggi (bukan count) agar tidak bentrok jika ada nomor sebelumnya yang terhapus atau berbeda batas UTC bulan.
        $existingNumbers = \App\Models\Invoice::where('faktur_number', 'like', $pattern)
            ->lockForUpdate()
            ->pluck('faktur_number');

        $maxSeq = 0;
        foreach ($existingNumbers as $num) {
            if (preg_match('/\/(\d+)$/', (string) $num, $m)) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $sequence = str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}/{$year}/{$month}/{$sequence}";
    }

    public function printDraft(SalesOrder $salesOrder)
    {
        $salesOrder->load(['items', 'customer', 'invoice']);

        $pdf = Pdf::loadView('sales-finance.pdf.draft-order', [
            'orders' => collect([$salesOrder]),
            'printedBy' => auth()->user()?->name ?? 'Admin',
            'printedAt' => now(),
        ]);
        $pdf->setPaper('a4', 'portrait');

        $safeId = str_replace(['/', '\\'], '-', (string) $salesOrder->id);
        return $pdf->stream("Draft-SO-{$safeId}.pdf");
    }

    public function printDraftBatch(Request $request)
    {
        $rawIds = $request->query('ids', '');
        $ids = is_array($rawIds)
            ? array_values(array_filter(array_map('trim', $rawIds)))
            : array_values(array_filter(array_map('trim', explode(',', (string) $rawIds))));

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal 1 Order Draft untuk dicetak.');
        }

        $orders = SalesOrder::query()
            ->with(['items', 'customer', 'invoice'])
            ->whereIn('id', $ids)
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return back()->with('error', 'Order Draft yang dipilih tidak ditemukan.');
        }

        $pdf = Pdf::loadView('sales-finance.pdf.draft-order', [
            'orders' => $orders,
            'printedBy' => auth()->user()?->name ?? 'Admin',
            'printedAt' => now(),
        ]);
        $pdf->setPaper('a4', 'portrait');

        $filename = $orders->count() === 1
            ? 'Draft-SO-' . str_replace(['/', '\\'], '-', (string) $orders->first()->id) . '.pdf'
            : 'Draft-SO-Terpilih-' . now()->format('Ymd-His') . '.pdf';

        return $pdf->stream($filename);
    }

    /**
     * Gabungkan TT Nearby terpilih (selektif) menjadi 1 Invoice Nearby (Non-Pajak / Pajak)
     */
    public function mergeNearbyInvoices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['required', 'distinct', 'exists:invoices,id'],
            'target_tax_type' => ['required', 'in:sjb_non_pajak,sjb_pajak'],
            'invoice_date' => ['required', 'date'],
            'faktur_number' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'invoice_ids.required' => 'Pilih minimal 1 TT Nearby yang ingin digabungkan.',
        ]);

        try {
            $newInvoice = DB::transaction(function () use ($data) {
                $sourceInvoices = Invoice::query()
                    ->with(['salesOrder.items', 'salesOrder.customer', 'payments'])
                    ->whereIn('id', $data['invoice_ids'])
                    ->lockForUpdate()
                    ->get();

                if ($sourceInvoices->isEmpty()) {
                    throw new \RuntimeException('Tidak ada TT Nearby valid yang ditemukan.');
                }

                $firstOrder = $sourceInvoices->first()->salesOrder;
                $targetTaxType = $data['target_tax_type'];
                $invoiceDate = $data['invoice_date'];

                $combinedSubtotal = 0.0;
                $combinedPaid = 0.0;
                $sourceNumbers = [];
                $mergedItems = [];

                foreach ($sourceInvoices as $inv) {
                    if ($inv->status === 'cancelled' || !empty($inv->merged_into_invoice_id)) {
                        throw new \RuntimeException("Transaksi {$inv->invoice_number} sudah dibatalkan atau sudah pernah digabungkan.");
                    }
                    $combinedSubtotal += (float) $inv->subtotal;
                    $combinedPaid += (float) $inv->paid_amount;
                    $sourceNumbers[] = $inv->invoice_number;

                    if ($inv->salesOrder && $inv->salesOrder->items) {
                        foreach ($inv->salesOrder->items as $it) {
                            $mergedItems[] = $it;
                        }
                    }
                }

                $combinedSubtotal = round($combinedSubtotal, 2);
                $taxAmount = $targetTaxType === 'sjb_pajak' ? round($combinedSubtotal * 0.11, 2) : 0.0;
                $grandTotal = round($combinedSubtotal + $taxAmount, 2);
                $outstanding = round(max(0, $grandTotal - $combinedPaid), 2);

                $manualFaktur = trim((string) ($data['faktur_number'] ?? ''));
                $fakturNumber = $targetTaxType === 'sjb_pajak'
                    ? ($manualFaktur !== '' ? $manualFaktur : $this->nextFakturNumber('sjb_pajak', $invoiceDate))
                    : null;

                $mergedOrder = SalesOrder::query()->create([
                    'customer_id' => $firstOrder?->customer_id,
                    'customer_name' => $firstOrder?->customer_name ?? 'Customer Nearby',
                    'customer_po_number' => 'GAB-TT-' . now()->format('YmdHis'),
                    'order_date' => $invoiceDate,
                    'sales_type' => 'nearby_store',
                    'toko' => 'sjb',
                    'faktur_number' => $fakturNumber,
                    'order_status' => $outstanding <= 0 ? 'completed' : 'invoiced',
                    'stock_status' => 'available',
                    'subtotal' => $combinedSubtotal,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'notes' => trim((string) ($data['notes'] ?? '')) ?: ('Gabungan TT Nearby: ' . implode(', ', $sourceNumbers)),
                ]);

                foreach ($mergedItems as $it) {
                    $mergedOrder->items()->create([
                        'product_code' => $it->product_code,
                        'product_name' => $it->product_name,
                        'rack_id' => $it->rack_id,
                        'unit' => $it->unit,
                        'quantity' => $it->quantity,
                        'delivered_qty' => $it->delivered_qty ?? 0,
                        'available_stock' => $it->available_stock ?? 0,
                        'stock_status' => $it->stock_status ?? 'available',
                        'unit_price' => $it->unit_price,
                        'discount_1' => $it->discount_1 ?? 0,
                        'discount_2' => $it->discount_2 ?? 0,
                        'discount_3' => $it->discount_3 ?? 0,
                        'discount_4' => $it->discount_4 ?? 0,
                        'line_total' => $it->line_total,
                    ]);
                }

                $createdInvoice = Invoice::query()->create([
                    'sales_order_id' => $mergedOrder->id,
                    'invoice_number' => $this->nextInvoiceNumberByTaxType($targetTaxType, $invoiceDate, false),
                    'invoice_type' => 'gabungan',
                    'tax_type' => $targetTaxType,
                    'faktur_number' => $fakturNumber,
                    'invoice_date' => $invoiceDate,
                    'status' => $outstanding <= 0 ? 'paid' : 'outstanding',
                    'subtotal' => $combinedSubtotal,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'paid_amount' => $combinedPaid,
                    'outstanding_amount' => $outstanding,
                    'transferred_from_invoice_numbers' => implode(', ', $sourceNumbers),
                    'transfer_reason' => 'Penggabungan TT Nearby terpilih',
                    'transferred_at' => now(),
                    'transferred_by' => auth()->user()?->name ?? 'Admin',
                ]);

                $mergedOrder->update(['invoice_id' => $createdInvoice->id]);

                foreach ($sourceInvoices as $inv) {
                    foreach ($inv->payments as $pay) {
                        $pay->update(['invoice_id' => $createdInvoice->id]);
                    }
                    $inv->update([
                        'status' => 'cancelled',
                        'outstanding_amount' => 0,
                        'merged_into_invoice_id' => $createdInvoice->id,
                        'transferred_to_invoice_id' => $createdInvoice->id,
                        'transferred_to_invoice_number' => $createdInvoice->invoice_number,
                    ]);
                    if ($inv->salesOrder) {
                        $inv->salesOrder->update([
                            'merged_into_sales_order_id' => $mergedOrder->id,
                        ]);
                    }
                }

                return $createdInvoice;
            });

            return redirect()
                ->route('sales-finance.invoices.nearby')
                ->with('status', "TT Nearby terpilih berhasil digabung menjadi Invoice {$newInvoice->invoice_number}.");
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menggabungkan TT Nearby'));
        }
    }

    /*
    |--------------------------------------------------------------------------
    | INVOICE PDF
    |--------------------------------------------------------------------------
    */

    public function invoicePdf(
        Request $request,
        Invoice $invoice
    ) {
        $invoice->load([
            'salesOrder.customer',
            'salesOrder.items',
            'salesOrders.items',
            'salesOrders.customer',
            'payments',
            'deliveryNote',
            'warehouseTask',
        ]);

        $custom = [
            'invoice_number' => $request->input('invoice_number'),
            'po_number' => $request->input('po_number'),
            'invoice_date' => $request->input('invoice_date'),
            'due_date' => $request->input('due_date'),
            'faktur_pajak' => $request->input('faktur_pajak'),
            'notes' => $request->input('notes'),
            'customer_name' => $request->input('customer_name'),
            'customer_address' => $request->input('customer_address'),
            'items' => $request->input('items'),
            'subtotal' => $request->input('subtotal'),
            'tax_amount' => $request->input('tax_amount'),
            'grand_total' => $request->input('grand_total'),
            'terbilang' => $request->input('terbilang'),
            'signer_name' => $request->input('signer_name', 'FENIKI'),
            'signer_title' => $request->input('signer_title', 'DIREKTUR'),
            'user_name' => $request->input('user_name', auth()->user()?->name ?? 'SALSA'),
            'computer_name' => $request->input('computer_name', 'JAYA'),
            'paper_size' => $request->input('paper_size', 'b5_landscape'),
            'font_mode' => $request->input('font_mode', 'dotmatrix'),
            'show_logo' => $request->has('show_logo') ? $request->boolean('show_logo') : false,
        ];

        // Mode Cetak Langsung Browser (Direct HTML Print dengan window.print)
        if ($request->input('action') === 'print_html' || $request->input('mode') === 'html') {
            return view('sales-finance.pdf.invoice', [
                'invoice' => $invoice,
                'custom' => $custom,
                'isHtmlPrint' => true,
            ]);
        }

        $pdf = Pdf::loadView('sales-finance.pdf.invoice', [
            'invoice' => $invoice,
            'custom' => $custom,
            'isHtmlPrint' => false,
        ]);

        $paperSize = $custom['paper_size'] ?? 'b5_landscape';
        switch ($paperSize) {
            case 'b5_landscape':
                // Kertas B5 Landscape (250mm x 176mm)
                $pdf->setPaper([0, 0, 708.66, 498.9], 'portrait');
                break;
            case 'b5_portrait':
                // Kertas B5 Portrait (176mm x 250mm)
                $pdf->setPaper([0, 0, 498.9, 708.66], 'portrait');
                break;
            case 'continuous_full':
                // Continuous form 1 lembar penuh (8.5" x 11" / 9.5" x 11")
                $pdf->setPaper([0, 0, 612, 792], 'portrait');
                break;
            case 'a4_landscape':
                $pdf->setPaper('a4', 'landscape');
                break;
            case 'a4_portrait':
                $pdf->setPaper('a4', 'portrait');
                break;
            case 'continuous_half':
            default:
                // Continuous Form Bagi 2 (8.5" x 5.5" / 9.5" x 5.5" Wartel) - Epson LX-310
                $pdf->setPaper([0, 0, 612, 396], 'portrait');
                break;
        }

        $displayNumber = !empty($custom['invoice_number'])
            ? $custom['invoice_number']
            : ($invoice->invoice_number ?? $invoice->id);
        $safeInvoiceNumber = str_replace(['/', '\\'], '-', $displayNumber);

        if ($request->input('action') === 'stream' || $request->input('preview') == 1) {
            return $pdf->stream('Faktur-' . $safeInvoiceNumber . '.pdf');
        }

        return $pdf->download('Faktur-' . $safeInvoiceNumber . '.pdf');
    }

    /*
    |--------------------------------------------------------------------------
    | PRINT DELIVERY NOTE
    |--------------------------------------------------------------------------
    */

    public function printDeliveryNote(
        DeliveryNote $deliveryNote
    ) {
        $deliveryNote->increment('print_count');

        $deliveryNote->load([
            'invoice.salesOrder.customer',
            'invoice.salesOrder.items',
            'invoice',
            'items.salesOrderItem',
        ]);

        $pdf =
            Pdf::loadView(
                'sales-finance.pdf.delivery-note',
                [
                    'deliveryNote' =>
                        $deliveryNote,

                    'invoice' =>
                        $deliveryNote->invoice,

                    'order' =>
                        $deliveryNote
                            ->invoice
                            ?->salesOrder,
                ]
            );

        $pdf->setPaper(
            'a4',
            'portrait'
        );

        return $pdf->stream(
            'Surat-Jalan-'
            . $deliveryNote
                ->delivery_note_number
            . '.pdf'
        );
    }

    public function storeReturn(Request $request, DeliveryNote $deliveryNote): RedirectResponse
    {
        $data = $request->validate([
            'return_date' => ['required', 'date'],
            'received_date' => ['nullable', 'date', 'after_or_equal:return_date'],
            'status' => ['required', 'in:requested,approved,received,cancelled'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_order_item_id' => ['required', 'exists:sales_order_items,id'],
            'items.*.qty_returned' => ['required', 'numeric', 'min:0'],
            'items.*.reason' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data, $deliveryNote) {
            $deliveryNote->load('items');
            $allowedItemIds = $deliveryNote->items->pluck('sales_order_item_id')->all();

            $salesReturn = SalesReturn::query()->create([
                'id' => (string) Str::uuid(),
                'delivery_note_id' => $deliveryNote->id,
                'return_date' => $data['return_date'],
                'received_date' => $data['received_date'] ?? null,
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $itemData) {
                $qtyReturned = (float) $itemData['qty_returned'];

                if ($qtyReturned <= 0) {
                    continue;
                }

                if (! in_array((int) $itemData['sales_order_item_id'], $allowedItemIds, true)) {
                    abort(422, 'Item retur tidak sesuai dengan Surat Jalan.');
                }

                $sentQty = (float) $deliveryNote->items
                    ->where('sales_order_item_id', $itemData['sales_order_item_id'])
                    ->sum('qty_sent');

                if ($qtyReturned > $sentQty) {
                    abort(422, 'Qty retur melebihi qty Surat Jalan.');
                }

                $salesReturn->items()->create([
                    'sales_order_item_id' => $itemData['sales_order_item_id'],
                    'qty_returned' => $qtyReturned,
                    'reason' => $itemData['reason'] ?? null,
                ]);

                if ($data['status'] === 'received') {
                    $soItem = SalesOrderItem::findOrFail($itemData['sales_order_item_id']);
                    $soItem->update([
                        'delivered_qty' => max(0, (float) $soItem->delivered_qty - $qtyReturned),
                    ]);
                }
            }

            ActivityLogger::log('create', 'sales_return', $salesReturn);
        });

        return back()->with('status', 'Retur barang berhasil disimpan.');
    }
}