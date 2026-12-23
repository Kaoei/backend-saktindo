@extends('layouts.dashboard', [
    'title' => 'Edit Product',
    'pageTitle' => 'Product Management',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('products.index').'">Product Management</a></li><li class="breadcrumb-item">Edit Product</li>',
])

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-10 col-lg-11">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0">Edit Product: {{ $product->product_name }}</h5>
                <a href="{{ route('products.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
            </div>
            
            <div class="card-body">
                <x-dashboard.form-alerts />

                @php
                    $catProd = $catalogProduct ?? null;
                    $defaultReturnUrl = '';
                    $ref = request()->headers->get('referer');
                    if (is_string($ref) && str_contains($ref, '/products') && !str_contains($ref, '/edit')) {
                        $refPath = parse_url($ref, PHP_URL_PATH) ?: '';
                        $refQuery = parse_url($ref, PHP_URL_QUERY) ?: '';
                        if (str_starts_with($refPath, '/products')) {
                            $defaultReturnUrl = $refPath . ($refQuery !== '' ? '?' . $refQuery : '');
                        }
                    }
                @endphp

                <form method="POST" action="{{ route('products.update', $product->id) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="stock_allocations_submitted" value="1">
                    <input type="hidden" name="_return_url" value="{{ old('_return_url', $defaultReturnUrl) }}">

                    <!-- Datalists for Master Data -->
                    <datalist id="master-variants-list">
                        @if(isset($masterVariants))
                            @foreach($masterVariants as $mVar)
                                <option value="{{ $mVar->name }}"></option>
                            @endforeach
                        @endif
                    </datalist>

                    <datalist id="master-categories-list">
                        @if(isset($categories))
                            @foreach($categories as $cat)
                                <option value="{{ $cat->name }}"></option>
                            @endforeach
                        @endif
                    </datalist>

                    <datalist id="master-brands-list">
                        @if(isset($brands))
                            @foreach($brands as $br)
                                <option value="{{ $br->name }}"></option>
                            @endforeach
                        @endif
                    </datalist>

                    <!-- Navigation Tabs -->
                    <ul class="nav nav-tabs mb-4" id="productTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="general-tab" data-toggle="tab" href="#general" role="tab" aria-controls="general" aria-selected="true">
                                <i class="material-icons-two-tone f-18 me-1 align-middle">info</i> General Info
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="variation-tab" data-toggle="tab" href="#variation" role="tab" aria-controls="variation" aria-selected="false">
                                <i class="feather icon-layers f-18 me-1 align-middle text-primary"></i> Alokasi Rak & Varian
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="shipping-tab" data-toggle="tab" href="#shipping" role="tab" aria-controls="shipping" aria-selected="false">
                                <i class="feather icon-package f-18 me-1 align-middle"></i> Package & Shipping
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="images-tab" data-toggle="tab" href="#images" role="tab" aria-controls="images" aria-selected="false">
                                <i class="feather icon-image f-18 me-1 align-middle"></i> Images
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="specifications-tab" data-toggle="tab" href="#specifications" role="tab" aria-controls="specifications" aria-selected="false">
                                <i class="feather icon-settings f-18 me-1 align-middle"></i> Custom Properties
                            </a>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content border p-4 rounded bg-white" id="productTabsContent">
                        
                        <!-- TAB 1: GENERAL INFO -->
                        <div class="tab-pane fade show active" id="general" role="tabpanel" aria-labelledby="general-tab">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold">Product Name <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <input type="text"
                                               name="product_name"
                                               id="product_name_input"
                                               class="form-control"
                                               list="gudang_products_list"
                                               placeholder="Ketik nama produk baru secara bebas atau pilih dari produk gudang..."
                                               value="{{ old('product_name', $product->product_name) }}"
                                               autocomplete="off"
                                               required>
                                        @if(isset($gudangProducts) && count($gudangProducts) > 0)
                                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-toggle="dropdown" aria-expanded="false" title="Pilih dari produk gudang">
                                                <i class="feather icon-list me-1"></i> Pilih dari Gudang
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow" style="max-height: 320px; overflow-y: auto; width: 350px;">
                                                <li><h6 class="dropdown-header">Produk Gudang Tersedia</h6></li>
                                                @foreach($gudangProducts as $gProd)
                                                    @php
                                                        $itemName = $gProd->supplierProduct?->item_name ?? $gProd->id;
                                                        $catName = $gProd->supplierProduct?->category ?? '';
                                                        $subCatName = $gProd->supplierProduct?->sub_category ?? '';
                                                        $brandName = $gProd->supplierProduct?->brand ?? '';
                                                        $skuName = $gProd->supplierProduct?->sku ?? $gProd->id;
                                                        $price = $gProd->supplierProduct?->last_purchase_price ?? $gProd->price ?? 0;
                                                    @endphp
                                                    <li>
                                                        <a class="dropdown-item quick-select-gudang-item py-2" href="javascript:void(0)"
                                                           data-item-name="{{ $itemName }}"
                                                           data-category="{{ $catName }}"
                                                           data-sub-category="{{ $subCatName }}"
                                                           data-brand="{{ $brandName }}"
                                                           data-sku="{{ $skuName }}"
                                                           data-price="{{ $price }}">
                                                            <div class="fw-semibold text-truncate">{{ $itemName }}</div>
                                                            <small class="text-muted">SKU: {{ $skuName }} {{ $brandName ? '• ' . $brandName : '' }}</small>
                                                        </a>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                    <datalist id="gudang_products_list">
                                        @if(isset($gudangProducts))
                                            @foreach($gudangProducts as $gProd)
                                                @php
                                                    $itemName = $gProd->supplierProduct?->item_name ?? $gProd->id;
                                                    $catName = $gProd->supplierProduct?->category ?? '';
                                                    $subCatName = $gProd->supplierProduct?->sub_category ?? '';
                                                    $brandName = $gProd->supplierProduct?->brand ?? '';
                                                    $skuName = $gProd->supplierProduct?->sku ?? $gProd->id;
                                                    $price = $gProd->supplierProduct?->last_purchase_price ?? $gProd->price ?? 0;
                                                @endphp
                                                <option value="{{ $itemName }}"
                                                        data-category="{{ $catName }}"
                                                        data-sub-category="{{ $subCatName }}"
                                                        data-brand="{{ $brandName }}"
                                                        data-sku="{{ $skuName }}"
                                                        data-price="{{ $price }}">
                                                    {{ $itemName }} (SKU: {{ $skuName }})
                                                </option>
                                            @endforeach
                                        @endif
                                    </datalist>
                                    <small class="text-muted">Bisa ketik nama produk baru secara bebas (tidak wajib dari daftar), atau pilih dari produk gudang untuk auto-fill kategori & brand.</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Category</label>
                                    <select name="category" id="category_select" class="form-select select2-tags" data-placeholder="-- Pilih / Ketik Kategori --">
                                        <option value="">-- Pilih / Ketik Kategori --</option>
                                        @php
                                            $currCat = old('category', $product->category);
                                            $catNames = [];
                                        @endphp
                                        @if(isset($categories))
                                            @foreach($categories as $cat)
                                                @php $catNames[] = $cat->name; @endphp
                                                <option value="{{ $cat->name }}" {{ $currCat === $cat->name ? 'selected' : '' }}>{{ $cat->name }}</option>
                                            @endforeach
                                        @endif
                                        @if($currCat && !in_array($currCat, $catNames))
                                            <option value="{{ $currCat }}" selected>{{ $currCat }}</option>
                                        @endif
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Sub Category</label>
                                    <select name="sub_category" id="sub_category_select" class="form-select select2-tags" data-placeholder="-- Pilih / Ketik Sub Kategori --">
                                        <option value="">-- Pilih / Ketik Sub Kategori --</option>
                                        @php
                                            $currSubCat = old('sub_category', $product->sub_category);
                                            $subCatNames = [];
                                        @endphp
                                        @if(isset($subCategories))
                                            @foreach($subCategories as $subCat)
                                                @php $subCatNames[] = $subCat->name; @endphp
                                                <option value="{{ $subCat->name }}" data-category="{{ $subCat->category?->name }}" {{ $currSubCat === $subCat->name ? 'selected' : '' }}>
                                                    {{ $subCat->name }} {{ $subCat->category ? '('.$subCat->category->name.')' : '' }}
                                                </option>
                                            @endforeach
                                        @endif
                                        @if($currSubCat && !in_array($currSubCat, $subCatNames))
                                            <option value="{{ $currSubCat }}" selected>{{ $currSubCat }}</option>
                                        @endif
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Brand</label>
                                    <select name="brand" id="brand_select" class="form-select select2-tags" data-placeholder="-- Pilih / Ketik Brand --">
                                        <option value="">-- Pilih / Ketik Brand --</option>
                                        @php
                                            $currBrand = old('brand', $product->brand);
                                            $brandNames = [];
                                        @endphp
                                        @if(isset($brands))
                                            @foreach($brands as $br)
                                                @php $brandNames[] = $br->name; @endphp
                                                <option value="{{ $br->name }}" {{ $currBrand === $br->name ? 'selected' : '' }}>{{ $br->name }}</option>
                                            @endforeach
                                        @endif
                                        @if($currBrand && !in_array($currBrand, $brandNames))
                                            <option value="{{ $currBrand }}" selected>{{ $currBrand }}</option>
                                        @endif
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">SKU / Kode Barang <span class="text-danger">*</span></label>
                                    <input name="sku" type="text" class="form-control" value="{{ old('sku', $product->sku) }}" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Harga Unit (Rp) <span class="text-danger">*</span></label>
                                    <input name="price" type="number" step="0.01" class="form-control" value="{{ old('price', $product->last_purchase_price) }}" min="0" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Satuan Unit</label>
                                    <input name="unit" type="text" class="form-control" value="{{ old('unit', $product->unit ?: 'pcs') }}" placeholder="pcs / box / meter">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Stok Minimum (Alert)</label>
                                    <input name="min_stock" type="number" class="form-control" value="{{ old('min_stock', $product->min_stock ?? 50) }}" min="0" placeholder="50">
                                    <small class="text-muted">Batas alert stok menipis di dashboard (isi 0 untuk menonaktifkan alert).</small>
                                </div>
                                <div class="col-md-12 mb-3">
                                    <div class="alert alert-light-primary border border-primary-subtle d-flex align-items-center justify-content-between flex-wrap gap-2 p-3 rounded">
                                        <div>
                                            <h6 class="mb-1 text-primary fw-bold"><i class="feather icon-layers me-1"></i> Penempatan Rak Penyimpanan</h6>
                                            <div class="small text-muted">
                                                Produk ini tersimpan di: 
                                                @php $allocs = $product->gudangProducts; @endphp
                                                @if($allocs->isNotEmpty())
                                                    @foreach($allocs as $a)
                                                        <span class="badge bg-primary me-1">{{ $a->rack_id }} ({{ $a->qty }} pcs - Gudang {{ strtoupper($a->rack?->gudang ?? ($a->gudang_type ?: 'JS')) }})</span>
                                                    @endforeach
                                                @else
                                                    <span class="badge bg-warning text-dark">Belum ada alokasi rak</span>
                                                @endif
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-primary shadow-sm" onclick="$('#variation-tab').tab('show');">
                                            <i class="feather icon-edit me-1"></i> Kelola / Ubah Rak di Tab Alokasi Rak
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold">Product Description</label>
                                    <textarea name="product_description" class="form-control" rows="4" placeholder="Deskripsi produk atau catatan detail...">{{ old('product_description', $product->notes ?: ($catProd?->product_description ?? '')) }}</textarea>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">TikTok Product ID</label>
                                    <input name="product_id" type="text" class="form-control" value="{{ old('product_id', $catProd?->product_id) }}" placeholder="TikTok original ID (opsional)">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">TikTok Product URL</label>
                                    <input name="tts_product_url" type="url" class="form-control" value="{{ old('tts_product_url', $catProd?->tts_product_url) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label fw-bold">Tokopedia Product URL</label>
                                    <input name="toko_product_url" type="url" class="form-control" value="{{ old('toko_product_url', $catProd?->toko_product_url) }}" placeholder="https://...">
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: RACK STOCK ALLOCATIONS & VARIATIONS -->
                        <div class="tab-pane fade" id="variation" role="tabpanel" aria-labelledby="variation-tab">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h6 class="fw-bold text-dark mb-1"><i class="feather icon-package me-1 text-primary"></i> Alokasi Stok Rak Gudang</h6>
                                    <p class="text-muted small mb-0">Kelola penempatan stok fisik produk ini di rak-rak penyimpanan gudang. Anda dapat mengubah rak, menambah alokasi rak baru, atau menyesuaikan kuantitas.</p>
                                </div>
                                <button type="button" class="btn btn-sm btn-primary shadow-sm" id="btn-add-rack-row">
                                    <i class="feather icon-plus me-1"></i> Tambah Alokasi Rak
                                </button>
                            </div>
                            
                            <div class="table-responsive mb-4">
                                <table class="table table-bordered align-middle" id="table-rack-allocations">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="min-width: 260px;">Rak Penyimpanan <span class="text-danger">*</span></th>
                                            <th style="width: 130px;">Gudang</th>
                                            <th style="width: 180px;">Jumlah Stok (Qty) <span class="text-danger">*</span></th>
                                            <th style="width: 120px;">Status</th>
                                            <th style="width: 80px;" class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="rack-allocations-tbody">
                                        @forelse($product->gudangProducts as $idx => $gp)
                                            <tr class="rack-row" data-row-idx="{{ $idx }}">
                                                <td>
                                                    <input type="hidden" name="stock_allocations[{{ $idx }}][id]" value="{{ $gp->id }}">
                                                    <select name="stock_allocations[{{ $idx }}][rack_id]" class="form-select select-rack-item" required>
                                                        <option value="">-- Pilih Rak Penyimpanan --</option>
                                                        @if(isset($racks))
                                                            @foreach($racks as $rack)
                                                                <option value="{{ $rack->rak_kode }}" 
                                                                        data-gudang="{{ strtoupper($rack->gudang ?? 'JS') }}"
                                                                        {{ (old("stock_allocations.$idx.rack_id", $gp->rack_id) == $rack->rak_kode) ? 'selected' : '' }}>
                                                                    {{ $rack->rak_kode }} - {{ $rack->location }} (Gudang {{ strtoupper($rack->gudang ?? 'JS') }})
                                                                </option>
                                                            @endforeach
                                                        @endif
                                                    </select>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info text-white fs-6 rack-gudang-badge">{{ strtoupper($gp->rack?->gudang ?? ($gp->gudang_type ?: 'JS')) }}</span>
                                                </td>
                                                <td>
                                                    <input type="number" name="stock_allocations[{{ $idx }}][qty]" class="form-control" value="{{ old("stock_allocations.$idx.qty", $gp->qty) }}" required>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success">{{ $gp->status ?: 'stored' }}</span>
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-rack-row" title="Hapus Alokasi">
                                                        <i class="feather icon-trash-2"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr class="no-rack-row">
                                                <td colspan="5" class="text-center py-4 text-muted">
                                                    <i class="feather icon-inbox d-block mb-1 fs-3"></i>
                                                    Belum ada alokasi stok rak untuk produk ini.<br>
                                                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="$('#btn-add-rack-row').click();">
                                                        <i class="feather icon-plus me-1"></i> Tambah Alokasi Rak Pertama
                                                    </button>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            @if(isset($masterVariants) && $masterVariants->count() > 0)
                                <div class="card bg-light border-0 shadow-sm mb-4">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <div class="fw-bold text-dark font-size-sm d-flex align-items-center">
                                                <i class="feather icon-layers me-2 text-primary"></i> Master Varian
                                            </div>
                                            <a href="{{ route('variants.index') }}" target="_blank" class="text-primary small text-decoration-none fw-semibold">
                                                <i class="feather icon-external-link me-1"></i> Kelola Master Varian
                                            </a>
                                        </div>
                                        <small class="text-muted"><i class="feather icon-info me-1"></i> Varian produk dapat disesuaikan pada kolom Sub Kategori / Varian produk.</small>
                                    </div>
                                </div>
                            @endif

                            <div class="row border-top pt-4">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Minimum Sales Quantity</label>
                                    <input name="minimum_order_quantity" type="number" class="form-control" value="{{ old('minimum_order_quantity', $catProd?->minimum_order_quantity ?? $product->minimum_order_qty) }}" min="1">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Support COD (Cash on Delivery)</label>
                                    <select name="cod" class="form-select">
                                        <option value="Y" {{ old('cod', $catProd?->cod) === 'Y' ? 'selected' : '' }}>Yes (Y)</option>
                                        <option value="N" {{ old('cod', $catProd?->cod) === 'N' ? 'selected' : '' }}>No (N)</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Pre-sale Handling Time (Days)</label>
                                    <input name="pre_order_time" type="number" class="form-control" value="{{ old('pre_order_time', $catProd?->pre_order_time) }}" min="0" placeholder="Optional">
                                </div>
                            </div>
                        </div>

                        <!-- TAB 3: PACKAGE & SHIPPING -->
                        <div class="tab-pane fade" id="shipping" role="tabpanel" aria-labelledby="shipping-tab">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Package Weight (grams)</label>
                                    <input name="parcel_weight" type="number" class="form-control" value="{{ old('parcel_weight', $catProd?->parcel_weight) }}" min="0">
                                    <small class="text-muted">Weight of the product including package box/wrapping.</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Package Length (cm)</label>
                                    <input name="parcel_length" type="number" class="form-control" value="{{ old('parcel_length', $catProd?->parcel_length) }}" min="0">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Package Width (cm)</label>
                                    <input name="parcel_width" type="number" class="form-control" value="{{ old('parcel_width', $catProd?->parcel_width) }}" min="0">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Package Height (cm)</label>
                                    <input name="parcel_height" type="number" class="form-control" value="{{ old('parcel_height', $catProd?->parcel_height) }}" min="0">
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold">Size Chart URL</label>
                                    <input name="size_chart" type="url" class="form-control" value="{{ old('size_chart', $catProd?->size_chart) }}" placeholder="https://...">
                                </div>
                            </div>
                        </div>

                        <!-- TAB 4: IMAGES -->
                        <div class="tab-pane fade" id="images" role="tabpanel" aria-labelledby="images-tab">
                            <p class="text-muted small">We recommend hosting images on your public storage or TikTok Media Center. Enter image URLs below.</p>
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold">Main Image URL</label>
                                    <input name="main_image" type="url" class="form-control" value="{{ old('main_image', $catProd?->main_image) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 2 URL</label>
                                    <input name="image_2" type="url" class="form-control" value="{{ old('image_2', $catProd?->image_2) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 3 URL</label>
                                    <input name="image_3" type="url" class="form-control" value="{{ old('image_3', $catProd?->image_3) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 4 URL</label>
                                    <input name="image_4" type="url" class="form-control" value="{{ old('image_4', $catProd?->image_4) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 5 URL</label>
                                    <input name="image_5" type="url" class="form-control" value="{{ old('image_5', $catProd?->image_5) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 6 URL</label>
                                    <input name="image_6" type="url" class="form-control" value="{{ old('image_6', $catProd?->image_6) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 7 URL</label>
                                    <input name="image_7" type="url" class="form-control" value="{{ old('image_7', $catProd?->image_7) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 8 URL</label>
                                    <input name="image_8" type="url" class="form-control" value="{{ old('image_8', $catProd?->image_8) }}" placeholder="https://...">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Image 9 URL</label>
                                    <input name="image_9" type="url" class="form-control" value="{{ old('image_9', $catProd?->image_9) }}" placeholder="https://...">
                                </div>
                            </div>
                        </div>

                        <!-- TAB 5: SPECIFICATIONS & PROPERTIES -->
                        <div class="tab-pane fade" id="specifications" role="tabpanel" aria-labelledby="specifications-tab">
                            <p class="text-muted small">TikTok-specific properties depending on categories. Enter dropdown values or plain parameters.</p>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Warranty Type</label>
                                    <input name="warranty_type" type="text" class="form-control" value="{{ old('warranty_type', $catProd?->warranty_type) }}" placeholder="e.g. Garansi Resmi">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">With Battery</label>
                                    <input name="with_battery" type="text" class="form-control" value="{{ old('with_battery', $catProd?->with_battery) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Battery In The Product</label>
                                    <input name="battery_in_the_product" type="text" class="form-control" value="{{ old('battery_in_the_product', $catProd?->battery_in_the_product) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">With Magnet</label>
                                    <input name="with_magnet" type="text" class="form-control" value="{{ old('with_magnet', $catProd?->with_magnet) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Plug Type</label>
                                    <input name="plug_type" type="text" class="form-control" value="{{ old('plug_type', $catProd?->plug_type) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Product Condition</label>
                                    <input name="product_condition" type="text" class="form-control" value="{{ old('product_condition', $catProd?->product_condition) }}" placeholder="e.g. Baru">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Materials</label>
                                    <input name="materials" type="text" class="form-control" value="{{ old('materials', $catProd?->materials) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Run Time</label>
                                    <input name="run_time" type="text" class="form-control" value="{{ old('run_time', $catProd?->run_time) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Robot Vacuum Features</label>
                                    <input name="robot_vacuum_features" type="text" class="form-control" value="{{ old('robot_vacuum_features', $catProd?->robot_vacuum_features) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Iron Features</label>
                                    <input name="iron_features" type="text" class="form-control" value="{{ old('iron_features', $catProd?->iron_features) }}">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Contains Dangerous Goods?</label>
                                    <input name="contains_dangerous_goods" type="text" class="form-control" value="{{ old('contains_dangerous_goods', $catProd?->contains_dangerous_goods) }}">
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold">SNI Certificate Link/HTML</label>
                                    <textarea name="sni_certificate" class="form-control" rows="3" placeholder="Certificate text or URL...">{{ old('sni_certificate', $catProd?->sni_certificate) }}</textarea>
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="mt-4 text-end">
                        <button type="submit" class="btn btn-primary px-4">Update Product</button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('.select2-tags').select2({
            theme: 'bootstrap-5',
            tags: true,
            allowClear: true,
            width: '100%'
        });

        function applyGudangData(cat, subCat, brand, sku, price) {
            if (cat && $('#category_select').length) {
                if ($('#category_select option[value="' + cat + '"]').length === 0) {
                    let newOption = new Option(cat, cat, true, true);
                    $('#category_select').append(newOption).trigger('change');
                } else {
                    $('#category_select').val(cat).trigger('change');
                }
            }

            if (subCat && $('#sub_category_select').length) {
                if ($('#sub_category_select option[value="' + subCat + '"]').length === 0) {
                    let newOption = new Option(subCat, subCat, true, true);
                    $('#sub_category_select').append(newOption).trigger('change');
                } else {
                    $('#sub_category_select').val(subCat).trigger('change');
                }
            }

            if (brand && $('#brand_select').length) {
                if ($('#brand_select option[value="' + brand + '"]').length === 0) {
                    let newOption = new Option(brand, brand, true, true);
                    $('#brand_select').append(newOption).trigger('change');
                } else {
                    $('#brand_select').val(brand).trigger('change');
                }
            }

            if (sku && $('input[name="sku"]').length && !$('input[name="sku"]').val()) {
                $('input[name="sku"]').val(sku);
            }

            if (price && $('input[name="price"]').length) {
                let currentPrice = parseFloat($('input[name="price"]').val()) || 0;
                if (currentPrice === 0) {
                    $('input[name="price"]').val(price);
                }
            }
        }

        // Quick select from dropdown menu
        $('.quick-select-gudang-item').on('click', function(e) {
            e.preventDefault();
            let itemName = $(this).data('item-name');
            let cat = $(this).data('category');
            let subCat = $(this).data('sub-category');
            let brand = $(this).data('brand');
            let sku = $(this).data('sku');
            let price = $(this).data('price');

            $('#product_name_input').val(itemName);
            applyGudangData(cat, subCat, brand, sku, price);
        });

        // Trigger on typing or choosing from datalist
        $('#product_name_input').on('input change', function() {
            let val = $(this).val().trim();
            if (!val) return;

            let matchedOption = $('#gudang_products_list option').filter(function() {
                return $(this).val() === val;
            });

            if (matchedOption.length > 0) {
                let cat = matchedOption.data('category');
                let subCat = matchedOption.data('sub-category');
                let brand = matchedOption.data('brand');
                let sku = matchedOption.data('sku');
                let price = matchedOption.data('price');
                applyGudangData(cat, subCat, brand, sku, price);
            }
        });

        if ($('#quick-master-variant-select').length) {
            $('#quick-master-variant-select').select2({
                theme: 'bootstrap-5',
                placeholder: 'Cari & pilih varian master (bisa pilih banyak)...',
                allowClear: true,
                width: '100%'
            });
        }

        // --- Rack Allocation Management ---
        let rackRowIndex = {{ $product->gudangProducts->count() + 10 }};
        const rackOptionsHtml = `@if(isset($racks))@foreach($racks as $rack)<option value="{{ $rack->rak_kode }}" data-gudang="{{ strtoupper($rack->gudang ?? 'JS') }}">{{ $rack->rak_kode }} - {{ $rack->location }} (Gudang {{ strtoupper($rack->gudang ?? 'JS') }})</option>@endforeach @endif`;

        $('#btn-add-rack-row').on('click', function() {
            $('.no-rack-row').remove();
            rackRowIndex++;
            const newRow = `
                <tr class="rack-row" data-row-idx="${rackRowIndex}">
                    <td>
                        <input type="hidden" name="stock_allocations[${rackRowIndex}][id]" value="">
                        <select name="stock_allocations[${rackRowIndex}][rack_id]" class="form-select select-rack-item" required>
                            <option value="">-- Pilih Rak Penyimpanan --</option>
                            ${rackOptionsHtml}
                        </select>
                    </td>
                    <td>
                        <span class="badge bg-info text-white fs-6 rack-gudang-badge">JS</span>
                    </td>
                    <td>
                        <input type="number" name="stock_allocations[${rackRowIndex}][qty]" class="form-control" value="0" min="0" required>
                    </td>
                    <td>
                        <span class="badge bg-success">stored</span>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-rack-row" title="Hapus Alokasi">
                            <i class="feather icon-trash-2"></i>
                        </button>
                    </td>
                </tr>
            `;
            $('#rack-allocations-tbody').append(newRow);
        });

        // Event delegation for updating gudang badge on rack change
        $(document).on('change', '.select-rack-item', function() {
            const selectedOpt = $(this).find('option:selected');
            const gudang = selectedOpt.data('gudang') || 'JS';
            $(this).closest('tr').find('.rack-gudang-badge').text(gudang);
        });

        // Event delegation for removing rack row
        $(document).on('click', '.btn-remove-rack-row', function() {
            const row = $(this).closest('tr');
            if (confirm('Apakah Anda yakin ingin menghapus alokasi rak ini?')) {
                row.remove();
                if ($('#rack-allocations-tbody tr.rack-row').length === 0) {
                    $('#rack-allocations-tbody').html(`
                        <tr class="no-rack-row">
                            <td colspan="5" class="text-center py-4 text-muted">
                                <i class="feather icon-inbox d-block mb-1 fs-3"></i>
                                Belum ada alokasi stok rak untuk produk ini.<br>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="$('#btn-add-rack-row').click();">
                                    <i class="feather icon-plus me-1"></i> Tambah Alokasi Rak Pertama
                                </button>
                            </td>
                        </tr>
                    `);
                }
            }
        });

        // Switch to the appropriate tab if any input triggers validation error
        document.querySelectorAll('form input, form select, form textarea').forEach(el => {
            el.addEventListener('invalid', function() {
                const pane = this.closest('.tab-pane');
                if (pane && !pane.classList.contains('active')) {
                    const tabTrigger = document.querySelector(`a[href="#${pane.id}"]`);
                    if (tabTrigger) {
                        if (typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                            new bootstrap.Tab(tabTrigger).show();
                        } else if ($(tabTrigger).tab) {
                            $(tabTrigger).tab('show');
                        }
                    }
                }
            });
        });
    });
</script>
@endpush
