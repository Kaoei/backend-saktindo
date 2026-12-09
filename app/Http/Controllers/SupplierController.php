<?php

namespace App\Http\Controllers;

use App\Models\InBound;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\SupplierPaymentTerm;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\SupplierPurchaseHistory;
use App\Models\Brand;
use App\Models\Category;
use App\Models\OutBound;
use App\Models\Product;
use App\Models\SubCategory;
use App\Services\StockSyncService;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $sortBy = $request->query('sort', 'latest');

        $query = Supplier::query()
            ->withCount([
                'contacts',
                'products',
                'purchaseHistories',
                'purchaseOrders' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'paymentTerms',
            ]);

        match ($sortBy) {
            'oldest' => $query->oldest(),
            'name_asc' => $query->orderBy('name', 'asc'),
            'name_desc' => $query->orderBy('name', 'desc'),
            'code_asc' => $query->orderBy('id', 'asc'),
            'code_desc' => $query->orderBy('id', 'desc'),
            'products_desc' => $query->orderByDesc('products_count'),
            'products_asc' => $query->orderBy('products_count', 'asc'),
            'purchases_desc' => $query->orderByDesc('purchase_histories_count'),
            'termin_asc' => $query->orderBy('payment_due_days', 'asc'),
            'termin_desc' => $query->orderByDesc('payment_due_days'),
            'status_asc' => $query->orderBy('status', 'asc'),
            default => $query->latest(),
        };

        $suppliers = $query->get();
        foreach ($suppliers as $sup) {
            $sup->purchase_histories_count = (int) $sup->purchase_histories_count + (int) ($sup->purchase_orders_count ?? 0);
        }

        if ($sortBy === 'purchases_desc') {
            $suppliers = $suppliers->sortByDesc('purchase_histories_count')->values();
        }

        return view('suppliers.index', compact('suppliers', 'sortBy'));
    }

    public function create()
    {
        return view('suppliers.create', ['supplier' => new Supplier()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::query()->create($this->validatedSupplier($request));
        ActivityLogger::log('create', 'supplier', $supplier);

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Supplier berhasil dibuat.');
    }

    public function show(Supplier $supplier)
    {
        $supplier->load([
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('name'),
            'products' => fn ($query) => $query->orderBy('item_name'),
            'purchaseHistories' => fn ($query) => $query->latest('purchase_date'),
            'paymentTerms' => fn ($query) => $query->orderByDesc('is_default')->orderBy('due_days'),
        ]);

        $unifiedPurchases = $this->buildUnifiedPurchaseRecords(null, null, null, $supplier->id);

        return view('suppliers.show', compact('supplier', 'unifiedPurchases'));
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.edit', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validatedSupplier($request, $supplier));
        ActivityLogger::log('update', 'supplier', $supplier);

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Supplier berhasil diupdate.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        ActivityLogger::log('delete', 'supplier', $supplier, ['name' => $supplier->name]);
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', 'Supplier berhasil dihapus.');
    }

    public function contacts()
    {
        $contacts = SupplierContact::query()
            ->with('supplier')
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get();

        return view('suppliers.contacts', compact('contacts'));
    }

    public function createContact()
    {
        return view('suppliers.contacts-form', [
            'contact' => new SupplierContact(),
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.contacts.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan Kontak',
        ]);
    }

    public function storeContact(Request $request): RedirectResponse
    {
        $contact = SupplierContact::query()->create($this->validatedContact($request));
        ActivityLogger::log('create', 'supplier_contact', $contact);

        return $this->backToSupplier($contact->supplier_id, 'Kontak supplier berhasil dibuat.');
    }

    public function editContact(SupplierContact $contact)
    {
        return view('suppliers.contacts-form', [
            'contact' => $contact,
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.contacts.update', $contact),
            'method' => 'PUT',
            'submitLabel' => 'Update Kontak',
        ]);
    }

    public function updateContact(Request $request, SupplierContact $contact): RedirectResponse
    {
        $contact->update($this->validatedContact($request));
        ActivityLogger::log('update', 'supplier_contact', $contact);

        return $this->backToSupplier($contact->supplier_id, 'Kontak supplier berhasil diupdate.');
    }

    public function destroyContact(SupplierContact $contact): RedirectResponse
    {
        $supplierId = $contact->supplier_id;
        ActivityLogger::log('delete', 'supplier_contact', $contact, ['name' => $contact->name]);
        $contact->delete();

        return $this->backToSupplier($supplierId, 'Kontak supplier berhasil dihapus.');
    }

    public function products(Request $request)
    {
        $sortBy = $request->query('sort', 'item_asc');

        $query = SupplierProduct::query()
            ->with('supplier');

        match ($sortBy) {
            'item_desc' => $query->orderBy('item_name', 'desc'),
            'item_asc' => $query->orderBy('item_name', 'asc'),
            'supplier_asc' => $query->join('suppliers', 'suppliers.id', '=', 'supplier_products.supplier_id')
                ->orderBy('suppliers.name', 'asc')
                ->select('supplier_products.*'),
            'supplier_desc' => $query->join('suppliers', 'suppliers.id', '=', 'supplier_products.supplier_id')
                ->orderBy('suppliers.name', 'desc')
                ->select('supplier_products.*'),
            'price_asc' => $query->orderBy('last_purchase_price', 'asc'),
            'price_desc' => $query->orderBy('last_purchase_price', 'desc'),
            'sku_asc' => $query->orderBy('sku', 'asc'),
            'sku_desc' => $query->orderBy('sku', 'desc'),
            'moq_asc' => $query->orderBy('minimum_order_qty', 'asc'),
            'moq_desc' => $query->orderBy('minimum_order_qty', 'desc'),
            'lead_time_asc' => $query->orderBy('lead_time_days', 'asc'),
            'lead_time_desc' => $query->orderBy('lead_time_days', 'desc'),
            'status_asc' => $query->orderBy('status', 'asc'),
            'latest' => $query->latest(),
            default => $query->orderBy('item_name', 'asc'),
        };

        $products = $query->get();

        return view('suppliers.products', compact('products', 'sortBy'));
    }

    public function createProduct()
    {
        return view('suppliers.products-form', [
            'product' => new SupplierProduct(),
            'suppliers' => $this->supplierOptions(),
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'subCategories' => SubCategory::orderBy('name')->get(),
            'action' => route('suppliers.products.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan Barang Supplier',
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $product = SupplierProduct::query()->create($this->validatedProduct($request));
        ActivityLogger::log('create', 'supplier_product', $product);

        return $this->backToSupplier($product->supplier_id, 'Barang supplier berhasil dibuat.');
    }

    public function editProduct(SupplierProduct $product)
    {
        return view('suppliers.products-form', [
            'product' => $product,
            'suppliers' => $this->supplierOptions(),
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'subCategories' => SubCategory::orderBy('name')->get(),
            'action' => route('suppliers.products.update', $product),
            'method' => 'PUT',
            'submitLabel' => 'Update Barang Supplier',
        ]);
    }

    public function updateProduct(Request $request, SupplierProduct $product): RedirectResponse
    {
        $validated = $this->validatedProduct($request);

        DB::transaction(function () use ($product, $validated) {
            $oldSku = $product->sku;
            $oldItemName = $product->item_name;

            $product->update($validated);
            StockSyncService::syncProductCatalog($product, $oldSku, $oldItemName);
            ActivityLogger::log('update', 'supplier_product', $product);
        });

        return $this->backToSupplier($product->supplier_id, 'Barang supplier berhasil diupdate.');
    }

    public function destroyProduct(SupplierProduct $product): RedirectResponse
    {
        $supplierId = $product->supplier_id;

        if ($product->inbounds()->exists()) {
            return redirect()->route('suppliers.show', $supplierId)
                ->with('error', 'Barang supplier tidak dapat dihapus karena sudah memiliki riwayat penerimaan barang (Inbound).')
                ->withErrors(['Barang supplier tidak dapat dihapus karena sudah memiliki riwayat penerimaan barang (Inbound).']);
        }

        $gudangProductIds = $product->gudangProducts()->withTrashed()->pluck('id');
        if (OutBound::whereIn('gudang_product_id', $gudangProductIds)->exists()) {
            return redirect()->route('suppliers.show', $supplierId)
                ->with('error', 'Barang supplier tidak dapat dihapus karena sudah memiliki riwayat pengeluaran barang (Outbound).')
                ->withErrors(['Barang supplier tidak dapat dihapus karena sudah memiliki riwayat pengeluaran barang (Outbound).']);
        }

        if (DB::table('supplier_po_items')->where('supplier_product_id', $product->id)->exists()) {
            return redirect()->route('suppliers.show', $supplierId)
                ->with('error', 'Barang supplier tidak dapat dihapus karena tercatat dalam Purchase Order (PO).')
                ->withErrors(['Barang supplier tidak dapat dihapus karena tercatat dalam Purchase Order (PO).']);
        }

        try {
            DB::transaction(function () use ($product) {
                ActivityLogger::log('delete', 'supplier_product', $product, ['item_name' => $product->item_name]);
                Product::where('seller_sku', $product->sku)->orWhere('product_name', $product->item_name)->delete();
                $product->gudangProducts()->withTrashed()->forceDelete();
                DB::table('stock_mutations')->where('supplier_product_id', $product->id)->delete();
                DB::table('bundle_promo_items')->where('supplier_product_id', $product->id)->delete();
                $product->delete();
            });

            return $this->backToSupplier($supplierId, 'Barang supplier berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Gagal hapus barang supplier: ' . $e->getMessage());

            return redirect()->route('suppliers.show', $supplierId)
                ->with('error', 'Gagal menghapus barang: data masih terhubung dengan transaksi lain.')
                ->withErrors(['Gagal menghapus barang: data masih terhubung dengan transaksi lain.']);
        }
    }

    public function purchases(Request $request)
    {
        $startDate = trim((string) $request->query('start_date', ''));
        $endDate = trim((string) $request->query('end_date', ''));
        $itemName = trim((string) $request->query('item_name', ''));
        $supplierId = trim((string) $request->query('supplier_id', ''));
        $perPage = (int) $request->query('per_page', 20);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $allRecords = $this->buildUnifiedPurchaseRecords(
            $startDate !== '' ? $startDate : null,
            $endDate !== '' ? $endDate : null,
            $itemName !== '' ? $itemName : null,
            $supplierId !== '' ? $supplierId : null
        );

        $summary = [
            'total_transactions' => $allRecords->count(),
            'total_qty' => (float) $allRecords->sum('quantity'),
            'total_amount' => (float) $allRecords->sum('total_amount'),
        ];

        $page = max(1, (int) $request->query('page', 1));
        $sliced = $allRecords->slice(($page - 1) * $perPage, $perPage)->values();
        $purchaseHistories = new LengthAwarePaginator(
            $sliced,
            $allRecords->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $suppliers = $this->supplierOptions();
        $productOptions = SupplierProduct::query()
            ->select('item_name', 'sku')
            ->whereNotNull('item_name')
            ->orderBy('item_name')
            ->get()
            ->unique('item_name')
            ->values();

        return view('suppliers.purchases', compact(
            'purchaseHistories',
            'suppliers',
            'productOptions',
            'summary',
            'startDate',
            'endDate',
            'itemName',
            'supplierId',
            'perPage'
        ));
    }

    /**
     * Build unified, real-time purchase history combining:
     * 1. Supplier PO items (supplier_pos + supplier_po_items, non-cancelled)
     * 2. Standalone real InBound receipts (without supplier_po_id, excluding Saldo Awal / Auto Reconcile)
     * 3. Manual SupplierPurchaseHistory entries
     */
    private function buildUnifiedPurchaseRecords(
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $itemName = null,
        ?string $supplierId = null
    ): Collection {
        $records = collect();

        // 1. Purchase Orders (SupplierPOItem + SupplierPO)
        $poItemsQuery = SupplierPOItem::query()
            ->with(['supplierPo.supplier', 'supplierProduct'])
            ->whereHas('supplierPo', function ($q) use ($startDate, $endDate, $supplierId) {
                $q->where('status', '!=', 'cancelled');
                if ($startDate) {
                    $q->whereDate('order_date', '>=', $startDate);
                }
                if ($endDate) {
                    $q->whereDate('order_date', '<=', $endDate);
                }
                if ($supplierId) {
                    $q->where('supplier_id', $supplierId);
                }
            });

        if ($itemName) {
            $poItemsQuery->whereHas('supplierProduct', function ($q) use ($itemName) {
                $q->where('item_name', 'like', "%{$itemName}%")
                    ->orWhere('sku', 'like', "%{$itemName}%");
            });
        }

        foreach ($poItemsQuery->get() as $poItem) {
            $po = $poItem->supplierPo;
            if (!$po) {
                continue;
            }
            $d1 = (float) ($poItem->discount_1 ?? $poItem->discount ?? 0);
            $d2 = (float) ($poItem->discount_2 ?? 0);
            $d3 = (float) ($poItem->discount_3 ?? 0);
            $d4 = (float) ($poItem->discount_4 ?? 0);
            $basePrice = (float) ($poItem->price ?? 0);
            $netUnitPrice = $basePrice * (1 - $d1 / 100) * (1 - $d2 / 100) * (1 - $d3 / 100) * (1 - $d4 / 100);
            $qty = (float) ($poItem->qty ?? 0);
            $lineTotal = $netUnitPrice * $qty;

            $orderDate = $po->order_date ? Carbon::parse($po->order_date) : $po->created_at;

            $records->push((object) [
                'source' => 'po',
                'sort_date' => $orderDate ? $orderDate->format('Y-m-d') : '1970-01-01',
                'sort_ts' => $po->created_at?->timestamp ?? 0,
                'purchase_date' => $orderDate,
                'supplier_id' => $po->supplier_id,
                'supplier' => $po->supplier,
                'invoice_number' => $po->po_number ?: $po->id,
                'reference_number' => $po->reference_number,
                'item_name' => $poItem->supplierProduct?->item_name ?: ('Produk #' . $poItem->supplier_product_id),
                'item_sku' => $poItem->supplierProduct?->sku,
                'quantity' => $qty,
                'unit_price' => $netUnitPrice,
                'total_amount' => $lineTotal,
                'status' => $po->status ?: 'pending',
                'payment_status' => $po->payment_status ?: 'unpaid',
                'po_id' => $po->id,
                'inbound_id' => null,
                'manual_model' => null,
            ]);
        }

        // 2. Standalone real InBounds (without supplier_po_id, excluding Saldo Awal / Auto Reconcile / Import / Manual Gudang)
        $inboundQuery = InBound::query()
            ->with(['supplier', 'supplierProduct'])
            ->whereNull('supplier_po_id')
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere(function ($sub) {
                        $sub->where('notes', 'not like', '%Saldo Awal%')
                            ->where('notes', 'not like', '%Auto Reconcile%')
                            ->where('notes', 'not like', '%Import Excel%')
                            ->where('notes', 'not like', '%Migrasi%')
                            ->where('notes', 'not like', '%Input Manual Stok Gudang%');
                    });
            })
            ->whereDoesntHave('supplier', function ($q) {
                $q->whereRaw('LOWER(name) = ?', ['saldo awal']);
            });

        if ($startDate) {
            $inboundQuery->whereDate('received_date', '>=', $startDate);
        }
        if ($endDate) {
            $inboundQuery->whereDate('received_date', '<=', $endDate);
        }
        if ($supplierId) {
            $inboundQuery->where('supplier_id', $supplierId);
        }
        if ($itemName) {
            $inboundQuery->whereHas('supplierProduct', function ($q) use ($itemName) {
                $q->where('item_name', 'like', "%{$itemName}%")
                    ->orWhere('sku', 'like', "%{$itemName}%");
            });
        }

        foreach ($inboundQuery->get() as $inb) {
            $recDate = $inb->received_date ? Carbon::parse($inb->received_date) : $inb->created_at;
            $qty = (float) ($inb->qty_received ?? 0);
            $unitPrice = (float) ($inb->hpp ?? 0);

            $records->push((object) [
                'source' => 'inbound',
                'sort_date' => $recDate ? $recDate->format('Y-m-d') : '1970-01-01',
                'sort_ts' => $inb->created_at?->timestamp ?? 0,
                'purchase_date' => $recDate,
                'supplier_id' => $inb->supplier_id,
                'supplier' => $inb->supplier,
                'invoice_number' => $inb->invoice_number ?: $inb->id,
                'reference_number' => $inb->id,
                'item_name' => $inb->supplierProduct?->item_name ?: ('Produk #' . $inb->supplier_product_id),
                'item_sku' => $inb->supplierProduct?->sku,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'total_amount' => $qty * $unitPrice,
                'status' => $inb->status ?: 'received',
                'payment_status' => null,
                'po_id' => null,
                'inbound_id' => $inb->id,
                'manual_model' => null,
            ]);
        }

        // 3. Manual SupplierPurchaseHistory entries
        $manualQuery = SupplierPurchaseHistory::query()->with('supplier');
        if ($startDate) {
            $manualQuery->whereDate('purchase_date', '>=', $startDate);
        }
        if ($endDate) {
            $manualQuery->whereDate('purchase_date', '<=', $endDate);
        }
        if ($supplierId) {
            $manualQuery->where('supplier_id', $supplierId);
        }
        if ($itemName) {
            $manualQuery->where(function ($q) use ($itemName) {
                $q->where('item_name', 'like', "%{$itemName}%")
                    ->orWhere('invoice_number', 'like', "%{$itemName}%");
            });
        }

        foreach ($manualQuery->get() as $history) {
            $records->push((object) [
                'source' => 'manual',
                'sort_date' => $history->purchase_date ? $history->purchase_date->format('Y-m-d') : '1970-01-01',
                'sort_ts' => $history->created_at?->timestamp ?? 0,
                'purchase_date' => $history->purchase_date,
                'supplier_id' => $history->supplier_id,
                'supplier' => $history->supplier,
                'invoice_number' => $history->invoice_number ?: '-',
                'reference_number' => null,
                'item_name' => $history->item_name,
                'item_sku' => null,
                'quantity' => (float) $history->quantity,
                'unit_price' => (float) $history->unit_price,
                'total_amount' => (float) $history->total_amount,
                'status' => $history->status ?: 'received',
                'payment_status' => null,
                'po_id' => null,
                'inbound_id' => null,
                'manual_model' => $history,
            ]);
        }

        return $records->sort(function ($a, $b) {
            $dateCmp = strcmp($b->sort_date, $a->sort_date);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }
            return ($b->sort_ts ?? 0) <=> ($a->sort_ts ?? 0);
        })->values();
    }

    public function createPurchase()
    {
        return view('suppliers.purchases-form', [
            'purchaseHistory' => new SupplierPurchaseHistory(['purchase_date' => now()->toDateString()]),
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.purchases.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan Riwayat',
        ]);
    }

    public function storePurchase(Request $request): RedirectResponse
    {
        $purchaseHistory = SupplierPurchaseHistory::query()->create($this->validatedPurchase($request));
        ActivityLogger::log('create', 'supplier_purchase', $purchaseHistory);

        return $this->backToSupplier($purchaseHistory->supplier_id, 'Riwayat pembelian berhasil dibuat.');
    }

    public function editPurchase(SupplierPurchaseHistory $purchaseHistory)
    {
        return view('suppliers.purchases-form', [
            'purchaseHistory' => $purchaseHistory,
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.purchases.update', $purchaseHistory),
            'method' => 'PUT',
            'submitLabel' => 'Update Riwayat',
        ]);
    }

    public function updatePurchase(Request $request, SupplierPurchaseHistory $purchaseHistory): RedirectResponse
    {
        $purchaseHistory->update($this->validatedPurchase($request));
        ActivityLogger::log('update', 'supplier_purchase', $purchaseHistory);

        return $this->backToSupplier($purchaseHistory->supplier_id, 'Riwayat pembelian berhasil diupdate.');
    }

    public function destroyPurchase(SupplierPurchaseHistory $purchaseHistory): RedirectResponse
    {
        $supplierId = $purchaseHistory->supplier_id;
        ActivityLogger::log('delete', 'supplier_purchase', $purchaseHistory, ['item_name' => $purchaseHistory->item_name]);
        $purchaseHistory->delete();

        return $this->backToSupplier($supplierId, 'Riwayat pembelian berhasil dihapus.');
    }

    public function paymentTerms()
    {
        $paymentTerms = SupplierPaymentTerm::query()
            ->with('supplier')
            ->orderByDesc('is_default')
            ->orderBy('due_days')
            ->get();

        return view('suppliers.payment-terms', compact('paymentTerms'));
    }

    public function createPaymentTerm()
    {
        return view('suppliers.payment-terms-form', [
            'paymentTerm' => new SupplierPaymentTerm(),
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.payment-terms.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan Termin',
        ]);
    }

    public function storePaymentTerm(Request $request): RedirectResponse
    {
        $paymentTerm = SupplierPaymentTerm::query()->create($this->validatedPaymentTerm($request));
        ActivityLogger::log('create', 'supplier_payment_term', $paymentTerm);

        return $this->backToSupplier($paymentTerm->supplier_id, 'Termin pembayaran berhasil dibuat.');
    }

    public function editPaymentTerm(SupplierPaymentTerm $paymentTerm)
    {
        return view('suppliers.payment-terms-form', [
            'paymentTerm' => $paymentTerm,
            'suppliers' => $this->supplierOptions(),
            'action' => route('suppliers.payment-terms.update', $paymentTerm),
            'method' => 'PUT',
            'submitLabel' => 'Update Termin',
        ]);
    }

    public function updatePaymentTerm(Request $request, SupplierPaymentTerm $paymentTerm): RedirectResponse
    {
        $paymentTerm->update($this->validatedPaymentTerm($request));
        ActivityLogger::log('update', 'supplier_payment_term', $paymentTerm);

        return $this->backToSupplier($paymentTerm->supplier_id, 'Termin pembayaran berhasil diupdate.');
    }

    public function destroyPaymentTerm(SupplierPaymentTerm $paymentTerm): RedirectResponse
    {
        $supplierId = $paymentTerm->supplier_id;
        ActivityLogger::log('delete', 'supplier_payment_term', $paymentTerm, ['name' => $paymentTerm->name]);
        $paymentTerm->delete();

        return $this->backToSupplier($supplierId, 'Termin pembayaran berhasil dihapus.');
    }

    private function validatedSupplier(Request $request, ?Supplier $supplier = null): array
    {
        $data = $request->validate($this->supplierRules($supplier), $this->validationMessages(), $this->supplierAttributes());

        $data['payment_due_days'] = $data['payment_due_days'] ?? 0;
        $data['debt_limit'] = $data['debt_limit'] ?? 0;

        return $data;
    }

    private function supplierRules(?Supplier $supplier = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'vendor_code' => ['nullable', 'string', 'max:100', Rule::unique('suppliers', 'vendor_code')->ignore($supplier?->id)],
            'vendor_type' => ['nullable', 'string', 'max:100'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'pic_phone' => ['nullable', 'string', 'max:50'],
            'pic_email' => ['nullable', 'email', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_name' => ['nullable', 'string', 'max:255'],
            'bank_account_number' => ['nullable', 'string', 'max:100'],
            'payment_due_days' => ['nullable', 'integer', 'min:0'],
            'debt_limit' => ['nullable', 'numeric', 'min:0'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'status' => ['required', 'in:active,inactive,blocked'],
            'notes' => ['nullable', 'string'],
        ];
    }

    private function validationMessages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'email' => 'Format :attribute tidak valid.',
            'max' => ':attribute maksimal :max karakter.',
            'min' => ':attribute minimal :min.',
            'integer' => ':attribute harus berupa angka bulat.',
            'numeric' => ':attribute harus berupa angka.',
            'unique' => ':attribute sudah digunakan.',
            'in' => ':attribute tidak valid.',
        ];
    }

    private function supplierAttributes(): array
    {
        return [
            'name' => 'nama supplier',
            'vendor_code' => 'kode vendor',
            'vendor_type' => 'tipe vendor',
            'company_name' => 'nama perusahaan',
            'pic_name' => 'nama PIC',
            'pic_phone' => 'nomor HP PIC',
            'pic_email' => 'email PIC',
            'email' => 'email perusahaan',
            'phone' => 'telepon perusahaan',
            'tax_number' => 'NPWP',
            'bank_name' => 'nama bank',
            'bank_account_name' => 'nama rekening',
            'bank_account_number' => 'nomor rekening',
            'payment_due_days' => 'termin default',
            'debt_limit' => 'limit hutang',
            'address' => 'alamat',
            'city' => 'kota',
            'province' => 'provinsi',
            'postal_code' => 'kode pos',
            'status' => 'status',
            'notes' => 'catatan',
        ];
    }

    private function validatedContact(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        $data['is_primary'] = $request->boolean('is_primary');

        return $data;
    }

    private function validatedProduct(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'sku' => ['nullable', 'string', 'max:100'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'item_name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'sub_category' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:50'],
            'last_purchase_price' => ['nullable', 'numeric', 'min:0'],
            'minimum_order_qty' => ['nullable', 'integer', 'min:1'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['last_purchase_price'] = $data['last_purchase_price'] ?? 0;
        $data['minimum_order_qty'] = $data['minimum_order_qty'] ?? 1;
        $data['lead_time_days'] = $data['lead_time_days'] ?? 0;

        return $data;
    }

    private function validatedPurchase(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'purchase_date' => ['required', 'date'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'item_name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:ordered,received,returned,cancelled'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['total_amount'] = $data['total_amount'] ?? ((float) $data['quantity'] * (float) $data['unit_price']);

        return $data;
    }

    private function validatedPaymentTerm(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'name' => ['required', 'string', 'max:255'],
            'due_days' => ['required', 'integer', 'min:0'],
            'down_payment_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'late_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['down_payment_percent'] = $data['down_payment_percent'] ?? 0;
        $data['late_fee_percent'] = $data['late_fee_percent'] ?? 0;
        $data['is_default'] = $request->boolean('is_default');

        return $data;
    }

    private function supplierOptions()
    {
        return Supplier::query()->orderBy('name')->get(['id', 'name', 'vendor_code']);
    }

    private function backToSupplier(string $supplierId, string $message): RedirectResponse
    {
        return redirect()->route('suppliers.show', $supplierId)->with('status', $message);
    }
}
