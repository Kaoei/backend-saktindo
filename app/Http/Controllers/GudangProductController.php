<?php

namespace App\Http\Controllers;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\SupplierProduct;
use App\Models\Brand;
use App\Models\Category;
use App\Models\SubCategory;
use App\Services\StockSyncService;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

class GudangProductController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $gudang = strtoupper(trim((string) $request->input('gudang', '')));
        $allowedPerPage = [10, 25, 50, 100];
        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = 25;
        }

        $query = GudangProduct::with([
            'supplierProduct:id,item_name,sku,brand,unit',
            'rack:rak_kode,location,gudang',
        ]);

        if ($gudang !== '') {
            $query->where(function ($q) use ($gudang) {
                $q->whereRaw("UPPER(COALESCE(gudang_type, '')) = ?", [$gudang])
                    ->orWhereHas('rack', function ($rq) use ($gudang) {
                        $rq->whereRaw("UPPER(COALESCE(gudang, '')) = ?", [$gudang]);
                    });
            });
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('id', 'like', $like)
                    ->orWhere('rack_id', 'like', $like)
                    ->orWhere('gudang_type', 'like', $like)
                    ->orWhereHas('supplierProduct', function ($spq) use ($like) {
                        $spq->where('item_name', 'like', $like)
                            ->orWhere('sku', 'like', $like)
                            ->orWhere('brand', 'like', $like);
                    })
                    ->orWhereHas('rack', function ($rq) use ($like) {
                        $rq->where('rak_kode', 'like', $like)
                            ->orWhere('location', 'like', $like);
                    })
                    ->orWhereHas('supplierProduct.inbounds', function ($inq) use ($like) {
                        $inq->where('invoice_number', 'like', $like)
                            ->orWhereHas('supplierPo', function ($poq) use ($like) {
                                $poq->where('po_number', 'like', $like);
                            });
                    });
            });
        }

        // O(1) SQL aggregates instead of loading all 3,800+ rows into PHP memory
        $totalProduk = (clone $query)->count();
        $totalQty = (int) ((clone $query)->sum('qty') ?? 0);

        $products = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Batch-load sibling racks and inbound metadata ONLY for the current page's products (max 25–100 IDs)
        $pageProductIds = $products->getCollection()
            ->pluck('supplier_product_id')
            ->filter()
            ->unique()
            ->values();

        $otherRacksByProduct = collect();
        $latestInboundByProduct = collect();
        $partialInboundByProduct = collect();

        if ($pageProductIds->isNotEmpty()) {
            $otherRacksByProduct = GudangProduct::with('rack:rak_kode,location,gudang')
                ->whereIn('supplier_product_id', $pageProductIds)
                ->where('qty', '>', 0)
                ->get(['id', 'supplier_product_id', 'rack_id', 'qty'])
                ->groupBy('supplier_product_id');

            $pageInbounds = InBound::with('supplierPo:id,po_number')
                ->whereIn('supplier_product_id', $pageProductIds)
                ->orderByDesc('received_date')
                ->orderByDesc('id')
                ->get(['id', 'supplier_product_id', 'supplier_po_id', 'invoice_number', 'received_date', 'status', 'qty_received', 'qty_allocated'])
                ->groupBy('supplier_product_id');

            foreach ($pageInbounds as $spId => $rows) {
                $latestInboundByProduct->put($spId, $rows->first());
                $partialRow = $rows->firstWhere('status', 'partial');
                if ($partialRow) {
                    $partialInboundByProduct->put($spId, $partialRow);
                }
            }
        }

        $totalJS = GudangProduct::where(function ($q) {
            $q->where('gudang_type', 'JS')
              ->orWhereHas('rack', function ($rq) {
                  $rq->where('gudang', 'JS');
              });
        })->sum('qty');

        $topRakJS = GudangProduct::select('rack_id', DB::raw('SUM(qty) as total_qty'))
            ->where(function ($q) {
                $q->where('gudang_type', 'JS')
                  ->orWhereHas('rack', function ($rq) {
                      $rq->where('gudang', 'JS');
                  });
            })
            ->whereNotNull('rack_id')
            ->groupBy('rack_id')
            ->orderByDesc('total_qty')
            ->take(3)
            ->get();

        $totalSJB = GudangProduct::where(function ($q) {
            $q->where('gudang_type', 'SJB')
              ->orWhereHas('rack', function ($rq) {
                  $rq->where('gudang', 'SJB')->orWhere('gudang', 'sjb');
              });
        })->sum('qty');

        $topRakSJB = GudangProduct::select('rack_id', DB::raw('SUM(qty) as total_qty'))
            ->where(function ($q) {
                $q->where('gudang_type', 'SJB')
                  ->orWhereHas('rack', function ($rq) {
                      $rq->where('gudang', 'SJB')->orWhere('gudang', 'sjb');
                  });
            })
            ->whereNotNull('rack_id')
            ->groupBy('rack_id')
            ->orderByDesc('total_qty')
            ->take(3)
            ->get();

        $totalRK = GudangProduct::where(function ($q) {
            $q->where('gudang_type', 'RK')
              ->orWhereHas('rack', function ($rq) {
                  $rq->where('gudang', 'RK')->orWhere('gudang', 'rk');
              });
        })->sum('qty');

        $topRakRK = GudangProduct::select('rack_id', DB::raw('SUM(qty) as total_qty'))
            ->where(function ($q) {
                $q->where('gudang_type', 'RK')
                  ->orWhereHas('rack', function ($rq) {
                      $rq->where('gudang', 'RK')->orWhere('gudang', 'rk');
                  });
            })
            ->whereNotNull('rack_id')
            ->groupBy('rack_id')
            ->orderByDesc('total_qty')
            ->take(3)
            ->get();

        $racks = Rak::orderBy('rak_kode')->get(['rak_kode', 'location', 'gudang']);
        $brands = Brand::orderBy('name')->get(['name']);
        $categories = Category::orderBy('name')->get(['name']);

        $partialQuery = InBound::where('status', 'partial');
        $partialInboundsCount = (clone $partialQuery)->count();
        $partialInbounds = $partialQuery
            ->with(['supplierProduct:id,item_name,unit'])
            ->latest('id')
            ->take(4)
            ->get(['id', 'supplier_product_id', 'qty_received', 'qty_allocated', 'status']);

        $pendingQuery = InBound::where('status', 'pending')->where('qty_received', '>', 0);
        $pendingInboundsCount = (clone $pendingQuery)->count();
        $totalPendingBannerQty = (int) ((clone $pendingQuery)->sum('qty_received') ?? 0);
        $pendingInbounds = $pendingQuery
            ->with(['supplierProduct:id,item_name,unit'])
            ->latest('received_date')
            ->latest('id')
            ->take(6)
            ->get(['id', 'supplier_product_id', 'qty_received', 'received_date', 'status']);

        return view('gudang_product.index', compact(
            'products',
            'otherRacksByProduct',
            'latestInboundByProduct',
            'partialInboundByProduct',
            'totalProduk',
            'totalQty',
            'totalJS',
            'topRakJS',
            'totalSJB',
            'topRakSJB',
            'totalRK',
            'topRakRK',
            'racks',
            'brands',
            'categories',
            'partialInbounds',
            'partialInboundsCount',
            'pendingInbounds',
            'pendingInboundsCount',
            'totalPendingBannerQty',
            'search',
            'gudang',
            'perPage'
        ));
    }

    /**
     * Lightweight paginated JSON endpoint for Select2 AJAX inside Manual Stock modal.
     */
    public function productOptions(Request $request)
    {
        $term = trim((string) $request->input('q', ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 30;

        $query = SupplierProduct::query()->orderBy('item_name');

        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->where('item_name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('brand', 'like', $like);
            });
        }

        $paginator = $query->paginate(
            $perPage,
            ['id', 'sku', 'item_name', 'brand', 'category', 'sub_category', 'last_purchase_price'],
            'page',
            $page
        );

        $results = $paginator->getCollection()->map(function ($sp) {
            $skuText = $sp->sku ? " (SKU: {$sp->sku})" : '';
            return [
                'id' => $sp->id,
                'text' => $sp->item_name . $skuText,
                'item_name' => $sp->item_name,
                'sku' => $sp->sku ?? '',
                'brand' => $sp->brand ?? '',
                'category' => $sp->category ?? '',
                'sub_category' => $sp->sub_category ?? '',
                'last_purchase_price' => (float) ($sp->last_purchase_price ?? 0),
            ];
        })->values();

        return response()->json([
            'results' => $results,
            'pagination' => [
                'more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * Store stock item manually (supports single or multi-rack allocations)
     */
    public function storeManual(Request $request)
    {
        $hasAllocations = $request->has('allocations') && is_array($request->allocations) && count($request->allocations) > 0;

        $rules = [
            'item_name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100',
            'price' => 'nullable|numeric|min:0',
            'brand' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sub_category' => 'nullable|string|max:255',
            'status' => 'nullable|string|in:stored,pending,damaged',
            'supplier_product_id' => 'nullable|exists:supplier_products,id',
        ];

        if ($hasAllocations) {
            $rules['allocations'] = 'required|array|min:1';
            $rules['allocations.*.rack_id'] = 'required|exists:raks,rak_kode';
            $rules['allocations.*.gudang_type'] = 'nullable|string|max:100';
            $rules['allocations.*.qty'] = 'required|integer|min:1';
        } else {
            $rules['qty'] = 'required|integer|min:1';
            $rules['gudang_type'] = 'required|string|max:100';
            $rules['rack_id'] = 'required|exists:raks,rak_kode';
        }

        $request->validate($rules);

        DB::transaction(function () use ($request, $hasAllocations) {
            // 1. Process Brand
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

            // 2. Process Category & SubCategory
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
                        $existingSub = SubCategory::create([
                            'category_id' => $existingCategory->id,
                            'name' => $subCategoryName
                        ]);
                    }
                    $subCategoryName = $existingSub->name;
                }
            }

            // 3. Process SKU & SupplierProduct
            $sku = trim($request->sku ?? '');
            if ($sku === '') {
                $sku = 'SKU-' . strtoupper(substr(md5($request->item_name), 0, 8));
            }

            if ($request->filled('supplier_product_id')) {
                $supplierProduct = SupplierProduct::find($request->supplier_product_id);
            } else {
                $supplierProduct = SupplierProduct::where('sku', $sku)->first();
            }

            if (!$supplierProduct) {
                $supplier = Supplier::first();
                if (!$supplier) {
                    $supplier = Supplier::create([
                        'name' => 'Supplier General',
                        'status' => 'active'
                    ]);
                }

                $supplierProduct = SupplierProduct::create([
                    'supplier_id' => $supplier->id,
                    'sku' => $sku,
                    'item_name' => $request->item_name,
                    'brand' => $brandName,
                    'category' => $categoryName ?: null,
                    'sub_category' => $subCategoryName ?: null,
                    'last_purchase_price' => $request->price ?? 0,
                    'unit' => 'pcs',
                    'status' => 'active'
                ]);
            } else {
                $updateData = [];
                if (!empty($brandName)) $updateData['brand'] = $brandName;
                if (!empty($categoryName)) $updateData['category'] = $categoryName;
                if (!empty($subCategoryName)) $updateData['sub_category'] = $subCategoryName;
                if (!empty($request->price)) $updateData['last_purchase_price'] = $request->price;
                if (!empty($updateData)) $supplierProduct->update($updateData);
            }

            // 4. Create or Update GudangProduct for each rack allocation
            $allocations = [];
            if ($hasAllocations) {
                $allocations = $request->allocations;
            } else {
                $allocations = [
                    [
                        'rack_id' => $request->rack_id,
                        'gudang_type' => $request->gudang_type,
                        'qty' => (int) $request->qty,
                    ]
                ];
            }

            foreach ($allocations as $alloc) {
                $rackId = $alloc['rack_id'];
                $allocQty = (int) ($alloc['qty'] ?? 0);
                if ($allocQty <= 0) continue;

                $gudangType = $alloc['gudang_type'] ?? null;
                if (!$gudangType) {
                    $rack = Rak::where('rak_kode', $rackId)->first();
                    $gudangType = strtoupper($rack->gudang ?? 'JS');
                }

                $existingProduct = GudangProduct::where('supplier_product_id', $supplierProduct->id)
                    ->where('rack_id', $rackId)
                    ->first();

                if ($existingProduct) {
                    $existingProduct->update([
                        'qty' => $existingProduct->qty + $allocQty,
                        'price' => $request->price ? floatval($request->price) : $existingProduct->price,
                        'gudang_type' => $gudangType,
                        'status' => $request->status ?: 'stored',
                    ]);
                    $targetGP = $existingProduct;
                } else {
                    $targetGP = GudangProduct::create([
                        'id' => GudangProduct::generateId($sku),
                        'supplier_product_id' => $supplierProduct->id,
                        'rack_id' => $rackId,
                        'gudang_type' => $gudangType,
                        'qty' => $allocQty,
                        'price' => $request->price ? floatval($request->price) : 0,
                        'discount' => 0,
                        'status' => $request->status ?: 'stored',
                    ]);
                }

                StockSyncService::syncGudangStock($targetGP, true, $supplierProduct->supplier_id, 'Input Manual Stok Gudang', $allocQty);
            }
        });

        return redirect()
            ->route('gudang-product.index')
            ->with('status', 'Stok barang berhasil ditambahkan ke rak dan disinkronkan.');
    }

    public function create(Request $request)
    {
        $inbounds = InBound::with(['supplier', 'supplierProduct.gudangProducts.rack', 'supplierPo'])
            ->whereIn('status', ['pending', 'partial'])
            ->latest()
            ->get();

        $racks = Rak::orderBy('rak_kode')->get();
        $selectedInbound = $request->query('inbound_id');

        return view('gudang_product.create', compact('inbounds', 'racks', 'selectedInbound'));
    }

    public function store(Request $request)
    {
        // Support multi-rack allocation array
        if ($request->has('allocations') && is_array($request->allocations) && count($request->allocations) > 0) {
            $request->validate([
                'in_bound_id' => 'required|exists:in_bounds,id',
                'allocations' => 'required|array|min:1',
                'allocations.*.rack_id' => 'required|exists:raks,rak_kode',
                'allocations.*.gudang_type' => 'nullable|string|max:100',
                'allocations.*.qty' => 'required|integer|min:1',
            ]);

            $newStatus = 'stored';
            $remaining = 0;
            DB::transaction(function () use ($request, &$newStatus, &$remaining) {
                $inBound = InBound::with(['supplierProduct', 'supplierPo'])
                    ->where('id', $request->in_bound_id)
                    ->whereIn('status', ['pending', 'partial'])
                    ->firstOrFail();

                $resolvedRef = \App\Services\StockMutationService::resolveInboundReference($inBound);
                $totalAllocated = 0;
                foreach ($request->allocations as $alloc) {
                    $qty = (int) $alloc['qty'];
                    if ($qty <= 0) continue;

                    $rackId = $alloc['rack_id'];
                    $gudangType = $alloc['gudang_type'] ?? null;
                    if (!$gudangType) {
                        $rack = Rak::where('rak_kode', $rackId)->first();
                        $gudangType = strtoupper($rack->gudang ?? 'JS');
                    }

                    $existingProduct = GudangProduct::where('supplier_product_id', $inBound->supplier_product_id)
                        ->where('rack_id', $rackId)
                        ->lockForUpdate()
                        ->first();

                    if ($existingProduct) {
                        $existingProduct->update([
                            'qty' => $existingProduct->qty + $qty,
                            'gudang_type' => $gudangType,
                            'price' => (float) $inBound->hpp > 0 ? (float) $inBound->hpp : $existingProduct->price,
                            'status' => 'stored',
                        ]);
                        $storedGp = $existingProduct;
                    } else {
                        $storedGp = GudangProduct::create([
                            'id' => GudangProduct::generateId($inBound->supplierProduct->sku ?? null),
                            'supplier_product_id' => $inBound->supplier_product_id,
                            'rack_id' => $rackId,
                            'gudang_type' => $gudangType,
                            'qty' => $qty,
                            'price' => $inBound->hpp ?: ($inBound->supplierProduct?->last_purchase_price ?: 0),
                            'status' => 'stored',
                        ]);
                    }

                    try {
                        \App\Services\StockMutationService::recordMutation([
                            'supplier_product_id' => $inBound->supplier_product_id,
                            'gudang_product_id'   => $storedGp->id,
                            'rack_id'             => $rackId,
                            'gudang_type'         => $gudangType,
                            'transaction_date'    => $inBound->received_date ? date('Y-m-d H:i:s', strtotime($inBound->received_date)) : now(),
                            'mutation_type'       => 'inbound',
                            'reference_type'      => 'inbound',
                            'reference_id'        => $inBound->id,
                            'reference_number'    => $resolvedRef,
                            'qty_in'              => $qty,
                            'qty_out'             => 0,
                            'unit_cost'           => (float) $inBound->hpp > 0 ? (float) $inBound->hpp : (float) $storedGp->price,
                            'notes'               => 'Alokasi Barang Masuk ke Rak ' . $rackId,
                        ]);
                    } catch (\Throwable $e) {
                        Log::error('GudangProductController::store (multi-rack) StockMutation failed: ' . $e->getMessage());
                    }

                    $totalAllocated += $qty;
                }

                $newAllocated = (int)$inBound->qty_allocated + $totalAllocated;
                $newStatus = ($newAllocated >= (int)$inBound->qty_received) ? 'stored' : 'partial';
                $remaining = max(0, (int)$inBound->qty_received - $newAllocated);

                $inBound->update([
                    'qty_allocated' => $newAllocated,
                    'status' => $newStatus,
                ]);

                if ($inBound->supplierProduct) {
                    StockSyncService::syncProductCatalog($inBound->supplierProduct);
                }
            });

            $msg = $newStatus === 'partial' 
                ? "Sebagian barang berhasil dialokasikan ke rak. Sisa {$remaining} pcs masih harus dialokasikan ke rak (Status: Partial)."
                : 'Barang berhasil disimpan ke rak-rak penyimpanan dan stok disinkronkan.';

            return redirect()
                ->route('gudang-product.index')
                ->with('success', $msg);
        }

        // Backward compatibility for single rack submission
        $request->validate([
            'in_bound_id' => 'required|exists:in_bounds,id',
            'rack_id' => 'required|exists:raks,rak_kode',
            'gudang_type' => 'nullable|string|max:100',
            'qty' => 'nullable|integer|min:1',
        ]);

        $newStatus = 'stored';
        $remaining = 0;
        DB::transaction(function () use ($request, &$newStatus, &$remaining) {
            $inBound = InBound::with(['supplierProduct', 'supplierPo'])->where('id', $request->in_bound_id)
                ->whereIn('status', ['pending', 'partial'])
                ->firstOrFail();

            $qtyToStore = $request->filled('qty') ? (int)$request->qty : max(1, (int)$inBound->qty_received - (int)$inBound->qty_allocated);

            $existingProduct = GudangProduct::where('supplier_product_id', $inBound->supplier_product_id)
                ->where('rack_id', $request->rack_id)
                ->lockForUpdate()
                ->first();

            $gudangType = $request->gudang_type;
            if (!$gudangType) {
                $rack = Rak::where('rak_kode', $request->rack_id)->first();
                $gudangType = strtoupper($rack->gudang ?? 'JS');
            }

            if ($existingProduct) {
                $existingProduct->update([
                    'qty' => $existingProduct->qty + $qtyToStore,
                    'gudang_type' => $gudangType,
                    'price' => (float) $inBound->hpp > 0 ? (float) $inBound->hpp : $existingProduct->price,
                    'status' => 'stored',
                ]);
                $storedGp = $existingProduct;
            } else {    
                $storedGp = GudangProduct::create([
                    'id' => GudangProduct::generateId($inBound->supplierProduct->sku ?? null),
                    'supplier_product_id' => $inBound->supplier_product_id,
                    'rack_id' => $request->rack_id,
                    'gudang_type' => $gudangType,
                    'qty' => $qtyToStore,
                    'price' => $inBound->hpp ?: ($inBound->supplierProduct?->last_purchase_price ?: 0),
                    'status' => 'stored',
                ]);
            }

            if ($qtyToStore > 0) {
                try {
                    \App\Services\StockMutationService::recordMutation([
                        'supplier_product_id' => $inBound->supplier_product_id,
                        'gudang_product_id'   => $storedGp->id,
                        'rack_id'             => $request->rack_id,
                        'gudang_type'         => $gudangType,
                        'transaction_date'    => $inBound->received_date ? date('Y-m-d H:i:s', strtotime($inBound->received_date)) : now(),
                        'mutation_type'       => 'inbound',
                        'reference_type'      => 'inbound',
                        'reference_id'        => $inBound->id,
                        'reference_number'    => \App\Services\StockMutationService::resolveInboundReference($inBound),
                        'qty_in'              => $qtyToStore,
                        'qty_out'             => 0,
                        'unit_cost'           => (float) $inBound->hpp > 0 ? (float) $inBound->hpp : (float) $storedGp->price,
                        'notes'               => 'Alokasi Barang Masuk ke Rak ' . $request->rack_id,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('GudangProductController::store (single-rack) StockMutation failed: ' . $e->getMessage());
                }
            }

            $newAllocated = (int)$inBound->qty_allocated + $qtyToStore;
            $newStatus = ($newAllocated >= (int)$inBound->qty_received) ? 'stored' : 'partial';
            $remaining = max(0, (int)$inBound->qty_received - $newAllocated);

            $inBound->update([
                'qty_allocated' => $newAllocated,
                'status' => $newStatus,
            ]);

            if ($inBound->supplierProduct) {
                StockSyncService::syncProductCatalog($inBound->supplierProduct);
            }
        });

        $msg = $newStatus === 'partial' 
            ? "Sebagian barang berhasil dialokasikan ke rak. Sisa {$remaining} pcs masih harus dialokasikan ke rak (Status: Partial)."
            : 'Barang berhasil disimpan ke rak dan stok disinkronkan.';

        return redirect()
            ->route('gudang-product.index')
            ->with('success', $msg);
    }

    /**
     * Split or transfer stock from one rack to another for the same product
     */
    public function splitRack(Request $request)
    {
        $request->validate([
            'source_id' => 'required|exists:gudang_products,id',
            'target_rack_id' => 'required|exists:raks,rak_kode',
            'target_gudang_type' => 'nullable|string|max:100',
            'qty' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request) {
            $sourceProduct = GudangProduct::with('supplierProduct')->findOrFail($request->source_id);

            if ($request->qty > $sourceProduct->qty) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'qty' => 'Jumlah kuantitas yang dipindahkan (' . $request->qty . ') melebihi stok yang ada di rak asal (' . $sourceProduct->qty . ').'
                ]);
            }

            if ($sourceProduct->rack_id === $request->target_rack_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'target_rack_id' => 'Rak tujuan tidak boleh sama dengan rak asal.'
                ]);
            }

            $targetGudangType = strtoupper(trim((string) ($request->target_gudang_type ?? '')));
            if ($targetGudangType === '') {
                $targetRack = Rak::where('rak_kode', $request->target_rack_id)->first();
                $targetGudangType = strtoupper($targetRack->gudang ?? $sourceProduct->gudang_type ?? 'JS');
            }

            // 1. Check if product already exists on target rack
            $targetProduct = GudangProduct::where('supplier_product_id', $sourceProduct->supplier_product_id)
                ->where('rack_id', $request->target_rack_id)
                ->lockForUpdate()
                ->first();

            if ($targetProduct) {
                $targetProduct->update([
                    'qty' => $targetProduct->qty + (int)$request->qty,
                    'gudang_type' => $targetGudangType,
                ]);
            } else {
                $sku = $sourceProduct->supplierProduct->sku ?? null;
                $targetProduct = GudangProduct::create([
                    'id' => GudangProduct::generateId($sku),
                    'supplier_product_id' => $sourceProduct->supplier_product_id,
                    'rack_id' => $request->target_rack_id,
                    'gudang_type' => $targetGudangType,
                    'qty' => (int)$request->qty,
                    'price' => $sourceProduct->price,
                    'discount' => $sourceProduct->discount,
                    'status' => $sourceProduct->status,
                ]);
            }

            // 2. Reduce source product qty
            $remainingSourceQty = $sourceProduct->qty - (int)$request->qty;
            $sourceProduct->update([
                'qty' => $remainingSourceQty,
            ]);

            try {
                // Record transfer out from source rack
                \App\Services\StockMutationService::recordMutation([
                    'supplier_product_id' => $sourceProduct->supplier_product_id,
                    'gudang_product_id'   => $sourceProduct->id,
                    'rack_id'             => $sourceProduct->rack_id,
                    'gudang_type'         => $sourceProduct->gudang_type,
                    'transaction_date'    => now(),
                    'mutation_type'       => 'transfer',
                    'reference_type'      => 'transfer',
                    'reference_number'    => 'TRF-' . $sourceProduct->rack_id . '-TO-' . $request->target_rack_id,
                    'qty_in'              => 0,
                    'qty_out'             => (int)$request->qty,
                    'unit_cost'           => (float)$sourceProduct->price,
                    'notes'               => 'Pindah Rak ke ' . $request->target_rack_id,
                ]);

                // Record transfer in to target rack
                \App\Services\StockMutationService::recordMutation([
                    'supplier_product_id' => $sourceProduct->supplier_product_id,
                    'gudang_product_id'   => $targetProduct ? $targetProduct->id : null,
                    'rack_id'             => $request->target_rack_id,
                    'gudang_type'         => $targetGudangType,
                    'transaction_date'    => now(),
                    'mutation_type'       => 'transfer',
                    'reference_type'      => 'transfer',
                    'reference_number'    => 'TRF-' . $sourceProduct->rack_id . '-TO-' . $request->target_rack_id,
                    'qty_in'              => (int)$request->qty,
                    'qty_out'             => 0,
                    'unit_cost'           => (float)$sourceProduct->price,
                    'notes'               => 'Pindah Rak dari ' . $sourceProduct->rack_id,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Failed to record stock mutation for rack transfer: ' . $e->getMessage());
            }

            if ($sourceProduct->supplierProduct) {
                StockSyncService::syncProductCatalog($sourceProduct->supplierProduct);
            }
        });

        return redirect()->back()->with('status', 'Stok berhasil dibagi/dipindahkan ke rak tujuan.');
    }

    public function edit(GudangProduct $gudangProduct)
    {
        $gudangProduct->load(['supplierProduct.gudangProducts.rack', 'rack']);
        $racks = Rak::orderBy('rak_kode')->get();
        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $subCategories = SubCategory::orderBy('name')->get();

        return view('gudang_product.edit', compact('gudangProduct', 'racks', 'brands', 'categories', 'subCategories'));
    }

    public function update(Request $request, GudangProduct $gudangProduct)
    {
        $request->validate([
            'rack_id' => 'required|exists:raks,rak_kode',
            'qty' => 'required|integer|min:0',
            'price' => 'required|numeric|min:0',
            'discount' => 'required|numeric|min:0',
            'brand' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sub_category' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $gudangProduct) {
            $oldQty = (int) $gudangProduct->qty;
            $newQty = (int) $request->qty;

            $rack = Rak::where('rak_kode', $request->rack_id)->first();
            $gudangType = $rack ? strtoupper($rack->gudang ?? ($gudangProduct->gudang_type ?: 'JS')) : ($gudangProduct->gudang_type ?: 'JS');

            $gudangProduct->update([
                'rack_id' => $request->rack_id,
                'gudang_type' => $gudangType,
                'qty' => $newQty,
                'price' => $request->price,
                'discount' => $request->discount,
            ]);

            if ($oldQty !== $newQty) {
                $diff = $newQty - $oldQty;
                try {
                    \App\Services\StockMutationService::recordMutation([
                        'supplier_product_id' => $gudangProduct->supplier_product_id,
                        'gudang_product_id'   => $gudangProduct->id,
                        'rack_id'             => $request->rack_id,
                        'gudang_type'         => $gudangType,
                        'transaction_date'    => now(),
                        'mutation_type'       => 'adjustment',
                        'reference_type'      => 'adjustment',
                        'reference_number'    => 'ADJ-MANUAL',
                        'qty_in'              => $diff > 0 ? $diff : 0,
                        'qty_out'             => $diff < 0 ? abs($diff) : 0,
                        'unit_cost'           => (float) $request->price,
                        'notes'               => 'Penyesuaian Manual Stok di Rak ' . $request->rack_id . ' (' . ($diff > 0 ? "+$diff" : "$diff") . ')',
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Failed to record stock mutation for manual adjustment: ' . $e->getMessage());
                }
            }

            if ($gudangProduct->supplierProduct) {
                $gudangProduct->supplierProduct->update([
                    'brand' => $request->filled('brand') ? $request->brand : null,
                    'category' => $request->filled('category') ? $request->category : null,
                    'sub_category' => $request->filled('sub_category') ? $request->sub_category : null,
                ]);
            }

            StockSyncService::syncGudangStock($gudangProduct, false);
        });

        return redirect()
            ->route('gudang-product.index')
            ->with('status', 'Penempatan barang gudang berhasil diperbarui dan disinkronkan.');
    }

    public function destroy(GudangProduct $gudangProduct)
    {
        if (OutBound::where('gudang_product_id', $gudangProduct->id)->exists()) {
            return redirect()
                ->route('gudang-product.index')
                ->with('error', 'Barang gudang tidak dapat dihapus karena memiliki riwayat pengeluaran barang (Outbound).')
                ->withErrors(['Barang gudang tidak dapat dihapus karena memiliki riwayat pengeluaran barang (Outbound).']);
        }

        try {
            DB::transaction(function () use ($gudangProduct) {
                $supplierProduct = $gudangProduct->supplierProduct;
                $oldQty = (int) $gudangProduct->qty;
                $rackId = $gudangProduct->rack_id;
                $gudangType = $gudangProduct->gudang_type;
                $unitCost = (float) ($gudangProduct->price ?: ($supplierProduct?->last_purchase_price ?? 0));
                $gpId = $gudangProduct->id;
                $spId = $gudangProduct->supplier_product_id;

                $gudangProduct->delete();

                if ($oldQty !== 0 && $spId) {
                    try {
                        \App\Services\StockMutationService::recordMutation([
                            'supplier_product_id' => $spId,
                            'gudang_product_id'   => $gpId,
                            'rack_id'             => $rackId,
                            'gudang_type'         => $gudangType,
                            'transaction_date'    => now(),
                            'mutation_type'       => 'adjustment',
                            'reference_type'      => 'gudang_delete',
                            'reference_id'        => $gpId,
                            'reference_number'    => 'DEL-RACK-' . ($rackId ?: 'GUDANG'),
                            'qty_in'              => $oldQty < 0 ? abs($oldQty) : 0,
                            'qty_out'             => $oldQty > 0 ? $oldQty : 0,
                            'unit_cost'           => $unitCost,
                            'notes'               => 'Penghapusan Stok Gudang di Rak ' . ($rackId ?: '-') . ' (' . ($oldQty > 0 ? "-{$oldQty}" : '+' . abs($oldQty)) . ')',
                        ]);
                    } catch (\Throwable $ex) {
                        Log::error('GudangProductController::destroy StockMutation failed: ' . $ex->getMessage());
                    }
                }

                if ($supplierProduct) {
                    StockSyncService::syncProductCatalog($supplierProduct);
                }
            });

            return redirect()
                ->route('gudang-product.index')
                ->with('success', 'Data barang gudang berhasil dihapus dan stok disinkronkan.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('gudang-product.index')
                ->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus barang gudang'));
        }
    }

    /**
     * Export warehouse product stock to Excel
     */
    public function export()
    {
        try {
            $products = GudangProduct::with(['supplierProduct', 'rack'])->get();

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Stok Barang');

            // Set Headers
            $headers = [
                'ID',
                'Serial Number',
                'Nama Barang',
                'Brand',
                'Qty',
                'Harga',
                'Kategori 1',
                'Kategori 2',
                'Rak Kode',
                'Lokasi',
                'Status'
            ];
            $sheet->fromArray($headers, null, 'A1');

            // Apply style to header
            $sheet->getStyle('A1:K1')->getFont()->setBold(true);

            // Populate data
            $row = 2;
            foreach ($products as $product) {
                $sheet->setCellValue('A' . $row, $product->id);
                $sheet->setCellValue('B' . $row, $product->supplierProduct->sku ?? '');
                $sheet->setCellValue('C' . $row, $product->supplierProduct->item_name ?? '');
                $sheet->setCellValue('D' . $row, $product->supplierProduct->brand ?? '');
                $sheet->setCellValue('E' . $row, $product->qty);
                $sheet->setCellValue('F' . $row, $product->price);
                $sheet->setCellValue('G' . $row, $product->supplierProduct->category ?? '');
                $sheet->setCellValue('H' . $row, $product->supplierProduct->sub_category ?? '');
                $sheet->setCellValue('I' . $row, $product->rack_id);
                $sheet->setCellValue('J' . $row, $product->rack->location ?? '');
                $sheet->setCellValue('K' . $row, $product->status);
                $row++;
            }

            // Auto-size columns
            foreach (range('A', 'K') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $filename = 'stok_barang_' . date('Ymd_His') . '.xlsx';

            return response()->streamDownload(function () use ($writer) {
                $writer->save('php://output');
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal melakukan export stok'));
        }
    }

    /**
     * Download Excel template for importing stock
     */
    public function downloadTemplate()
    {
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Template Import Stok');

            // Set Headers
            $headers = [
                'ID',
                'Serial Number',
                'Nama Barang',
                'Brand',
                'Qty',
                'Harga',
                'Kategori 1',
                'Kategori 2',
                'Rak Kode',
                'Lokasi',
                'Status'
            ];
            $sheet->fromArray($headers, null, 'A1');

            // Add dummy / example data rows
            $dummyData = [
                ['901', 'SN0011231', 'Lampu LED Hannocs 22 Watt', 'Hannocs', '50', '150000', 'Lamp', 'Bulb', 'RAK-01', 'Gudang A', 'stored'],
                ['902', 'SN0011232', 'Lampu LED Hannocs 18 Watt', 'Hannocs', '100', '250000', 'Lamp', 'Bulb', 'RAK-02', 'Gudang A', 'stored'],
            ];
            $sheet->fromArray($dummyData, null, 'A2');

            // Apply style to header
            $sheet->getStyle('A1:K1')->getFont()->setBold(true);

            // Auto-size columns
            foreach (range('A', 'K') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $filename = 'template_import_stok.xlsx';

            return response()->streamDownload(function () use ($writer) {
                $writer->save('php://output');
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal mengunduh template stok'));
        }
    }

    /**
     * Show import stock page
     */
    public function importPage()
    {
        return view('gudang_product.import');
    }

    /**
     * Import stock data from Excel or CSV
     */
    public function import(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv,txt',
        ]);

        $file = $request->file('excel_file');

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();

            if ($highestRow < 2) {
                return redirect()->back()->with('error', 'File Excel/CSV kosong atau tidak memiliki data.');
            }

            $errors = [];
            $importedCount = 0;
            $updatedCount = 0;
            $skippedCount = 0;

            // Default column mapping (Fallback to standard positions)
            $colMap = [
                'id' => 'A',
                'sku' => 'B',
                'item_name' => 'C',
                'brand' => 'D',
                'category' => 'E',
                'qty' => 'F',
                'price' => 'G',
                'sub_category' => 'I',
                'rack_id' => 'J',
                'lokasi' => 'K',
                'status' => 'L',
            ];

            // Auto-detect headers from Row 1
            $highestColumn = $sheet->getHighestColumn();
            $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

            for ($col = 1; $col <= $highestColumnIndex; $col++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                $cellVal = strtolower(trim((string)$sheet->getCell($colLetter . '1')->getValue()));

                if (in_array($cellVal, ['id', 'id gudang product', 'kode id'])) {
                    $colMap['id'] = $colLetter;
                } elseif (in_array($cellVal, ['sku', 'serial number', 'sn', 'serial_number', 'kode barang', 'kode produk'])) {
                    $colMap['sku'] = $colLetter;
                } elseif (in_array($cellVal, ['nama barang', 'nama produk', 'item name', 'nama', 'item'])) {
                    $colMap['item_name'] = $colLetter;
                } elseif (in_array($cellVal, ['brand', 'merek', 'merk'])) {
                    $colMap['brand'] = $colLetter;
                } elseif (in_array($cellVal, ['qty', 'quantity', 'jumlah', 'stok', 'jumlah stok'])) {
                    $colMap['qty'] = $colLetter;
                } elseif (in_array($cellVal, ['harga', 'price', 'harga beli', 'harga per unit'])) {
                    $colMap['price'] = $colLetter;
                } elseif (in_array($cellVal, ['kategori 1', 'kategori produk', 'kategori', 'category', 'main category'])) {
                    $colMap['category'] = $colLetter;
                } elseif (in_array($cellVal, ['kategori 2', 'sub kategori', 'sub category', 'sub-kategori', 'sub_category'])) {
                    $colMap['sub_category'] = $colLetter;
                } elseif (in_array($cellVal, ['rak kode', 'kode rak', 'rak', 'rack', 'rack id', 'rack_id'])) {
                    $colMap['rack_id'] = $colLetter;
                } elseif (in_array($cellVal, ['lokasi', 'location', 'lokasi rak'])) {
                    $colMap['lokasi'] = $colLetter;
                } elseif (in_array($cellVal, ['status', 'status stok'])) {
                    $colMap['status'] = $colLetter;
                }
            }

            // First pass: validation
            $rowsToProcess = [];
            for ($row = 2; $row <= $highestRow; $row++) {
                $id = trim((string)$sheet->getCell($colMap['id'] . $row)->getValue());
                $sku = trim((string)$sheet->getCell($colMap['sku'] . $row)->getValue());
                $itemName = trim((string)$sheet->getCell($colMap['item_name'] . $row)->getValue());
                $brandVal = trim((string)$sheet->getCell($colMap['brand'] . $row)->getValue());
                $qtyVal = $sheet->getCell($colMap['qty'] . $row)->getValue();
                $hargaVal = $sheet->getCell($colMap['price'] . $row)->getValue();
                $kategori1 = trim((string)$sheet->getCell($colMap['category'] . $row)->getValue());
                $kategori2 = trim((string)$sheet->getCell($colMap['sub_category'] . $row)->getValue());
                $rakKode = trim((string)$sheet->getCell($colMap['rack_id'] . $row)->getValue());
                $lokasiVal = trim((string)$sheet->getCell($colMap['lokasi'] . $row)->getValue());
                $status = trim((string)$sheet->getCell($colMap['status'] . $row)->getValue());

                // Skip category subheaders or completely blank rows
                if (empty($id) && empty($sku) && ($qtyVal === null || $qtyVal === '' || !is_numeric($qtyVal)) && (empty($rakKode) || $rakKode === '-') && empty($brandVal) && empty($hargaVal)) {
                    continue;
                }

                $rowErrors = [];

                if (empty($sku)) {
                    if (!empty($id)) {
                        $sku = $id;
                    } elseif (!empty($itemName)) {
                        $sku = 'SKU-' . strtoupper(substr(md5($itemName), 0, 8));
                    } else {
                        $rowErrors[] = 'SKU / Serial Number wajib diisi.';
                    }
                }

                if ($qtyVal === '' || $qtyVal === null) {
                    $qtyVal = 0;
                } else {
                    $rawStr = trim((string)$qtyVal);
                    $isNegative = str_contains($rawStr, '-');
                    $cleanQty = preg_replace('/[^0-9]/', '', $rawStr);
                    if ($cleanQty === '') {
                        $rowErrors[] = "Quantity '{$qtyVal}' harus berupa angka bulat positif.";
                    } else {
                        $qtyVal = intval($cleanQty) * ($isNegative ? -1 : 1);
                        if ($qtyVal < 0) {
                            $rowErrors[] = "Quantity '{$qtyVal}' harus berupa angka bulat positif.";
                        }
                    }
                }

                if ($hargaVal === '' || $hargaVal === null) {
                    $hargaVal = 0;
                } else {
                    $rawPriceStr = trim((string)$hargaVal);
                    $isPriceNegative = str_contains($rawPriceStr, '-');
                    $cleanPrice = preg_replace('/[^0-9]/', '', $rawPriceStr);
                    if ($cleanPrice === '') {
                        $rowErrors[] = "Harga '{$hargaVal}' harus berupa angka positif.";
                    } else {
                        $hargaVal = floatval($cleanPrice) * ($isPriceNegative ? -1 : 1);
                        if ($hargaVal < 0) {
                            $rowErrors[] = "Harga '{$hargaVal}' harus berupa angka positif.";
                        }
                    }
                }

                if (empty($rakKode) || $rakKode === '-') {
                    $rakKode = 'RAK-01';
                }

                if (!empty($rowErrors)) {
                    $errors[] = "Baris {$row}: " . implode(' ', $rowErrors);
                } else {
                    $rowsToProcess[$row] = [
                        'id' => $id ?: null,
                        'sku' => $sku,
                        'item_name' => $itemName ?: $sku,
                        'qty' => intval($qtyVal),
                        'price' => floatval($hargaVal),
                        'discount' => 0,
                        'rack_id' => $rakKode,
                        'lokasi' => $lokasiVal ?: 'Gudang',
                        'status' => $status ?: 'stored',
                        'brand' => $brandVal ?: null,
                        'category' => $kategori1 ?: null,
                        'sub_category' => $kategori2 ?: null,
                    ];
                }
            }

            if (!empty($errors)) {
                return redirect()->back()
                    ->with('error_list', $errors)
                    ->with('error', 'Import dibatalkan karena ada kesalahan data.');
            }



            // Second pass: database operations in transaction
            DB::beginTransaction();

            foreach ($rowsToProcess as $data) {
                // 1. Process brand case-insensitively
                $brandName = $data['brand'];
                if (!empty($brandName)) {
                    $existingBrand = Brand::whereRaw('LOWER(name) = ?', [strtolower($brandName)])->first();
                    if (!$existingBrand) {
                        $existingBrand = Brand::create([
                            'name' => $brandName,
                            'image' => '',
                            'alt' => ''
                        ]);
                    }
                    $brandName = $existingBrand->name; // Preserve original master casing
                }

                // 2. Process category and sub-category case-insensitively
                $categoryName = $data['category'];
                $subCategoryName = $data['sub_category'];

                if (!empty($categoryName)) {
                    $existingCategory = Category::whereRaw('LOWER(name) = ?', [strtolower($categoryName)])->first();
                    if (!$existingCategory) {
                        $existingCategory = Category::create(['name' => $categoryName]);
                    }
                    $categoryName = $existingCategory->name; // Preserve original master casing

                    if (!empty($subCategoryName)) {
                        $existingSubCategory = SubCategory::where('category_id', $existingCategory->id)
                            ->whereRaw('LOWER(name) = ?', [strtolower($subCategoryName)])
                            ->first();
                        if (!$existingSubCategory) {
                            $existingSubCategory = SubCategory::create([
                                'category_id' => $existingCategory->id,
                                'name' => $subCategoryName
                            ]);
                        }
                        $subCategoryName = $existingSubCategory->name; // Preserve original master casing
                    }
                }

                // 3. Find or auto-create the SupplierProduct record
                $sku = $data['sku'];
                $supplierProduct = SupplierProduct::where('sku', $sku)->first();
                if (!$supplierProduct) {
                    $supplier = Supplier::first();
                    if (!$supplier) {
                        $supplier = Supplier::create([
                            'name' => 'Supplier General',
                            'status' => 'active'
                        ]);
                    }

                    $supplierProduct = SupplierProduct::create([
                        'supplier_id' => $supplier->id,
                        'sku' => $sku,
                        'item_name' => $data['item_name'] ?: $sku,
                        'brand' => $brandName ?: null,
                        'category' => $categoryName ?: null,
                        'sub_category' => $subCategoryName ?: null,
                        'last_purchase_price' => $data['price'] > 0 ? $data['price'] : 0,
                        'unit' => 'pcs',
                        'status' => 'active'
                    ]);
                } else {
                    // Update metadata if provided
                    $updateData = [];
                    if (!empty($brandName)) {
                        $updateData['brand'] = $brandName;
                    }
                    if (!empty($categoryName)) {
                        $updateData['category'] = $categoryName;
                    }
                    if (!empty($subCategoryName)) {
                        $updateData['sub_category'] = $subCategoryName;
                    }
                    if ($data['price'] > 0 && (float)$supplierProduct->last_purchase_price === 0.0) {
                        $updateData['last_purchase_price'] = $data['price'];
                    }
                    if (!empty($updateData)) {
                        $supplierProduct->update($updateData);
                    }
                }

                // 4. Find or auto-create the Rak record
                $rakKode = $data['rack_id'];
                $rack = Rak::where('rak_kode', $rakKode)->first();
                if (!$rack) {
                    $rack = Rak::create([
                        'rak_kode' => $rakKode,
                        'location' => $data['lokasi'] ?: 'Gudang'
                    ]);
                }

                // 5. Query and create or update GudangProduct
                $existingProduct = null;

                // 1. Try to find by ID if provided
                if (!empty($data['id'])) {
                    $existingProduct = GudangProduct::find($data['id']);
                }

                // 2. Try to find by supplier_product_id and rack_id if not found by ID
                if (!$existingProduct) {
                    $existingProduct = GudangProduct::where('supplier_product_id', $supplierProduct->id)
                        ->where('rack_id', $rakKode)
                        ->first();
                }

                $oldQty = 0;
                $newQty = (int) $data['qty'];

                if ($existingProduct) {
                    $oldQty = (int) $existingProduct->qty;
                    $incomingStock = [
                        'qty' => $newQty,
                        'price' => $data['price'],
                        'discount' => $data['discount'],
                        'rack_id' => $rakKode,
                        'gudang_type' => strtoupper($rack->gudang ?? $existingProduct->gudang_type ?? 'JS'),
                        'status' => $data['status'],
                    ];

                    $hasChange = false;
                    foreach ($incomingStock as $key => $newVal) {
                        $oldVal = $existingProduct->$key ?? null;
                        if ((string) $oldVal !== (string) $newVal) {
                            $hasChange = true;
                            break;
                        }
                    }

                    if ($hasChange) {
                        $existingProduct->update($incomingStock);
                        $updatedCount++;
                        $targetGP = $existingProduct;
                    } else {
                        $skippedCount++;
                        $targetGP = $existingProduct;
                    }
                } else {
                    // Create new
                    $targetGP = GudangProduct::create([
                        'id' => $data['id'] ?: GudangProduct::generateId($sku),
                        'supplier_product_id' => $supplierProduct->id,
                        'rack_id' => $rakKode,
                        'gudang_type' => strtoupper($rack->gudang ?? 'JS'),
                        'qty' => $newQty,
                        'price' => $data['price'],
                        'discount' => $data['discount'],
                        'status' => $data['status']
                    ]);
                    $importedCount++;
                }

                // Record stock mutation delta on Kartu Stok so Excel import stays 100% synced
                $qtyDiff = $newQty - $oldQty;
                if ($qtyDiff !== 0) {
                    try {
                        $hasAnyMutation = \App\Models\StockMutation::where('supplier_product_id', $supplierProduct->id)->exists();
                        \App\Services\StockMutationService::recordMutation([
                            'supplier_product_id' => $supplierProduct->id,
                            'gudang_product_id'   => $targetGP->id,
                            'rack_id'             => $rakKode,
                            'gudang_type'         => $targetGP->gudang_type,
                            'transaction_date'    => now(),
                            'mutation_type'       => (!$hasAnyMutation && $qtyDiff > 0) ? 'initial_stock' : 'adjustment',
                            'reference_type'      => 'import_excel',
                            'reference_id'        => $targetGP->id,
                            'reference_number'    => (!$hasAnyMutation && $qtyDiff > 0) ? 'SALDO-AWAL' : 'IMP-EXCEL',
                            'qty_in'              => $qtyDiff > 0 ? $qtyDiff : 0,
                            'qty_out'             => $qtyDiff < 0 ? abs($qtyDiff) : 0,
                            'unit_cost'           => (float) ($data['price'] ?: $supplierProduct->last_purchase_price ?: 0),
                            'notes'               => 'Import Excel Stok Rak ' . $rakKode . ' (' . ($qtyDiff > 0 ? "+{$qtyDiff}" : "{$qtyDiff}") . ')',
                        ]);
                    } catch (\Throwable $ex) {
                        Log::warning('GudangProductController::import StockMutation failed: ' . $ex->getMessage());
                    }
                }

                // Import stok dari Excel tidak membuat log barang masuk dummy; barang masuk hanya dari tanda terima supplier
                StockSyncService::syncGudangStock($targetGP, false, $supplierProduct->supplier_id);
            }

            DB::commit();

            return redirect()->route('gudang-product.index')
                ->with('status', "Import berhasil! {$importedCount} stok baru ditambahkan, {$updatedCount} diperbarui, dan data stok telah disinkronkan.")
                ->with('success', "Import berhasil! {$importedCount} stok baru ditambahkan, {$updatedCount} diperbarui, dan data stok telah disinkronkan.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses file Excel/CSV'));
        }
    }

    /**
     * Trigger full stock synchronization from Gudang UI.
     */
    public function sync()
    {
        $report = StockSyncService::reconcileAllStock();

        return redirect()
            ->route('gudang-product.index')
            ->with('status', "Sinkronisasi berhasil! {$report['synced_count']} data produk dan stok gudang telah diselaraskan.")
            ->with('success', "Sinkronisasi berhasil! {$report['synced_count']} data produk dan stok gudang telah diselaraskan.");
    }
}