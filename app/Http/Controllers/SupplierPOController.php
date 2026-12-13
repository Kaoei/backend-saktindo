<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\StockSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class SupplierPOController extends Controller
{
    public const EDIT_ALLOWED_ROLES = [
        User::ROLE_SALES,
        User::ROLE_FINANCE,
        User::ROLE_SUPER_ADMIN,
    ];

    public static function userCanEdit(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        foreach (self::EDIT_ALLOWED_ROLES as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    private function authorizeEdit(): void
    {
        if (! self::userCanEdit(auth()->user())) {
            abort(403, 'Anda tidak memiliki akses untuk mengedit Purchase Order Supplier. Fitur ini hanya untuk Sales, Finance, dan Super Admin.');
        }
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $supplierId = trim((string) $request->input('supplier_id', ''));
        $status = trim((string) $request->input('status', ''));
        $taxType = trim((string) $request->input('tax_type', ''));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));

        $query = SupplierPO::with(['supplier', 'inbounds.creator']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('faktur_pajak_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('supplier', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($supplierId !== '') {
            $query->where('supplier_id', $supplierId);
        }

        if (in_array($status, ['pending', 'received', 'cancelled'], true)) {
            $query->where('status', $status);
        } else {
            $status = '';
        }

        if (in_array($taxType, ['pajak', 'non_pajak'], true)) {
            if ($taxType === 'pajak') {
                $query->where(function ($q) {
                    $q->where('tax_type', 'pajak')->orWhere('tax_amount', '>', 0);
                });
            } else {
                $query->where(function ($q) {
                    $q->where('tax_type', 'non_pajak')->orWhereNull('tax_type');
                })->where(function ($q) {
                    $q->where('tax_amount', '<=', 0)->orWhereNull('tax_amount');
                });
            }
        } else {
            $taxType = '';
        }

        if ($startDate !== '') {
            try {
                $parsedStart = Carbon::parse($startDate)->toDateString();
                $query->whereDate('order_date', '>=', $parsedStart);
                $startDate = $parsedStart;
            } catch (\Throwable $e) {
                $startDate = '';
            }
        }

        if ($endDate !== '') {
            try {
                $parsedEnd = Carbon::parse($endDate)->toDateString();
                $query->whereDate('order_date', '<=', $parsedEnd);
                $endDate = $parsedEnd;
            } catch (\Throwable $e) {
                $endDate = '';
            }
        }

        $filteredTotalAmount = (float) (clone $query)->sum('total_amount');
        $supplierPos = $query->latest()->paginate(15)->withQueryString();
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);
        $canEditPo = self::userCanEdit(auth()->user());
        $hasActiveFilters = ($search !== '' || $supplierId !== '' || $status !== '' || $taxType !== '' || $startDate !== '' || $endDate !== '');

        return view('supplier_po.index', compact(
            'supplierPos',
            'suppliers',
            'canEditPo',
            'search',
            'supplierId',
            'status',
            'taxType',
            'startDate',
            'endDate',
            'hasActiveFilters',
            'filteredTotalAmount'
        ));
    }

    private function getProductsWithVariations()
    {
        $supplierProducts = SupplierProduct::orderBy('item_name')->get();
        $skus = $supplierProducts->pluck('sku')->filter()->unique()->values();
        $variationsBySku = $skus->isNotEmpty()
            ? Product::whereIn('seller_sku', $skus)
                ->whereNotNull('variation_value')
                ->pluck('variation_value', 'seller_sku')
            : collect();

        return $supplierProducts->map(function ($p) use ($variationsBySku) {
            $vVal = trim((string) ($variationsBySku[$p->sku] ?? ''));
            if ($vVal !== '' && !str_contains(strtolower($p->item_name), strtolower($vVal))) {
                $p->item_name .= " [Variasi: {$vVal}]";
            }
            return $p;
        });
    }

    public function create()
    {
        $suppliers = Supplier::all();
        $products = $this->getProductsWithVariations();
        return view('supplier_po.create', compact('suppliers', 'products'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'order_date' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'faktur_pajak_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'additional_discount' => 'nullable|numeric|min:0',
            'tax_type' => 'nullable|in:non_pajak,pajak',
            'tax_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:supplier_products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_1' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_2' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_3' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_4' => 'nullable|numeric|min:0|max:100',
        ]);

        try {
            DB::beginTransaction();

            $poId = SupplierPO::generateId();

            // Format: P-YY/MM/XXXX, e.g. P-26/08/0001
            // Ambil nomor urut tertinggi yang ada (bukan count+1) agar tidak bentrok jika ada PO yang pernah dihapus
            $year = now()->format('y');
            $month = now()->format('m');
            $prefix = "P-{$year}/{$month}/";
            $existingPoNumbers = DB::table('supplier_pos')
                ->where('po_number', 'like', $prefix . '%')
                ->lockForUpdate()
                ->pluck('po_number');

            $maxSeq = 0;
            foreach ($existingPoNumbers as $existingNo) {
                $suffix = substr((string) $existingNo, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $num = (int) $suffix;
                    if ($num > $maxSeq) {
                        $maxSeq = $num;
                    }
                }
            }

            $nextSeq = $maxSeq + 1;
            do {
                $sequence = str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
                $poNumber = $prefix . $sequence;
                $nextSeq++;
            } while (DB::table('supplier_pos')->where('po_number', $poNumber)->exists());
            
            $subtotal = 0;
            $itemsToInsert = [];

            foreach ($request->items as $item) {
                $d1 = (float) ($item['discount_1'] ?? $item['discount'] ?? 0);
                $d2 = (float) ($item['discount_2'] ?? 0);
                $d3 = (float) ($item['discount_3'] ?? 0);
                $d4 = (float) ($item['discount_4'] ?? 0);
                $price = (float) $item['price'];
                $qty = (int) $item['qty'];

                $lineNetUnitPrice = $price * (1 - $d1 / 100) * (1 - $d2 / 100) * (1 - $d3 / 100) * (1 - $d4 / 100);
                $lineTotal = $lineNetUnitPrice * $qty;
                $subtotal += $lineTotal;

                $itemsToInsert[] = [
                    'supplier_po_id' => $poId,
                    'supplier_product_id' => $item['product_id'],
                    'qty' => $qty,
                    'price' => $price,
                    'discount' => $d1,
                    'discount_1' => $d1,
                    'discount_2' => $d2,
                    'discount_3' => $d3,
                    'discount_4' => $d4,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $additionalDiscount = (float) ($request->additional_discount ?? 0);
            $taxType = $request->tax_type ?? 'non_pajak';
            $taxAmount = ($taxType === 'pajak') ? (float) ($request->tax_amount ?? 0) : 0;
            $dpp = max(0, $subtotal - $additionalDiscount);
            $totalAmount = $dpp + $taxAmount;

            $supplier = \App\Models\Supplier::find($request->supplier_id);
            $dueDays = (int) ($supplier?->payment_due_days ?? 0);
            $dueDate = $dueDays > 0 ? \Carbon\Carbon::parse($request->order_date)->addDays($dueDays)->toDateString() : null;

            $fakturPajakNumber = trim((string) ($request->faktur_pajak_number ?? ''));

            $supplierPo = SupplierPO::create([
                'id' => $poId,
                'supplier_id' => $request->supplier_id,
                'po_number' => $poNumber,
                'reference_number' => $request->reference_number,
                'faktur_pajak_number' => $fakturPajakNumber !== '' ? $fakturPajakNumber : null,
                'order_date' => $request->order_date,
                'due_date' => $dueDate,
                'subtotal' => $subtotal,
                'additional_discount' => $additionalDiscount,
                'tax_type' => $taxType,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'outstanding_amount' => $totalAmount,
                'payment_status' => $totalAmount <= 0 ? 'paid' : 'unpaid',
                'status' => 'pending',
                'notes' => $request->notes,
            ]);

            SupplierPOItem::insert($itemsToInsert);

            DB::commit();
            return redirect()->route('supplier-po.index')->with('status', 'Supplier PO berhasil disimpan.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal membuat Supplier PO'));
        }
    }

    public function show(SupplierPO $supplierPo)
    {
        $supplierPo->load(['supplier', 'items.supplierProduct', 'inbounds.supplierProduct', 'inbounds.creator']);
        $canEditPo = self::userCanEdit(auth()->user());
        return view('supplier_po.show', compact('supplierPo', 'canEditPo'));
    }

    public function edit(SupplierPO $supplierPo)
    {
        $this->authorizeEdit();

        if ($supplierPo->status === 'cancelled') {
            return redirect()->route('supplier-po.index')
                ->with('error', 'Purchase Order yang sudah dibatalkan tidak dapat diubah.');
        }

        $supplierPo->load(['supplier', 'items.supplierProduct']);
        $suppliers = Supplier::orderBy('name')->get();
        $products = $this->getProductsWithVariations();

        return view('supplier_po.edit', compact('supplierPo', 'suppliers', 'products'));
    }

    public function update(Request $request, SupplierPO $supplierPo): RedirectResponse
    {
        $this->authorizeEdit();

        if ($supplierPo->status === 'received' && $request->filled('status') && $request->status === 'pending') {
            return back()->with('error', 'Purchase Order yang sudah Received (Approved) tidak dapat dikirim kembali ke status Pending.');
        }
        if ($supplierPo->status === 'cancelled') {
            return back()->with('error', 'Purchase Order yang sudah dibatalkan tidak dapat diubah.');
        }

        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'order_date' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'faktur_pajak_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'status' => 'nullable|in:pending,received,cancelled',
            'additional_discount' => 'nullable|numeric|min:0',
            'tax_type' => 'nullable|in:non_pajak,pajak',
            'tax_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:supplier_products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_1' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_2' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_3' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_4' => 'nullable|numeric|min:0|max:100',
        ]);

        try {
            DB::beginTransaction();

            $lockedPo = SupplierPO::where('id', $supplierPo->id)->lockForUpdate()->firstOrFail();

            $subtotal = 0;
            $itemsToInsert = [];
            $poItemsForInboundSync = [];

            foreach ($validated['items'] as $item) {
                $d1 = (float) ($item['discount_1'] ?? $item['discount'] ?? 0);
                $d2 = (float) ($item['discount_2'] ?? 0);
                $d3 = (float) ($item['discount_3'] ?? 0);
                $d4 = (float) ($item['discount_4'] ?? 0);
                $price = (float) $item['price'];
                $qty = (int) $item['qty'];

                $lineNetUnitPrice = $price * (1 - $d1 / 100) * (1 - $d2 / 100) * (1 - $d3 / 100) * (1 - $d4 / 100);
                $lineTotal = $lineNetUnitPrice * $qty;
                $subtotal += $lineTotal;

                $poItemsForInboundSync[] = [
                    'supplier_product_id' => (string) $item['product_id'],
                    'qty' => $qty,
                    'hpp' => round($lineNetUnitPrice, 2),
                ];

                $itemsToInsert[] = [
                    'supplier_po_id' => $lockedPo->id,
                    'supplier_product_id' => $item['product_id'],
                    'qty' => $qty,
                    'price' => $price,
                    'discount' => $d1,
                    'discount_1' => $d1,
                    'discount_2' => $d2,
                    'discount_3' => $d3,
                    'discount_4' => $d4,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $additionalDiscount = (float) ($validated['additional_discount'] ?? 0);
            $taxType = $validated['tax_type'] ?? 'non_pajak';
            $taxAmount = ($taxType === 'pajak') ? (float) ($validated['tax_amount'] ?? 0) : 0;
            $dpp = max(0, $subtotal - $additionalDiscount);
            $totalAmount = $dpp + $taxAmount;

            $paidAmount = (float) ($lockedPo->paid_amount ?? 0);
            $outstandingAmount = max(0, $totalAmount - $paidAmount);
            $paymentStatus = $outstandingAmount <= 0.01 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');

            $supplier = Supplier::find($validated['supplier_id']);
            $dueDays = (int) ($supplier?->payment_due_days ?? 0);
            $dueDate = $dueDays > 0
                ? Carbon::parse($validated['order_date'])->addDays($dueDays)->toDateString()
                : $lockedPo->due_date;

            $fakturPajakNumber = trim((string) ($validated['faktur_pajak_number'] ?? ''));

            $updateData = [
                'supplier_id' => $validated['supplier_id'],
                'reference_number' => $validated['reference_number'] ?? null,
                'faktur_pajak_number' => $fakturPajakNumber !== '' ? $fakturPajakNumber : null,
                'order_date' => $validated['order_date'],
                'due_date' => $dueDate,
                'subtotal' => $subtotal,
                'additional_discount' => $additionalDiscount,
                'tax_type' => $taxType,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'outstanding_amount' => $outstandingAmount,
                'payment_status' => $paymentStatus,
                'notes' => $validated['notes'] ?? null,
            ];

            if (!empty($validated['status'])) {
                $updateData['status'] = $validated['status'];
            }

            $lockedPo->update($updateData);

            // Sinkronkan ulang items
            $lockedPo->items()->delete();
            SupplierPOItem::insert($itemsToInsert);

            // Sinkronkan perubahan item ke daftar Barang Masuk (InBound) & stok gudang jika PO sudah Received
            StockSyncService::syncSupplierPoInbounds($lockedPo->fresh(), $poItemsForInboundSync);

            DB::commit();
            return redirect()->route('supplier-po.index')
                ->with('status', 'Supplier PO ' . $lockedPo->po_number . ' berhasil diperbarui.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui Supplier PO'));
        }
    }

    /**
     * Render PO create form with pre-filled items from dashboard shortage data.
     */
    public function createFromShortage(Request $request)
    {
        $request->validate([
            'shortage_items' => 'required|array|min:1',
            'shortage_items.*.product_code' => 'nullable|string',
            'shortage_items.*.product_name' => 'required|string',
            'shortage_items.*.qty' => 'required|numeric|min:1',
            'shortage_items.*.unit' => 'nullable|string',
            'shortage_items.*.price' => 'nullable|numeric|min:0',
        ]);

        $suppliers = Supplier::all();
        $defaultSupplierId = $suppliers->first()?->id;

        $prefillItems = collect($request->shortage_items)->map(function ($item) use ($defaultSupplierId) {
            $sp = null;
            if (!empty($item['product_code'])) {
                $sp = SupplierProduct::find($item['product_code'])
                    ?: SupplierProduct::where('sku', $item['product_code'])->first();
            }
            if (!$sp && !empty($item['product_name'])) {
                $sp = SupplierProduct::where('item_name', $item['product_name'])->first();
            }

            if (!$sp && !empty($item['product_name'])) {
                $spId = SupplierProduct::generateId();
                $spData = [
                    'id' => $spId,
                    'item_name' => $item['product_name'],
                    'sku' => !empty($item['product_code']) ? $item['product_code'] : 'SKU-' . strtoupper(substr(md5($item['product_name']), 0, 8)),
                    'unit' => $item['unit'] ?? 'pcs',
                    'last_purchase_price' => (float) ($item['price'] ?? 0),
                    'status' => 'active',
                ];
                if ($defaultSupplierId) {
                    $spData['supplier_id'] = $defaultSupplierId;
                }
                $sp = SupplierProduct::create($spData);
            }

            return [
                'product_id' => $sp ? $sp->id : null,
                'product_name' => $sp ? $sp->item_name : $item['product_name'],
                'qty' => (int) ceil($item['qty']),
                'price' => $sp ? (float) $sp->last_purchase_price : (float) ($item['price'] ?? 0),
                'unit' => $sp ? ($sp->unit ?: 'pcs') : ($item['unit'] ?? 'pcs'),
                'discount' => 0,
                'discount_1' => 0,
                'discount_2' => 0,
                'discount_3' => 0,
                'discount_4' => 0,
            ];
        });

        $products = $this->getProductsWithVariations();

        return view('supplier_po.create', compact('suppliers', 'products', 'prefillItems'));
    }
    public function invoice(SupplierPO $supplierPo)
    {
        // Pastikan PO sudah diterima
        if ($supplierPo->status !== 'received') {
            return redirect()
                ->route('supplier-po.index')
                ->with('error', 'Faktur hanya dapat dibuat untuk PO yang sudah diterima.');
        }

        $supplierPo->load([
            'supplier',
            'items.supplierProduct',
        ]);

        $pdf = Pdf::loadView('supplier_po.invoice', [
            'supplierPo' => $supplierPo,
        ]);

        $pdf->setPaper('a4', 'landscape');

        $safePoNumber = str_replace(['/', '\\'], '-', $supplierPo->po_number ?: $supplierPo->id);

        return $pdf->download(
            'Faktur-' . $safePoNumber . '.pdf'
        );
    }

    public function destroy(SupplierPO $supplierPo): RedirectResponse
    {
        if (! auth()->user()?->hasRole(User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat menghapus Supplier PO.');
        }

        if ((float) ($supplierPo->paid_amount ?? 0) > 0.01 || $supplierPo->payments()->exists()) {
            return back()->with('error', 'Supplier PO ' . $supplierPo->po_number . ' sudah memiliki riwayat pembayaran hutang sehingga tidak dapat dihapus.');
        }

        try {
            DB::transaction(function () use ($supplierPo) {
                $supplierPo->items()->delete();
                $supplierPo->delete();
            });

            return redirect()->route('supplier-po.index')
                ->with('status', 'Supplier PO ' . $supplierPo->po_number . ' berhasil dihapus.');
        } catch (\Exception $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus Supplier PO'));
        }
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        if (! auth()->user()?->hasRole(User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat menghapus Supplier PO.');
        }

        $validated = $request->validate([
            'po_ids' => 'required|array|min:1',
            'po_ids.*' => 'required|string|exists:supplier_pos,id',
        ]);

        $deleted = 0;
        $skipped = [];

        DB::transaction(function () use ($validated, &$deleted, &$skipped) {
            $pos = SupplierPO::whereIn('id', $validated['po_ids'])->lockForUpdate()->get();
            foreach ($pos as $po) {
                if ((float) ($po->paid_amount ?? 0) > 0.01 || $po->payments()->exists()) {
                    $skipped[] = $po->po_number;
                    continue;
                }
                $po->items()->delete();
                $po->delete();
                $deleted++;
            }
        });

        $msg = "{$deleted} Supplier PO berhasil dihapus.";
        if (!empty($skipped)) {
            $msg .= ' Dilewati (sudah ada pembayaran): ' . implode(', ', $skipped) . '.';
        }

        return redirect()->route('supplier-po.index')->with('status', $msg);
    }
}
