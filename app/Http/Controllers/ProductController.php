<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\GudangProduct;
use App\Models\OutBound;
use App\Models\Product;
use App\Models\Rak;
use App\Models\SubCategory;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

use App\Services\StockSyncService;

class ProductController extends Controller
{
    /**
     * Display a listing of unified master products.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $category = $request->input('category');
        $brand = $request->input('brand');
        $stockStatus = $request->input('stock_status');

        $categoriesList = SupplierProduct::select('category')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->pluck('category');

        $brandsList = SupplierProduct::select('brand')
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->distinct()
            ->pluck('brand');

        $query = SupplierProduct::with(['gudangProducts.rack'])
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('item_name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('sub_category', 'like', "%{$search}%");
                });
            })
            ->when($category, function ($q, $category) {
                $q->where('category', $category);
            })
            ->when($brand, function ($q, $brand) {
                $q->where('brand', $brand);
            });

        $products = $query->latest()->paginate(15)->withQueryString();

        $pageProductIds = $products->getCollection()->pluck('id')->filter()->values();
        $pendingQtyByProduct = $pageProductIds->isNotEmpty()
            ? \App\Models\InBound::selectRaw('supplier_product_id, SUM(CASE WHEN qty_received > COALESCE(qty_allocated, 0) THEN (qty_received - COALESCE(qty_allocated, 0)) ELSE 0 END) as pending_qty')
                ->whereIn('supplier_product_id', $pageProductIds)
                ->whereIn('status', ['pending', 'partial'])
                ->groupBy('supplier_product_id')
                ->pluck('pending_qty', 'supplier_product_id')
            : collect();

        return view('products.index', compact(
            'products',
            'search',
            'category',
            'brand',
            'stockStatus',
            'categoriesList',
            'brandsList',
            'pendingQtyByProduct'
        ));
    }

    private function authorizeManageProducts(): void
    {
        $user = auth()->user();
        if ($user && $user->hasRole(\App\Models\User::ROLE_GUDANG) && ! $user->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN])) {
            abort(403, 'Role Gudang hanya dapat melihat Master Produk (view-only) untuk mengecek lokasi rak.');
        }
    }

    /**
     * Show form to create a new master product.
     */
    public function create()
    {
        $this->authorizeManageProducts();
        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $subCategories = SubCategory::orderBy('name')->get();
        $racks = Rak::orderBy('rak_kode')->get();
        try {
            $masterVariants = \App\Models\Variant::orderBy('name')->get();
        } catch (\Throwable $e) {
            $masterVariants = collect();
        }
        $gudangProducts = GudangProduct::with('supplierProduct')->get();

        return view('products.create', compact('brands', 'categories', 'subCategories', 'racks', 'masterVariants', 'gudangProducts'));
    }

