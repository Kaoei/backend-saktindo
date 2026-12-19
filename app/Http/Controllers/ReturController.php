<?php

namespace App\Http\Controllers;

use App\Models\GudangProduct;
use App\Models\Master_customer;
use App\Models\Rak;
use App\Models\Retur;
use App\Models\ReturItem;
use App\Models\SalesOrder;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Services\StockSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturController extends Controller
{
    public function index(Request $request)
    {
        $type = trim((string) $request->input('type', ''));
        $status = trim((string) $request->input('status', ''));
        $search = trim((string) $request->input('search', ''));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));

        $query = Retur::with(['salesOrder', 'supplierPo.supplier', 'supplier', 'customer', 'creator', 'items']);

        if (in_array($type, [Retur::TYPE_SALES, Retur::TYPE_PURCHASE], true)) {
            $query->where('retur_type', $type);
        } else {
            $type = '';
        }

        if (in_array($status, ['pending', 'received', 'cancelled'], true)) {
            $query->where('status', $status);
        } else {
            $status = '';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('sales_order_id', 'like', "%{$search}%")
                    ->orWhere('supplier_po_id', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('party_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('salesOrder', function ($sq) use ($search) {
                        $sq->where('customer_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('supplierPo', function ($pq) use ($search) {
                        $pq->where('po_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($startDate !== '') {
            try {
                $parsedStart = Carbon::parse($startDate)->toDateString();
                $query->whereDate('return_date', '>=', $parsedStart);
                $startDate = $parsedStart;
            } catch (\Throwable $e) {
                $startDate = '';
            }
        }

        if ($endDate !== '') {
            try {
                $parsedEnd = Carbon::parse($endDate)->toDateString();
                $query->whereDate('return_date', '<=', $parsedEnd);
                $endDate = $parsedEnd;
            } catch (\Throwable $e) {
                $endDate = '';
            }
        }

        $returs = $query->latest('return_date')->latest('created_at')->paginate(15)->withQueryString();

        $summary = [
            'total' => Retur::count(),
            'sales' => Retur::where(fn ($q) => $q->where('retur_type', Retur::TYPE_SALES)->orWhereNull('retur_type'))->count(),
            'purchase' => Retur::where('retur_type', Retur::TYPE_PURCHASE)->count(),
            'pending' => Retur::where('status', 'pending')->count(),
            'total_amount' => (float) Retur::where('status', '!=', 'cancelled')->sum('total_amount'),
        ];

        $hasActiveFilters = ($type !== '' || $status !== '' || $search !== '' || $startDate !== '' || $endDate !== '');

        return view('retur.index', compact(
            'returs',
            'summary',
            'type',
            'status',
            'search',
            'startDate',
            'endDate',
            'hasActiveFilters'
        ));
    }

    public function create(Request $request)
    {
        $defaultType = in_array($request->input('type'), [Retur::TYPE_SALES, Retur::TYPE_PURCHASE], true)
            ? $request->input('type')
            : Retur::TYPE_SALES;

        $preselectedSoId = trim((string) $request->input('sales_order_id', ''));
        $preselectedPoId = trim((string) $request->input('supplier_po_id', ''));

        $salesOrders = SalesOrder::with('invoice:id,invoice_number')
            ->where('order_status', '!=', 'cancelled')
            ->latest('order_date')
            ->latest('created_at')
            ->limit(200)
            ->get(['id', 'customer_id', 'customer_name', 'order_date', 'invoice_id', 'order_status', 'grand_total']);

        if ($preselectedSoId !== '' && !$salesOrders->contains('id', $preselectedSoId)) {
            $extraSo = SalesOrder::with('invoice:id,invoice_number')
                ->where('id', $preselectedSoId)
                ->first(['id', 'customer_id', 'customer_name', 'order_date', 'invoice_id', 'order_status', 'grand_total']);
            if ($extraSo) {
                $salesOrders->prepend($extraSo);
            }
        }

        $supplierPos = SupplierPO::with('supplier:id,name')
            ->where('status', '!=', 'cancelled')
            ->latest('order_date')
            ->latest('created_at')
            ->limit(200)
            ->get(['id', 'po_number', 'supplier_id', 'order_date', 'status', 'total_amount']);

        if ($preselectedPoId !== '' && !$supplierPos->contains('id', $preselectedPoId)) {
            $extraPo = SupplierPO::with('supplier:id,name')
                ->where('id', $preselectedPoId)
                ->first(['id', 'po_number', 'supplier_id', 'order_date', 'status', 'total_amount']);
            if ($extraPo) {
                $supplierPos->prepend($extraPo);
            }
        }

        $customers = Master_customer::orderBy('nama_customer')->get(['id', 'nama_customer']);
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);
        $racks = Rak::orderBy('rak_kode')->get(['rak_kode', 'location', 'gudang']);

        $products = SupplierProduct::with(['gudangProducts' => function ($q) {
            $q->where('qty', '>', 0)->orderByDesc('qty');
        }])
            ->orderBy('item_name')
            ->get(['id', 'sku', 'item_name', 'unit', 'last_purchase_price']);

        $productsPayload = $products->map(function (SupplierProduct $sp) {
            return [
                'id' => $sp->id,
                'sku' => $sp->sku ?? '-',
                'item_name' => $sp->item_name,
                'unit' => $sp->unit ?: 'pcs',
                'price' => (float) ($sp->last_purchase_price ?? 0),
                'racks' => $sp->gudangProducts->map(fn ($gp) => [
                    'rack_id' => $gp->rack_id,
                    'qty' => (int) $gp->qty,
                ])->values()->all(),
            ];
        })->values();

        return view('retur.create', compact(
            'defaultType',
            'preselectedSoId',
            'preselectedPoId',
            'salesOrders',
            'supplierPos',
            'customers',
            'suppliers',
            'racks',
            'productsPayload'
        ));
    }

    public function apiSalesOrderItems(SalesOrder $salesOrder): JsonResponse
    {
        $salesOrder->load(['items', 'invoice', 'customer']);

        $codes = $salesOrder->items->pluck('product_code')->filter()->unique()->values();
        $names = $salesOrder->items->pluck('product_name')->filter()->unique()->values();

        $spByCode = $codes->isNotEmpty()
            ? SupplierProduct::whereIn('id', $codes)
                ->orWhereIn('sku', $codes)
                ->orWhereIn('part_number', $codes)
                ->get()
            : collect();

        $spByName = $names->isNotEmpty()
            ? SupplierProduct::whereIn('item_name', $names)->get()
            : collect();

        $allSps = $spByCode->concat($spByName)->unique('id');

        $items = $salesOrder->items->map(function ($it) use ($allSps) {
            $code = trim((string) ($it->product_code ?? ''));
            $name = trim((string) ($it->product_name ?? ''));

            $sp = $allSps->first(function (SupplierProduct $cand) use ($code, $name) {
                if ($code !== '' && ($cand->id === $code || $cand->sku === $code || $cand->part_number === $code)) {
                    return true;
                }
                return $name !== '' && strtolower($cand->item_name) === strtolower($name);
            });

            $qty = max(1, (int) round((float) $it->quantity));
            $netUnitPrice = $qty > 0 && (float) $it->line_total > 0
                ? round((float) $it->line_total / $qty, 2)
                : (float) ($it->unit_price ?? 0);

            return [
                'supplier_product_id' => $sp?->id,
                'product_code' => $sp?->sku ?: ($it->product_code ?: '-'),
                'product_name' => $it->product_name ?: ($sp?->item_name ?: '-'),
                'unit' => $it->unit ?: ($sp?->unit ?: 'pcs'),
                'ordered_qty' => $qty,
                'rack_id' => $it->rack_id ?: '',
                'unit_price' => $netUnitPrice,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $salesOrder->customer_id,
                'customer_name' => $salesOrder->customer_name ?: ($salesOrder->customer?->nama_customer ?: '-'),
                'reference_number' => $salesOrder->invoice?->invoice_number ?: $salesOrder->id,
                'items' => $items,
            ],
        ]);
    }

    public function apiSupplierPoItems(SupplierPO $supplierPo): JsonResponse
    {
        $supplierPo->load(['items.supplierProduct.gudangProducts', 'supplier']);

        $items = $supplierPo->items->map(function ($it) {
            $sp = $it->supplierProduct;
            $rackStocks = [];
            if ($sp && $sp->gudangProducts) {
                foreach ($sp->gudangProducts->sortByDesc('qty') as $gp) {
                    if ((int) $gp->qty > 0 && !empty($gp->rack_id)) {
                        $rackStocks[] = [
                            'rack_id' => $gp->rack_id,
                            'qty' => (int) $gp->qty,
                        ];
                    }
                }
            }

            return [
                'supplier_product_id' => $it->supplier_product_id,
                'product_code' => $sp?->sku ?: '-',
                'product_name' => $sp?->item_name ?: '-',
                'unit' => $sp?->unit ?: 'pcs',
                'ordered_qty' => (int) $it->qty,
                'unit_price' => round((float) $it->net_unit_price, 2),
                'racks' => $rackStocks,
                'default_rack_id' => $rackStocks[0]['rack_id'] ?? '',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'supplier_po_id' => $supplierPo->id,
                'po_number' => $supplierPo->po_number,
                'supplier_id' => $supplierPo->supplier_id,
                'supplier_name' => $supplierPo->supplier?->name ?: '-',
                'reference_number' => $supplierPo->po_number,
                'items' => $items,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Backward-compatible legacy quick store (tanpa array items)
        if (!$request->has('items') && $request->filled('sales_order_id')) {
            $request->validate([
                'sales_order_id' => 'required|exists:sales_orders,id',
                'return_date' => 'required|date',
                'notes' => 'nullable|string',
            ]);

            $salesOrder = SalesOrder::findOrFail($request->sales_order_id);

            Retur::create([
                'id' => Retur::generateId(),
                'retur_type' => Retur::TYPE_SALES,
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $salesOrder->customer_id,
                'party_name' => $salesOrder->customer_name,
                'reference_number' => $salesOrder->invoice?->invoice_number ?: $salesOrder->id,
                'return_date' => $request->return_date,
                'status' => 'pending',
                'total_amount' => 0,
                'stock_synced' => false,
                'created_by' => auth()->id(),
                'pic_name' => auth()->user()?->name ?? null,
                'notes' => $request->notes,
            ]);

            return back()->with('status', 'Retur barang berhasil dicatat.');
        }

        $validated = $request->validate([
            'retur_type' => 'required|in:sales,purchase',
            'return_date' => 'required|date',
            'received_date' => 'nullable|date',
            'status' => 'required|in:pending,received',
            'sales_order_id' => 'nullable|exists:sales_orders,id',
            'supplier_po_id' => 'nullable|exists:supplier_pos,id',
            'customer_id' => 'nullable|exists:master_customers,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'reference_number' => 'nullable|string|max:100',
            'pic_name' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.is_checked' => 'nullable',
            'items.*.supplier_product_id' => 'nullable|exists:supplier_products,id',
            'items.*.product_code' => 'nullable|string|max:100',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.condition' => 'required|in:good,damaged',
            'items.*.rack_id' => 'nullable|exists:raks,rak_kode',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.reason' => 'nullable|string|max:255',
        ]);

        $selectedItems = [];
        foreach ($validated['items'] as $idx => $item) {
            if (array_key_exists('is_checked', $item) && ($item['is_checked'] === '0' || $item['is_checked'] === 0 || $item['is_checked'] === false)) {
                continue;
            }
            $selectedItems[$idx] = $item;
        }

        if (empty($selectedItems)) {
            throw ValidationException::withMessages([
                'items' => 'Pilih minimal 1 barang yang akan diretur.',
            ]);
        }

        $returType = $validated['retur_type'];

        // Validasi konteks pihak (Customer / Supplier) & Rak sesuai jenis & kondisi
        if ($returType === Retur::TYPE_SALES) {
            if (empty($validated['sales_order_id']) && empty($validated['customer_id'])) {
                throw ValidationException::withMessages([
                    'sales_order_id' => 'Pilih Sales Order atau Customer untuk Retur Penjualan.',
                ]);
            }
        } else {
            if (empty($validated['supplier_po_id']) && empty($validated['supplier_id'])) {
                throw ValidationException::withMessages([
                    'supplier_po_id' => 'Pilih Supplier PO atau Supplier untuk Retur Pembelian.',
                ]);
            }
        }

        foreach ($selectedItems as $idx => $item) {
            $rackId = trim((string) ($item['rack_id'] ?? ''));
            if ($returType === Retur::TYPE_SALES && $item['condition'] === ReturItem::CONDITION_GOOD && $rackId === '') {
                throw ValidationException::withMessages([
                    "items.{$idx}.rack_id" => "Rak tujuan wajib dipilih untuk barang kondisi Baik ({$item['product_name']}).",
                ]);
            }
            if ($returType === Retur::TYPE_PURCHASE && $item['condition'] === ReturItem::CONDITION_GOOD && $rackId === '') {
                throw ValidationException::withMessages([
                    "items.{$idx}.rack_id" => "Rak asal wajib dipilih untuk barang retur ke supplier ({$item['product_name']}).",
                ]);
            }
        }

        try {
            $retur = DB::transaction(function () use ($validated, $selectedItems, $returType) {
                $salesOrder = !empty($validated['sales_order_id'])
                    ? SalesOrder::with('invoice')->find($validated['sales_order_id'])
                    : null;
                $supplierPo = !empty($validated['supplier_po_id'])
                    ? SupplierPO::with('supplier')->find($validated['supplier_po_id'])
                    : null;

                $customerId = $validated['customer_id'] ?? $salesOrder?->customer_id;
                $supplierId = $validated['supplier_id'] ?? $supplierPo?->supplier_id;

                if ($returType === Retur::TYPE_SALES) {
                    $customer = $customerId ? Master_customer::find($customerId) : null;
                    $partyName = $salesOrder?->customer_name ?: ($customer?->nama_customer ?: 'Customer');
                    $refNo = trim((string) ($validated['reference_number'] ?? ''))
                        ?: ($salesOrder?->invoice?->invoice_number ?: ($salesOrder?->id ?: null));
                } else {
                    $supplier = $supplierId ? Supplier::find($supplierId) : null;
                    $partyName = $supplierPo?->supplier?->name ?: ($supplier?->name ?: 'Supplier');
                    $refNo = trim((string) ($validated['reference_number'] ?? ''))
                        ?: ($supplierPo?->po_number ?: null);
                }

                // Batch-load SupplierProducts untuk melengkapi SKU/nama/harga jika perlu
                $spIds = collect($selectedItems)->pluck('supplier_product_id')->filter()->unique()->values();
                $spMap = $spIds->isNotEmpty()
                    ? SupplierProduct::whereIn('id', $spIds)->get()->keyBy('id')
                    : collect();

                $totalAmount = 0;
                $itemRows = [];
                foreach ($selectedItems as $item) {
                    $sp = !empty($item['supplier_product_id']) ? $spMap->get($item['supplier_product_id']) : null;
                    $qty = (int) $item['qty'];
                    $unitPrice = (float) ($item['unit_price'] ?? 0);
                    $subtotal = round($qty * $unitPrice, 2);
                    $totalAmount += $subtotal;

                    $itemRows[] = [
                        'supplier_product_id' => $sp?->id,
                        'product_code' => trim((string) ($item['product_code'] ?? '')) ?: ($sp?->sku ?: null),
                        'product_name' => trim((string) $item['product_name']),
                        'unit' => trim((string) ($item['unit'] ?? '')) ?: ($sp?->unit ?: 'pcs'),
                        'qty' => $qty,
                        'condition' => $item['condition'],
                        'rack_id' => ($returType === Retur::TYPE_SALES && $item['condition'] === ReturItem::CONDITION_DAMAGED)
                            ? null
                            : (trim((string) ($item['rack_id'] ?? '')) ?: null),
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                        'reason' => trim((string) ($item['reason'] ?? '')) ?: null,
                    ];
                }

                $status = $validated['status'];
                $receivedDate = $status === 'received'
                    ? ($validated['received_date'] ?? $validated['return_date'])
                    : ($validated['received_date'] ?? null);

                $retur = Retur::create([
                    'id' => Retur::generateId(),
                    'retur_type' => $returType,
                    'sales_order_id' => $returType === Retur::TYPE_SALES ? $salesOrder?->id : null,
                    'supplier_po_id' => $returType === Retur::TYPE_PURCHASE ? $supplierPo?->id : null,
                    'supplier_id' => $returType === Retur::TYPE_PURCHASE ? $supplierId : null,
                    'customer_id' => $returType === Retur::TYPE_SALES ? $customerId : null,
                    'party_name' => $partyName,
                    'reference_number' => $refNo,
                    'return_date' => $validated['return_date'],
                    'received_date' => $receivedDate,
                    'status' => $status,
                    'total_amount' => round($totalAmount, 2),
                    'stock_synced' => false,
                    'created_by' => auth()->id(),
                    'pic_name' => trim((string) ($validated['pic_name'] ?? '')) ?: (auth()->user()?->name ?? null),
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($itemRows as $row) {
                    $retur->items()->create($row);
                }

                if ($status === 'received') {
                    StockSyncService::syncReturStock($retur);
                }

                return $retur->fresh(['items']);
            });

            $msg = $retur->status === 'received'
                ? "Retur {$retur->id} berhasil disimpan & stok gudang + Kartu Stok telah disinkronkan."
                : "Retur {$retur->id} berhasil dibuat dengan status Pending (stok akan diperbarui saat retur diproses selesai).";

            return redirect()->route('returs.show', $retur->id)->with('status', $msg);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menyimpan retur barang'));
        }
    }

    public function show(Retur $retur)
    {
        $retur->load([
            'items.supplierProduct',
            'items.rack',
            'salesOrder.invoice',
            'supplierPo.supplier',
            'supplier',
            'customer',
            'creator',
        ]);

        $mutations = StockMutation::with(['supplierProduct', 'rack'])
            ->whereIn('reference_type', ['retur', 'retur_reversal'])
            ->where('reference_id', $retur->id)
            ->orderBy('id')
            ->get();

        return view('retur.show', compact('retur', 'mutations'));
    }

    public function receive(Retur $retur): RedirectResponse
    {
        if ($retur->status === 'cancelled') {
            return back()->with('error', 'Retur yang sudah dibatalkan tidak dapat diproses.');
        }

        if ($retur->status === 'received' && $retur->stock_synced) {
            return back()->with('status', "Retur {$retur->id} sudah berstatus Selesai dan stok sudah tersinkronisasi.");
        }

        try {
            DB::transaction(function () use ($retur) {
                $retur->update([
                    'status' => 'received',
                    'received_date' => $retur->received_date ?: now()->toDateString(),
                ]);

                StockSyncService::syncReturStock($retur);
            });

            return back()->with('status', "Retur {$retur->id} berhasil diselesaikan dan stok gudang + Kartu Stok telah diperbarui.");
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses retur barang'));
        }
    }

    public function cancel(Retur $retur): RedirectResponse
    {
        if ($retur->status === 'cancelled') {
            return back()->with('status', "Retur {$retur->id} sudah berstatus Dibatalkan.");
        }

        if ($retur->status === 'received' && !auth()->user()?->hasRole(User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat membatalkan Retur yang sudah diproses selesai.');
        }

        $wasSynced = (bool) $retur->stock_synced;

        try {
            DB::transaction(function () use ($retur, $wasSynced) {
                if ($wasSynced) {
                    StockSyncService::reverseReturStock($retur, 'Pembatalan Retur ' . $retur->id);
                }
                $retur->update(['status' => 'cancelled']);
            });

            return back()->with('status', "Retur {$retur->id} berhasil dibatalkan" . ($wasSynced ? ' dan stok gudang telah dikembalikan.' : '.'));
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal membatalkan retur barang'));
        }
    }

    public function update(Request $request, Retur $retur): RedirectResponse
    {
        if (! auth()->user()?->hasRole(User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat mengubah data Retur Barang.');
        }

        $validated = $request->validate([
            'return_date' => 'nullable|date',
            'received_date' => 'nullable|date',
            'status' => 'required|in:pending,received,cancelled',
            'notes' => 'nullable|string',
        ]);

        try {
            DB::transaction(function () use ($retur, $validated) {
                $updateData = [
                    'received_date' => $validated['received_date'] ?? null,
                    'status' => $validated['status'],
                    'notes' => $validated['notes'] ?? null,
                ];

                if (!empty($validated['return_date'])) {
                    $updateData['return_date'] = $validated['return_date'];
                }

                $wasSynced = (bool) $retur->stock_synced;
                $newStatus = $validated['status'];

                if ($wasSynced && $newStatus !== 'received') {
                    StockSyncService::reverseReturStock($retur, 'Perubahan Status Retur ' . $retur->id . ' ke ' . ucfirst($newStatus));
                }

                $retur->update($updateData);

                if (!$wasSynced && $newStatus === 'received') {
                    StockSyncService::syncReturStock($retur);
                }
            });

            return back()->with('status', 'Data retur barang berhasil diperbarui.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui data retur barang'));
        }
    }

    public function destroy(Retur $retur): RedirectResponse
    {
        if (! auth()->user()?->hasRole(User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat menghapus data Retur Barang.');
        }

        try {
            DB::transaction(function () use ($retur) {
                if ($retur->stock_synced) {
                    StockSyncService::reverseReturStock($retur, 'Penghapusan Retur ' . $retur->id);
                }
                $retur->items()->delete();
                $retur->delete();
            });

            return redirect()->route('returs.index')->with('status', 'Data retur barang berhasil dihapus dan stok diselaraskan.');
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus data retur barang'));
        }
    }

    public function pdf(Retur $retur)
    {
        $retur->load([
            'items.supplierProduct',
            'items.rack',
            'salesOrder.invoice',
            'supplierPo.supplier',
            'supplier',
            'customer',
            'creator',
        ]);

        $pdf = Pdf::loadView('retur.pdf', compact('retur'));
        $pdf->setPaper('a4', 'portrait');

        $safeId = str_replace(['/', '\\'], '-', $retur->id);
        return $pdf->stream('Bukti-Retur-' . $safeId . '.pdf');
    }
}
