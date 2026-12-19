<?php

namespace App\Http\Controllers;

use App\Models\InBound;
use App\Models\Rak;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\SupplierPO;
use App\Services\StockSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InBoundController extends Controller
{
    public function index(Request $request)
    {
        $showSaldoAwal = $request->boolean('show_saldo_awal', false);

        $query = InBound::with(['supplier', 'supplierProduct.gudangProducts.rack', 'supplierPo', 'creator'])
            ->orderBy('received_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if (!$showSaldoAwal) {
            $query->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere(function ($sub) {
                        $sub->where('notes', 'not like', '%Saldo Awal%')
                            ->where('notes', 'not like', '%Auto Reconcile%')
                            ->where('notes', 'not like', '%Import Excel%')
                            ->where('notes', 'not like', '%Migrasi%');
                    });
            });
        }

        $inbounds = $query->get();

        $saldoAwalCount = InBound::where(function ($q) {
            $q->where('notes', 'like', '%Saldo Awal%')
                ->orWhere('notes', 'like', '%Auto Reconcile%')
                ->orWhere('notes', 'like', '%Import Excel%')
                ->orWhere('notes', 'like', '%Migrasi%');
        })->count();

        $pendingQtyByProduct = InBound::selectRaw('supplier_product_id, SUM(CASE WHEN qty_received > COALESCE(qty_allocated, 0) THEN (qty_received - COALESCE(qty_allocated, 0)) ELSE 0 END) as pending_qty')
            ->whereIn('status', ['pending', 'partial'])
            ->groupBy('supplier_product_id')
            ->pluck('pending_qty', 'supplier_product_id');

        return view('inbound.index', compact('inbounds', 'showSaldoAwal', 'saldoAwalCount', 'pendingQtyByProduct'));
    }

    public function create()
    {
        $suppliers = Supplier::all();
        $supplierProducts = SupplierProduct::all();
        $supplierPos = SupplierPO::with(['items.supplierProduct', 'supplier'])->where('status', 'pending')->get();
        $racks = Rak::orderBy('rak_kode')->get();

        return view('inbound.create', compact('suppliers', 'supplierProducts', 'supplierPos', 'racks'));
    }

    public function store(Request $request)
    {
        if ($request->has('items') && is_array($request->items) && count($request->items) > 0) {
            $request->validate([
                'supplier_id' => 'required|exists:suppliers,id',
                'supplier_po_id' => 'nullable|exists:supplier_pos,id',
                'invoice_number' => 'nullable|string|max:255',
                'received_date' => 'required|date',
                'pic_name' => 'nullable|string|max:150',
                'direct_rack_id' => 'nullable|exists:raks,rak_kode',
                'items' => 'required|array|min:1',
                'items.*.supplier_product_id' => 'required|exists:supplier_products,id',
                'items.*.qty_received' => 'required|integer|min:0',
                'items.*.qty_damaged' => 'nullable|integer|min:0',
                'items.*.qty_missing' => 'nullable|integer|min:0',
                'items.*.hpp' => 'nullable|numeric|min:0',
                'items.*.rack_id' => 'nullable|exists:raks,rak_kode',
                'items.*.notes' => 'nullable|string',
            ]);

            $savedCount = 0;
            $productIds = collect($request->items)->pluck('supplier_product_id')->filter()->unique()->values();
            $defaultPricesByProduct = SupplierProduct::whereIn('id', $productIds)
                ->pluck('last_purchase_price', 'id');

            DB::transaction(function () use ($request, &$savedCount, $defaultPricesByProduct) {
                foreach ($request->items as $item) {
                    if (isset($item['is_checked']) && ($item['is_checked'] == '0' || $item['is_checked'] === false)) {
                        continue;
                    }

                    $resolvedHpp = isset($item['hpp']) && (float) $item['hpp'] > 0
                        ? (float) $item['hpp']
                        : (float) ($defaultPricesByProduct[$item['supplier_product_id']] ?? 0);

                    $inbound = InBound::create([
                        'id' => InBound::generateId(),
                        'supplier_id' => $request->supplier_id,
                        'supplier_product_id' => $item['supplier_product_id'],
                        'qty_received' => (int) ($item['qty_received'] ?? 0),
                        'qty_damaged' => (int) ($item['qty_damaged'] ?? 0),
                        'qty_missing' => (int) ($item['qty_missing'] ?? 0),
                        'hpp' => $resolvedHpp,
                        'supplier_po_id' => $request->supplier_po_id,
                        'invoice_number' => $request->invoice_number,
                        'received_date' => $request->received_date,
                        'status' => 'pending',
                        'created_by' => auth()->id(),
                        'pic_name' => trim((string) $request->input('pic_name', '')) ?: (auth()->user()?->name ?? null),
                        'notes' => $item['notes'] ?? null,
                    ]);

                    $targetRack = $item['rack_id'] ?? $request->direct_rack_id ?? null;
                    if (!empty($targetRack)) {
                        StockSyncService::storeInboundToRack($inbound, $targetRack);
                    }

                    $savedCount++;
                }

                if ($request->supplier_po_id && $savedCount > 0) {
                    SupplierPO::where('id', $request->supplier_po_id)->update(['status' => 'received']);
                }
            });

            return redirect()
                ->route('inbound.index')
                ->with('success', "Barang masuk ($savedCount item) berhasil ditambahkan dan data stok disinkronkan.");
        }

        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_product_id' => 'required|exists:supplier_products,id',
            'qty_received' => 'required|integer|min:0',
            'qty_damaged' => 'nullable|integer|min:0',
            'qty_missing' => 'nullable|integer|min:0',
            'hpp' => 'nullable|numeric|min:0',
            'supplier_po_id' => 'nullable|exists:supplier_pos,id',
            'invoice_number' => 'nullable|string|max:255',
            'received_date' => 'required|date',
            'pic_name' => 'nullable|string|max:150',
            'rack_id' => 'nullable|exists:raks,rak_kode',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($request) {
            $inbound = InBound::create([
                'id' => InBound::generateId(),
                'supplier_id' => $request->supplier_id,
                'supplier_product_id' => $request->supplier_product_id,
                'qty_received' => (int) $request->qty_received,
                'qty_damaged' => (int) ($request->qty_damaged ?? 0),
                'qty_missing' => (int) ($request->qty_missing ?? 0),
                'hpp' => $request->hpp ?: 0,
                'supplier_po_id' => $request->supplier_po_id,
                'invoice_number' => $request->invoice_number,
                'received_date' => $request->received_date,
                'status' => 'pending',
                'created_by' => auth()->id(),
                'pic_name' => trim((string) $request->input('pic_name', '')) ?: (auth()->user()?->name ?? null),
                'notes' => $request->notes,
            ]);

            if ($request->filled('rack_id')) {
                StockSyncService::storeInboundToRack($inbound, $request->rack_id);
            }

            if ($request->supplier_po_id) {
                SupplierPO::where('id', $request->supplier_po_id)->update(['status' => 'received']);
            }
        });

        return redirect()
            ->route('inbound.index')
            ->with('success', 'Barang masuk berhasil ditambahkan dan stok disinkronkan.');
    }

    public function edit(InBound $inbound)
    {
        if ($inbound->status === 'stored' && ! auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat mengedit Barang Masuk yang sudah berstatus Stored.');
        }

        $suppliers = Supplier::all();
        $supplierProducts = SupplierProduct::all();
        $supplierPos = SupplierPO::where('status', 'pending')
            ->orWhere('id', $inbound->supplier_po_id)
            ->get();

        $racks = Rak::orderBy('rak_kode')->get();
        $currentRackId = StockSyncService::resolveInboundCurrentRack($inbound);

        return view('inbound.edit', compact('inbound', 'suppliers', 'supplierProducts', 'supplierPos', 'racks', 'currentRackId'));
    }

    public function update(Request $request, InBound $inbound)
    {
        if ($inbound->status === 'stored' && ! auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN)) {
            abort(403, 'Hanya Super Admin yang dapat mengedit Barang Masuk yang sudah berstatus Stored.');
        }

        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_product_id' => 'required|exists:supplier_products,id',
            'qty_received' => 'required|integer|min:0',
            'qty_damaged' => 'nullable|integer|min:0',
            'qty_missing' => 'nullable|integer|min:0',
            'hpp' => 'nullable|numeric|min:0',
            'supplier_po_id' => 'nullable|exists:supplier_pos,id',
            'invoice_number' => 'nullable|string|max:255',
            'received_date' => 'required|date',
            'direct_rack_id' => 'nullable|exists:raks,rak_kode',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($request, $inbound) {
            $lockedInbound = InBound::where('id', $inbound->id)->lockForUpdate()->firstOrFail();

            $oldProductId = (string) $lockedInbound->supplier_product_id;
            $newProductId = (string) $request->supplier_product_id;
            $oldQty = (int) $lockedInbound->qty_received;
            $newQty = (int) $request->qty_received;
            $oldReceivedDate = $lockedInbound->received_date
                ? \Carbon\Carbon::parse($lockedInbound->received_date)->toDateString()
                : null;
            $newReceivedDate = \Carbon\Carbon::parse($request->received_date)->toDateString();
            $oldHpp = (float) $lockedInbound->hpp;
            $newHpp = ($request->has('hpp') && $request->input('hpp') !== null && $request->input('hpp') !== '')
                ? (float) $request->input('hpp')
                : $oldHpp;

            $updateData = [
                'supplier_id' => $request->supplier_id,
                'supplier_product_id' => $newProductId,
                'qty_received' => $newQty,
                'qty_damaged' => ($request->has('qty_damaged') && $request->input('qty_damaged') !== null && $request->input('qty_damaged') !== '')
                    ? (int) $request->input('qty_damaged')
                    : (int) ($lockedInbound->qty_damaged ?? 0),
                'qty_missing' => ($request->has('qty_missing') && $request->input('qty_missing') !== null && $request->input('qty_missing') !== '')
                    ? (int) $request->input('qty_missing')
                    : (int) ($lockedInbound->qty_missing ?? 0),
                'hpp' => $newHpp,
                'supplier_po_id' => $request->supplier_po_id,
                'invoice_number' => $request->invoice_number,
                'received_date' => $request->received_date,
            ];

            if ($request->has('notes')) {
                $updateData['notes'] = $request->notes;
            }

            $lockedInbound->update($updateData);
            $lockedInbound->unsetRelation('supplierPo');

            $resolvedRef = \App\Services\StockMutationService::resolveInboundReference($lockedInbound);
            $dateChanged = $oldReceivedDate !== $newReceivedDate;
            $hppChanged = $newHpp > 0 && abs($newHpp - $oldHpp) > 0.0001;

            if ($oldProductId === $newProductId) {
                $existingInboundMuts = \App\Models\StockMutation::where('reference_type', 'inbound')
                    ->where('reference_id', $lockedInbound->id)
                    ->get();

                foreach ($existingInboundMuts as $mut) {
                    $mutUpdate = ['reference_number' => $resolvedRef];
                    if ($dateChanged) {
                        $origTime = $mut->transaction_date
                            ? \Carbon\Carbon::parse($mut->transaction_date)->format('H:i:s')
                            : '00:00:00';
                        $mutUpdate['transaction_date'] = $newReceivedDate . ' ' . $origTime;
                    }
                    if ($hppChanged) {
                        $mutQty = max((int) $mut->qty_in, (int) $mut->qty_out);
                        $mutUpdate['unit_cost'] = $newHpp;
                        $mutUpdate['total_cost'] = $mutQty * $newHpp;
                        $mutUpdate['balance_value'] = (int) $mut->balance * $newHpp;
                    }
                    $mut->update($mutUpdate);
                }

                if ($hppChanged) {
                    $primaryMut = StockSyncService::resolveInboundPrimaryMutation($lockedInbound);
                    if ($primaryMut?->gudang_product_id) {
                        \App\Models\GudangProduct::where('id', $primaryMut->gudang_product_id)
                            ->update(['price' => $newHpp]);
                    }
                }

                if ($request->filled('direct_rack_id') && in_array($lockedInbound->status, ['stored', 'partial'], true)) {
                    StockSyncService::handleInboundRackChange($lockedInbound, (string) $request->direct_rack_id, $oldQty);
                }

                StockSyncService::handleInboundQtyUpdate($lockedInbound, $oldQty, $newQty);

                if ($request->filled('direct_rack_id') && $lockedInbound->status === 'pending') {
                    StockSyncService::storeInboundToRack($lockedInbound, (string) $request->direct_rack_id);
                }

                if ($dateChanged || $hppChanged) {
                    \App\Services\StockMutationService::recalculateBalances($newProductId);
                }
            } else {
                if (in_array($lockedInbound->status, ['stored', 'partial'], true)) {
                    StockSyncService::handleInboundProductChange(
                        $lockedInbound,
                        $oldProductId,
                        $oldQty,
                        $newProductId,
                        $newQty,
                        $request->direct_rack_id ?: null
                    );
                } elseif ($request->filled('direct_rack_id') && $lockedInbound->status === 'pending') {
                    StockSyncService::storeInboundToRack($lockedInbound, (string) $request->direct_rack_id);
                }
            }
        });

        return redirect()
            ->route('inbound.index')
            ->with('success', 'Barang masuk berhasil diperbarui dan stok gudang disesuaikan.');
    }

    public function cancel(InBound $inbound)
    {
        DB::transaction(function () use ($inbound) {
            StockSyncService::handleInboundCancelOrDelete($inbound);
            $inbound->update(['status' => 'cancelled']);
        });

        return redirect()
            ->route('inbound.index')
            ->with('success', 'Barang masuk berhasil dibatalkan dan stok gudang dikoreksi.');
    }

    public function printInbound(InBound $inbound)
    {
        $inbound->load(['supplier', 'supplierProduct', 'supplierPo']);
        return view('inbound.print', compact('inbound'));
    }

    public function destroy($inbound)
    {
        $user = auth()->user();
        if ($user && $user->hasRole(\App\Models\User::ROLE_GUDANG) && ! $user->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN])) {
            abort(403, 'Role Gudang tidak diperbolehkan menghapus data Barang Masuk. Anda hanya dapat menambah atau mengedit Barang Masuk.');
        }

        $inboundModel = $inbound instanceof InBound ? $inbound : InBound::find($inbound);

        if (!$inboundModel) {
            return redirect()
                ->route('inbound.index')
                ->with('info', 'Data barang masuk sudah dihapus atau tidak ditemukan.');
        }

        DB::transaction(function () use ($inboundModel) {
            StockSyncService::handleInboundCancelOrDelete($inboundModel);
            $inboundModel->delete();
        });

        return redirect()
            ->route('inbound.index')
            ->with('success', 'Barang masuk berhasil dihapus dan stok gudang dikoreksi.');
    }

    public function downloadPdf(InBound $inbound)
    {
        $inbound->load([
            'supplier',
            'supplierProduct',
            'supplierPo'
        ]);

        $pdf = Pdf::loadView('inbound.print', compact('inbound'));

        $pdf->setPaper('A4', 'portrait');

        return $pdf->download(
            'Tanda-Terima-Barang-Masuk-' . $inbound->id . '.pdf'
        );
    }

    public function toggleCheck(Request $request, InBound $inbound)
    {
        $nextState = ! (bool) $inbound->is_checked;
        $inbound->update([
            'is_checked' => $nextState,
            'checked_at' => $nextState ? now() : null,
            'checked_by' => $nextState ? (auth()->user()?->name ?? 'Admin') : null,
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_checked' => $nextState,
                'checked_by' => $inbound->checked_by,
                'checked_at' => $inbound->checked_at ? $inbound->checked_at->format('d/m/Y H:i') : null,
            ]);
        }

        return back()->with('status', $nextState
            ? "Barang Masuk {$inbound->id} ditandai sudah diperiksa."
            : "Tanda pemeriksaan Barang Masuk {$inbound->id} dibatalkan.");
    }

    /**
     * Trigger full stock synchronization from Inbound UI.
     */
    public function sync()
    {
        $report = StockSyncService::reconcileAllStock();

        return redirect()
            ->route('inbound.index')
            ->with('success', "Sinkronisasi berhasil! {$report['synced_count']} data produk, stok gudang, dan master produk telah diselaraskan.")
            ->with('status', "Sinkronisasi berhasil! {$report['synced_count']} data produk, stok gudang, dan master produk telah diselaraskan.");
    }
}