    /**
     * Store new master product in storage.
     */
    public function store(Request $request)
    {
        $this->authorizeManageProducts();
        // Support both item_name and product_name
        $itemName = $request->filled('item_name') ? $request->item_name : $request->input('product_name');
        $request->merge(['item_name' => $itemName]);

        $request->validate([
            'item_name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sub_category' => 'nullable|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'min_stock' => 'nullable|integer|min:0',
            'initial_qty' => 'nullable|integer|min:0',
            'rack_id' => 'nullable|exists:raks,rak_kode',
            'gudang_type' => 'nullable|string|max:100',
        ]);

        try {
            DB::transaction(function () use ($request, $itemName) {
                $brandName = trim($request->brand ?? '');
                if ($brandName !== '') {
                    $existingBrand = Brand::whereRaw('LOWER(name) = ?', [strtolower($brandName)])->first();
                    if (!$existingBrand) {
                        $existingBrand = Brand::create(['name' => $brandName, 'image' => '', 'alt' => '']);
                    }
                    $brandName = $existingBrand->name;
                } else {
                    $brandName = null;
                }

                $categoryName = trim($request->category ?? '');
                $subCategoryName = trim($request->sub_category ?? '');
                if ($categoryName !== '') {
                    $existingCategory = Category::whereRaw('LOWER(name) = ?', [strtolower($categoryName)])->first();
                    if (!$existingCategory) {
                        $existingCategory = Category::create(['name' => $categoryName]);
                    }
                    $categoryName = $existingCategory->name;

                    if ($subCategoryName !== '') {
                        $existingSub = SubCategory::where('category_id', $existingCategory->id)
                            ->whereRaw('LOWER(name) = ?', [strtolower($subCategoryName)])
                            ->first();
                        if (!$existingSub) {
                            SubCategory::create([
                                'category_id' => $existingCategory->id,
                                'name' => $subCategoryName
                            ]);
                        }
                    }
                }

                $sku = trim($request->sku ?? '');
                if ($sku === '') {
                    $sku = 'SKU-' . strtoupper(substr(md5($itemName), 0, 8));
                }

                $supplier = Supplier::first();
                if (!$supplier) {
                    $supplier = Supplier::create(['name' => 'Supplier General', 'status' => 'active']);
                }

                $productData = [
                    'supplier_id' => $supplier->id,
                    'sku' => $sku,
                    'item_name' => $itemName,
                    'brand' => $brandName,
                    'category' => $categoryName ?: null,
                    'sub_category' => $subCategoryName ?: null,
                    'last_purchase_price' => $request->price ?? 0,
                    'unit' => $request->unit ?: 'pcs',
                    'status' => 'active'
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('supplier_products', 'min_stock')) {
                    $productData['min_stock'] = $request->filled('min_stock') ? (int) $request->min_stock : 50;
                }
                $product = SupplierProduct::create($productData);

                $rackId = $request->rack_id ?: Rak::value('rak_kode');
                $initialQty = (int) ($request->initial_qty ?? 0);

                if ($rackId) {
                    $selectedRack = Rak::where('rak_kode', $rackId)->first();
                    $gudangType = $request->gudang_type ?: ($selectedRack ? strtoupper($selectedRack->gudang ?? 'JS') : 'JS');

                    $gp = GudangProduct::create([
                        'id' => GudangProduct::generateId($sku),
                        'supplier_product_id' => $product->id,
                        'rack_id' => $rackId,
                        'gudang_type' => $gudangType,
                        'qty' => $initialQty,
                        'price' => $request->price ?? 0,
                        'discount' => 0,
                        'status' => 'stored',
                    ]);

                    if ($initialQty > 0) {
                        StockSyncService::syncGudangStock($gp, true, $supplier->id, 'Saldo Awal Master Produk');
                    }
                }

                // Register submitted variants to master variants table if any
                if ($request->has('variations') && is_array($request->variations)) {
                    foreach ($request->variations as $var) {
                        $vVal = trim($var['variation_value'] ?? '');
                        if ($vVal !== '' && strtolower($vVal) !== 'default') {
                            try {
                                \App\Models\Variant::firstOrCreate(['name' => $vVal]);
                            } catch (\Throwable $e) {}
                        }
                    }
                }

                StockSyncService::syncProductCatalog($product);
            });

            return redirect()->route('products.index')->with('success', 'Master Produk berhasil ditambahkan dan stok disinkronkan.');
        } catch (\Throwable $e) {
            $msg = \App\Support\FriendlyError::message($e, 'Gagal menyimpan produk');
            return back()->withInput()->with('error', $msg)->withErrors(['error' => $msg]);
        }
    }

    /**
     * Display the specified product.
     */
    public function show($id)
    {
        return $this->edit($id);
    }

    /**
     * Inline update for product unit price directly from Master Produk list.
     */
    public function updatePrice(Request $request, $id)
    {
        $this->authorizeManageProducts();
        $validated = $request->validate([
            'price' => 'required|numeric|min:0|max:999999999999',
        ], [
            'price.required' => 'Harga unit wajib diisi.',
            'price.numeric' => 'Harga unit harus berupa angka.',
            'price.min' => 'Harga unit tidak boleh negatif.',
        ]);

        $newPrice = round((float) $validated['price'], 2);

        try {
            $product = DB::transaction(function () use ($id, $newPrice) {
                $lockedProduct = SupplierProduct::where('id', $id)->lockForUpdate()->firstOrFail();

                $lockedProduct->update([
                    'last_purchase_price' => $newPrice,
                ]);

                GudangProduct::where('supplier_product_id', $lockedProduct->id)
                    ->update(['price' => $newPrice]);

                StockSyncService::syncProductCatalog($lockedProduct);

                return $lockedProduct;
            });

            $formatted = 'Rp ' . number_format($newPrice, 0, ',', '.');

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Harga unit ' . $product->item_name . ' berhasil diperbarui.',
                    'data' => [
                        'id' => $product->id,
                        'price' => $newPrice,
                        'formatted_price' => $formatted,
                    ],
                ]);
            }

            return back()->with('success', 'Harga unit ' . $product->item_name . ' berhasil diperbarui menjadi ' . $formatted . '.');
        } catch (\Throwable $e) {
            $msg = \App\Support\FriendlyError::message($e, 'Gagal memperbarui harga unit');

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                ], 500);
            }

            return back()->with('error', $msg);
        }
    }

    /**
     * Show edit form.
     */
    public function edit($id)
    {
        $this->authorizeManageProducts();
        $product = SupplierProduct::with('gudangProducts.rack')->findOrFail($id);
        $catalogProduct = null;
        if (!empty($product->sku)) {
            $catalogProduct = Product::where('seller_sku', $product->sku)->first();
        }
        if (!$catalogProduct && !empty($product->item_name)) {
            $catalogProduct = Product::where('product_name', $product->item_name)->first();
        }

        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $subCategories = SubCategory::orderBy('name')->get();
        $racks = Rak::orderBy('rak_kode')->get();
        try {
            $masterVariants = \App\Models\Variant::orderBy('name')->get();
        } catch (\Throwable $e) {
            $masterVariants = collect();
        }
        $gudangProducts = GudangProduct::with('supplierProduct')->get();

        return view('products.edit', compact('product', 'catalogProduct', 'brands', 'categories', 'subCategories', 'racks', 'masterVariants', 'gudangProducts'));
    }

    /**
     * Update master product.
     */
    public function update(Request $request, $id)
    {
        $this->authorizeManageProducts();
        $product = SupplierProduct::findOrFail($id);

        $itemName = $request->filled('item_name') ? $request->item_name : $request->input('product_name');
        $request->merge(['item_name' => $itemName]);

        $validated = $request->validate([
            'item_name' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'brand' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sub_category' => 'nullable|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'min_stock' => 'nullable|integer|min:0',
            'product_description' => 'nullable|string',
            'product_id' => 'nullable|string|max:100',
            'tts_product_url' => 'nullable|url|max:1000',
            'toko_product_url' => 'nullable|url|max:1000',
            'minimum_order_quantity' => 'nullable|integer|min:1',
            'cod' => 'nullable|in:Y,N',
            'pre_order_time' => 'nullable|integer|min:0',
            'parcel_weight' => 'nullable|numeric|min:0',
            'parcel_length' => 'nullable|numeric|min:0',
            'parcel_width' => 'nullable|numeric|min:0',
            'parcel_height' => 'nullable|numeric|min:0',
            'size_chart' => 'nullable|url|max:1000',
            'main_image' => 'nullable|url|max:1000',
            'image_2' => 'nullable|url|max:1000',
            'image_3' => 'nullable|url|max:1000',
            'image_4' => 'nullable|url|max:1000',
            'image_5' => 'nullable|url|max:1000',
            'image_6' => 'nullable|url|max:1000',
            'image_7' => 'nullable|url|max:1000',
            'image_8' => 'nullable|url|max:1000',
            'image_9' => 'nullable|url|max:1000',
            'warranty_type' => 'nullable|string|max:255',
            'with_battery' => 'nullable|string|max:255',
            'battery_in_the_product' => 'nullable|string|max:255',
            'with_magnet' => 'nullable|string|max:255',
            'plug_type' => 'nullable|string|max:255',
            'product_condition' => 'nullable|string|max:255',
            'materials' => 'nullable|string|max:255',
            'run_time' => 'nullable|string|max:255',
            'robot_vacuum_features' => 'nullable|string|max:255',
            'iron_features' => 'nullable|string|max:255',
            'contains_dangerous_goods' => 'nullable|string|max:255',
            'sni_certificate' => 'nullable|string',
            'stock_allocations' => 'nullable|array',
            'stock_allocations.*.id' => 'nullable|string',
            'stock_allocations.*.rack_id' => 'required_with:stock_allocations|exists:raks,rak_kode',
            'stock_allocations.*.qty' => 'required_with:stock_allocations|integer',
        ]);

        try {
            DB::transaction(function () use ($request, $validated, $product, $itemName) {
                $oldSku = $product->sku;
                $oldItemName = $product->item_name;

                $brandName = trim($request->brand ?? '');
                if ($brandName !== '') {
                    $existingBrand = Brand::whereRaw('LOWER(name) = ?', [strtolower($brandName)])->first();
                    if (!$existingBrand) {
                        $existingBrand = Brand::create(['name' => $brandName, 'image' => '', 'alt' => '']);
                    }
                    $brandName = $existingBrand->name;
                } else {
                    $brandName = null;
                }

                $categoryName = trim($request->category ?? '');
                $subCategoryName = trim($request->sub_category ?? '');
                if ($categoryName !== '') {
                    $existingCategory = Category::whereRaw('LOWER(name) = ?', [strtolower($categoryName)])->first();
                    if (!$existingCategory) {
                        $existingCategory = Category::create(['name' => $categoryName]);
                    }
                    $categoryName = $existingCategory->name;

                    if ($subCategoryName !== '') {
                        $existingSub = SubCategory::where('category_id', $existingCategory->id)
                            ->whereRaw('LOWER(name) = ?', [strtolower($subCategoryName)])
                            ->first();
                        if (!$existingSub) {
                            SubCategory::create([
                                'category_id' => $existingCategory->id,
                                'name' => $subCategoryName
                            ]);
                        }
                    }
                }

                $updateData = [
                    'item_name' => $itemName,
                    'sku' => $request->sku,
                    'brand' => $brandName,
                    'category' => $categoryName ?: null,
                    'sub_category' => $subCategoryName ?: null,
                    'last_purchase_price' => $request->price ?? $product->last_purchase_price,
                    'unit' => $request->unit ?: $product->unit,
                    'minimum_order_qty' => $request->filled('minimum_order_quantity')
                        ? (int) $request->minimum_order_quantity
                        : $product->minimum_order_qty,
                    'notes' => array_key_exists('product_description', $validated)
                        ? $validated['product_description']
                        : $product->notes,
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('supplier_products', 'min_stock') && $request->filled('min_stock')) {
                    $updateData['min_stock'] = (int) $request->min_stock;
                }
                $product->update($updateData);

                // If stock allocations section was submitted from edit form (including when all rows were removed)
                if ($request->boolean('stock_allocations_submitted') || ($request->has('stock_allocations') && is_array($request->stock_allocations))) {
                    $processedIds = [];
                    foreach ((array) $request->input('stock_allocations', []) as $alloc) {
                        $allocId = $alloc['id'] ?? null;
                        $rackId = $alloc['rack_id'] ?? null;
                        $qty = (int) ($alloc['qty'] ?? 0);
                        if (!$rackId) continue;

                        $rack = Rak::where('rak_kode', $rackId)->first();
                        $gudangType = $rack ? strtoupper($rack->gudang ?? 'JS') : 'JS';

                        $gp = null;
                        if (!empty($allocId)) {
                            $gp = GudangProduct::where('id', $allocId)
                                ->where('supplier_product_id', $product->id)
                                ->first();
                        }

                        if ($gp) {
                            $oldQty = (int) $gp->qty;
                            $gp->update([
                                'rack_id' => $rackId,
                                'gudang_type' => $gudangType,
                                'qty' => $qty,
                                'price' => $request->price ?? $gp->price,
                            ]);
                            if ($oldQty !== $qty) {
                                $diff = $qty - $oldQty;
                                try {
                                    \App\Services\StockMutationService::recordMutation([
                                        'supplier_product_id' => $product->id,
                                        'gudang_product_id'   => $gp->id,
                                        'rack_id'             => $rackId,
                                        'gudang_type'         => $gudangType,
                                        'transaction_date'    => now(),
                                        'mutation_type'       => 'adjustment',
                                        'reference_type'      => 'adjustment',
                                        'reference_number'    => 'ADJ-PRODUCT-EDIT',
                                        'qty_in'              => $diff > 0 ? $diff : 0,
                                        'qty_out'             => $diff < 0 ? abs($diff) : 0,
                                        'unit_cost'           => (float) ($request->price ?? $gp->price ?? 0),
                                        'notes'               => 'Edit Produk di Rak ' . $rackId . ' (' . ($diff > 0 ? "+$diff" : "$diff") . ')',
                                    ]);
                                } catch (\Throwable $ex) {
                                    \Illuminate\Support\Facades\Log::warning('ProductController::update StockMutation failed: ' . $ex->getMessage());
                                }
                            }
                            $processedIds[] = $gp->id;
                        } else {
                            // Check if an allocation with this rack already exists for this product
                            $existingGp = GudangProduct::where('supplier_product_id', $product->id)
                                ->where('rack_id', $rackId)
                                ->first();

                            if ($existingGp) {
                                $oldQty = (int) $existingGp->qty;
                                $existingGp->update([
                                    'gudang_type' => $gudangType,
                                    'qty' => $qty,
                                    'price' => $request->price ?? $existingGp->price,
                                ]);
                                if ($oldQty !== $qty) {
                                    $diff = $qty - $oldQty;
                                    try {
                                        \App\Services\StockMutationService::recordMutation([
                                            'supplier_product_id' => $product->id,
                                            'gudang_product_id'   => $existingGp->id,
                                            'rack_id'             => $rackId,
                                            'gudang_type'         => $gudangType,
                                            'transaction_date'    => now(),
                                            'mutation_type'       => 'adjustment',
                                            'reference_type'      => 'adjustment',
                                            'reference_number'    => 'ADJ-PRODUCT-EDIT',
                                            'qty_in'              => $diff > 0 ? $diff : 0,
                                            'qty_out'             => $diff < 0 ? abs($diff) : 0,
                                            'unit_cost'           => (float) ($request->price ?? $existingGp->price ?? 0),
                                            'notes'               => 'Edit Produk di Rak ' . $rackId . ' (' . ($diff > 0 ? "+$diff" : "$diff") . ')',
                                        ]);
                                    } catch (\Throwable $ex) {
                                        \Illuminate\Support\Facades\Log::warning('ProductController::update StockMutation failed: ' . $ex->getMessage());
                                    }
                                }
                                $processedIds[] = $existingGp->id;
                            } else {
                                $newGp = GudangProduct::create([
                                    'id' => GudangProduct::generateId($product->sku),
                                    'supplier_product_id' => $product->id,
                                    'rack_id' => $rackId,
                                    'gudang_type' => $gudangType,
                                    'qty' => $qty,
                                    'price' => $request->price ?? 0,
                                    'discount' => 0,
                                    'status' => 'stored',
                                ]);
                                if ($qty > 0) {
                                    try {
                                        \App\Services\StockMutationService::recordMutation([
                                            'supplier_product_id' => $product->id,
                                            'gudang_product_id'   => $newGp->id,
                                            'rack_id'             => $rackId,
                                            'gudang_type'         => $gudangType,
                                            'transaction_date'    => now(),
                                            'mutation_type'       => 'adjustment',
                                            'reference_type'      => 'adjustment',
                                            'reference_number'    => 'ADJ-PRODUCT-EDIT',
                                            'qty_in'              => $qty,
                                            'qty_out'             => 0,
                                            'unit_cost'           => (float) ($request->price ?? 0),
                                            'notes'               => 'Tambah Alokasi Rak ' . $rackId . ' via Edit Produk',
                                        ]);
                                    } catch (\Throwable $ex) {
                                        \Illuminate\Support\Facades\Log::warning('ProductController::update StockMutation failed: ' . $ex->getMessage());
                                    }
                                }
                                $processedIds[] = $newGp->id;
                            }
                        }
                    }

                    // Delete allocations that were removed by the user in the form
                    $removedGps = GudangProduct::where('supplier_product_id', $product->id)
                        ->when(!empty($processedIds), fn ($q) => $q->whereNotIn('id', $processedIds))
                        ->get();

                    foreach ($removedGps as $rem) {
                        $removedQty = (int) $rem->qty;
                        $remRackId = $rem->rack_id;
                        $remGudangType = $rem->gudang_type;
                        $remPrice = (float) ($request->price ?? $rem->price ?? $product->last_purchase_price ?? 0);
                        $remId = $rem->id;

                        $hasOutbounds = OutBound::where('gudang_product_id', $rem->id)->exists();
                        if (!$hasOutbounds) {
                            $rem->delete();
                        } else {
                            $rem->update(['qty' => 0]);
                        }

                        if ($removedQty !== 0) {
                            try {
                                \App\Services\StockMutationService::recordMutation([
                                    'supplier_product_id' => $product->id,
                                    'gudang_product_id'   => $remId,
                                    'rack_id'             => $remRackId,
                                    'gudang_type'         => $remGudangType,
                                    'transaction_date'    => now(),
                                    'mutation_type'       => 'adjustment',
                                    'reference_type'      => 'adjustment',
                                    'reference_number'    => 'ADJ-PRODUCT-EDIT',
                                    'qty_in'              => $removedQty < 0 ? abs($removedQty) : 0,
                                    'qty_out'             => $removedQty > 0 ? $removedQty : 0,
                                    'unit_cost'           => $remPrice,
                                    'notes'               => 'Hapus Alokasi Rak ' . $remRackId . ' via Edit Produk (' . ($removedQty > 0 ? "-{$removedQty}" : '+' . abs($removedQty)) . ')',
                                ]);
                            } catch (\Throwable $ex) {
                                \Illuminate\Support\Facades\Log::warning('ProductController::update removed rack StockMutation failed: ' . $ex->getMessage());
                            }
                        }
                    }
                }

                $catalogFields = [
                    'product_description',
                    'product_id',
                    'tts_product_url',
                    'toko_product_url',
                    'minimum_order_quantity',
                    'cod',
                    'pre_order_time',
                    'parcel_weight',
                    'parcel_length',
                    'parcel_width',
                    'parcel_height',
                    'size_chart',
                    'main_image',
                    'image_2',
                    'image_3',
                    'image_4',
                    'image_5',
                    'image_6',
                    'image_7',
                    'image_8',
                    'image_9',
                    'warranty_type',
                    'with_battery',
                    'battery_in_the_product',
                    'with_magnet',
                    'plug_type',
                    'product_condition',
                    'materials',
                    'run_time',
                    'robot_vacuum_features',
                    'iron_features',
                    'contains_dangerous_goods',
                    'sni_certificate',
                ];
                $catalogAttributes = [];
                foreach ($catalogFields as $field) {
                    if ($request->exists($field)) {
                        $catalogAttributes[$field] = $validated[$field] ?? null;
                    }
                }

                StockSyncService::syncProductCatalog($product, $oldSku, $oldItemName, $catalogAttributes);
            });

            $returnUrl = (string) $request->input('_return_url', '');
            if ($returnUrl !== '' && str_starts_with($returnUrl, '/products') && !str_starts_with($returnUrl, '//')) {
                return redirect($returnUrl)->with('success', 'Master Produk berhasil diperbarui dan disinkronkan.');
            }

            return redirect()->route('products.index')->with('success', 'Master Produk berhasil diperbarui dan disinkronkan.');
        } catch (\Throwable $e) {
            $msg = \App\Support\FriendlyError::message($e, 'Gagal memperbarui produk');
            return back()->withInput()->with('error', $msg)->withErrors(['error' => $msg]);
        }
    }

    /**
     * Delete master product and its stock records.
     */
    public function destroy($id)
    {
        $this->authorizeManageProducts();
        $product = SupplierProduct::findOrFail($id);

        if ($product->inbounds()->exists()) {
            return redirect()->route('products.index')
                ->with('error', 'Produk tidak dapat dihapus karena sudah memiliki riwayat penerimaan barang (Inbound).')
                ->withErrors(['Produk tidak dapat dihapus karena sudah memiliki riwayat penerimaan barang (Inbound).']);
        }

        $gudangProductIds = $product->gudangProducts()->withTrashed()->pluck('id');
        if (OutBound::whereIn('gudang_product_id', $gudangProductIds)->exists()) {
            return redirect()->route('products.index')
                ->with('error', 'Produk tidak dapat dihapus karena sudah memiliki riwayat pengeluaran barang (Outbound).')
                ->withErrors(['Produk tidak dapat dihapus karena sudah memiliki riwayat pengeluaran barang (Outbound).']);
        }

        if (DB::table('supplier_po_items')->where('supplier_product_id', $product->id)->exists()) {
            return redirect()->route('products.index')
                ->with('error', 'Produk tidak dapat dihapus karena tercatat dalam Purchase Order (PO).')
                ->withErrors(['Produk tidak dapat dihapus karena tercatat dalam Purchase Order (PO).']);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('warehouse_tasks') && \Illuminate\Support\Facades\Schema::hasColumn('warehouse_tasks', 'gudang_product_id')) {
            if (DB::table('warehouse_tasks')->whereIn('gudang_product_id', $gudangProductIds)->exists()) {
                return redirect()->route('products.index')
                    ->with('error', 'Produk tidak dapat dihapus karena masih terhubung dengan Warehouse Task.')
                    ->withErrors(['Produk tidak dapat dihapus karena masih terhubung dengan Warehouse Task.']);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('sales_order_items')) {
            if (DB::table('sales_order_items')->where('product_code', $product->sku)->orWhere('product_name', $product->item_name)->exists()) {
                return redirect()->route('products.index')
                    ->with('error', 'Produk tidak dapat dihapus karena tercatat dalam transaksi Sales Order.')
                    ->withErrors(['Produk tidak dapat dihapus karena tercatat dalam transaksi Sales Order.']);
            }
        }

        try {
            DB::transaction(function () use ($product) {
                Product::where('seller_sku', $product->sku)->orWhere('product_name', $product->item_name)->delete();
                $product->gudangProducts()->withTrashed()->forceDelete();
                DB::table('stock_mutations')->where('supplier_product_id', $product->id)->delete();
                DB::table('bundle_promo_items')->where('supplier_product_id', $product->id)->delete();
                $product->delete();
            });

            return redirect()->route('products.index')->with('success', 'Master Produk dan stoknya berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Gagal hapus master produk: ' . $e->getMessage());

            return redirect()->route('products.index')
                ->with('error', 'Gagal menghapus produk: data masih terhubung dengan transaksi lain.')
                ->withErrors(['Gagal menghapus produk: data masih terhubung dengan transaksi lain.']);
        }
    }

    /**
     * Trigger full stock synchronization from Master Products UI.
     */
    public function sync()
    {
        $this->authorizeManageProducts();
        $report = StockSyncService::reconcileAllStock();

        return redirect()
            ->route('products.index')
            ->with('success', "Sinkronisasi berhasil! {$report['synced_count']} data produk, stok gudang, dan katalog ekspor telah diselaraskan.")
            ->with('status', "Sinkronisasi berhasil! {$report['synced_count']} data produk, stok gudang, dan katalog ekspor telah diselaraskan.");
    }

    /**
     * Import products via Excel.
     */
    public function import(Request $request)
    {
        $this->authorizeManageProducts();
        return app(GudangProductController::class)->import($request);
    }

    /**
     * Download Excel template for product import
     */
    public function downloadTemplate()
    {
        return app(GudangProductController::class)->downloadTemplate();
    }

    /**
     * Export products into TikTok batch edit Excel template with clean layout styling
     */
    public function export()
    {
        $templatePath = base_path('Tiktoksellercenter_batchedit_20260520_all_information_template_7.xlsx');

        if (!file_exists($templatePath)) {
            return app(GudangProductController::class)->export();
        }

        try {
            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getSheetByName('Template') ?: $spreadsheet->getActiveSheet();
            
            $highestColumn = $sheet->getHighestColumn();
            $colsCount = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

            $headerKeys = [];
            for ($col = 1; $col <= $colsCount; $col++) {
                $cellVal = trim((string)$sheet->getCell([$col, 1])->getValue());
                if ($cellVal !== '') {
                    $headerKeys[$cellVal] = $col;
                }
            }

            $products = Product::all();
            if ($products->isEmpty()) {
                return app(GudangProductController::class)->export();
            }

            $modelMap = Product::getHeaderMap();
            $dbToTikTokMap = array_flip($modelMap);

            $currentRow = 6;
            foreach ($products as $product) {
                foreach ($dbToTikTokMap as $dbField => $tikTokKey) {
                    if (isset($headerKeys[$tikTokKey])) {
                        $colIndex = $headerKeys[$tikTokKey];
                        $val = $product->$dbField;

                        if ($dbField === 'price') {
                            $val = floatval($val);
                        } elseif (in_array($dbField, ['quantity', 'parcel_weight', 'parcel_length', 'parcel_width', 'parcel_height', 'minimum_order_quantity', 'pre_order_time'])) {
                            $val = $val !== null ? intval($val) : null;
                        }

                        $sheet->setCellValue([$colIndex, $currentRow], $val);
                    }
                }
                $currentRow++;
            }

            // Apply professional styling
            $lastRow = max($currentRow - 1, 6);
            if ($lastRow >= 6) {
                $sheet->getStyle("A1:{$highestColumn}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => ['rgb' => '1E293B']],
                    'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER]
                ]);

                // Auto-fit column widths up to first 30 columns for performance
                for ($c = 1; $c <= min($colsCount, 30); $c++) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $sheet->getColumnDimension($colLetter)->setAutoSize(true);
                }
            }

            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $filename = 'Export_Produk_Saktindo_' . date('Ymd_His') . '.xlsx';
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . urlencode($filename) . '"');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal mengekspor data produk TikTok'));
        }
    }
}
