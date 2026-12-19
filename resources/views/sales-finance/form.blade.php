@extends('layouts.dashboard', [
    'title' => 'Form Input SO',
    'pageTitle' => 'Sales Order (SO)',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('sales-finance.index').'">Sales & Finance</a></li><li class="breadcrumb-item">Input SO</li>',
])

@push('styles')
<style>
    /* Custom Table Layout Dropdown for Product Selection */
    .product-select2-dropdown {
        min-width: 720px !important;
        max-width: 90vw !important;
        border-radius: 8px !important;
        box-shadow: 0 12px 35px rgba(0, 0, 0, 0.18) !important;
        border: 1px solid #cbd5e1 !important;
        overflow: hidden !important;
        z-index: 1060 !important;
    }

    .product-select2-dropdown .select2-search--dropdown {
        padding: 10px 14px;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }

    .product-select2-dropdown .select2-search__field {
        border-radius: 6px !important;
        border: 1px solid #cbd5e1 !important;
        padding: 7px 12px !important;
        font-size: 0.875rem !important;
    }

    .product-select2-dropdown .select2-results__options {
        max-height: 340px !important;
        padding: 0 !important;
    }

    .product-dropdown-header {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #f1f5f9;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        color: #475569;
        border-bottom: 2px solid #cbd5e1;
        padding: 9px 14px;
    }

    .product-opt-row {
        display: flex;
        align-items: center;
        width: 100%;
        padding: 8px 4px;
        border-bottom: 1px solid #f1f5f9;
        transition: background-color 0.15s ease-in-out;
    }

    .product-select2-dropdown .select2-results__option {
        padding: 0 10px !important;
        border-radius: 0 !important;
    }

    .product-select2-dropdown .select2-results__option[aria-selected="true"] {
        background-color: #e0f2fe !important;
    }

    .product-select2-dropdown .select2-results__option--highlighted {
        background-color: #eff6ff !important;
    }

    .product-select2-dropdown .select2-results__option--highlighted .text-dark,
    .product-select2-dropdown .select2-results__option--highlighted .text-secondary {
        color: #0f172a !important;
    }

    /* Col widths inside dropdown */
    .col-prod-name { flex: 0 0 42%; min-width: 0; }
    .col-prod-loc  { flex: 0 0 28%; min-width: 0; }
    .col-prod-stock { flex: 0 0 15%; text-align: right; }
    .col-prod-price { flex: 0 0 15%; text-align: right; }

    /* Single select rendered value */
    .select2-container--bootstrap-5 .select2-selection--single {
        min-height: 38px;
        display: flex;
        align-items: center;
    }
</style>
@endpush

@section('content')
@php
    $isOrderTaxInclusive = (bool) ($order->exists && ($order->is_tax_inclusive ?? false));
    $items = old('items', $order->exists ? $order->items->map(fn ($item) => [
        'product_code' => $item->product_code,
        'product_name' => $item->product_name,
        'rack_id' => $item->rack_id,
        'unit' => $item->unit,
        'quantity' => $item->quantity,
        'unit_price' => ($isOrderTaxInclusive && $item->inclusive_unit_price !== null) ? $item->inclusive_unit_price : $item->unit_price,
        'discount_1' => $item->discount_1 ?? 0,
        'discount_2' => $item->discount_2 ?? 0,
        'discount_3' => $item->discount_3 ?? 0,
        'discount_4' => $item->discount_4 ?? 0,
    ])->toArray() : [['product_code' => '', 'product_name' => '', 'rack_id' => '', 'unit' => 'pcs', 'quantity' => 1, 'unit_price' => 0, 'discount_1' => 0, 'discount_2' => 0, 'discount_3' => 0, 'discount_4' => 0]]);
    $formDiscountValue = old(
        'discount_amount',
        ($isOrderTaxInclusive && (float) ($order->discount_amount ?? 0) > 0)
            ? round((float) $order->discount_amount * 1.11, 2)
            : (float) ($order->discount_amount ?? 0)
    );
@endphp

<div class="row">
    <div class="col-12">
        <form method="POST" action="{{ $action }}" class="card" data-prevent-enter-submit="true">
            @csrf
            @if($method !== 'POST') @method($method) @endif
            <div class="card-header">
                <h5 class="mb-0">Form Input SO (Sales Order)</h5>
                <small class="text-muted">Data ini menjadi dasar Sales, pengecekan stok, pengumpulan invoice bulanan, Surat Jalan, dan proses SJS.</small>
            </div>
            <div class="card-body">
                <x-dashboard.form-alerts />

                <div class="row">
                    <!-- Baris Pertama -->
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Customer Terdaftar</label>
                        <select name="customer_id" class="form-select" id="customer_select">
                            <option value="" data-unpaid="0">Manual / belum terdaftar</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" 
                                        data-name="{{ $customer->nama_customer }}"
                                        data-unpaid="{{ $customer->unpaid_count ?? 0 }}"
                                        @selected(old('customer_id', $order->customer_id) === $customer->id)>
                                    {{ $customer->nama_customer }}
                                    @if(($customer->unpaid_count ?? 0) > 0)
                                        ({{ $customer->unpaid_count }} Tagihan Belum Lunas)
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Nama Customer</label>
                        <input type="text" name="customer_name" id="customer_name_input" class="form-control @error('customer_name') is-invalid @enderror" value="{{ old('customer_name', $order->customer_name) }}">
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input" type="checkbox" id="is_walk_in_toggle" name="is_walk_in" value="1" {{ old('is_walk_in') ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="is_walk_in_toggle">
                                Customer Walk-In / Cash (pelunasan dikonfirmasi Finance)
                            </label>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Nomor PI / PO Customer</label>
                        <input type="text" name="customer_po_number" class="form-control @error('customer_po_number') is-invalid @enderror" value="{{ old('customer_po_number', $order->customer_po_number) }}" placeholder="Nomor PO unik (kosongkan untuk otomatis)">
                        @error('customer_po_number')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text text-muted" style="font-size: 11px;">Nomor PO harus unik dan tidak boleh duplikat dengan transaksi lain.</div>
                    </div>

                    <!-- Baris Kedua -->
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Dibuat Oleh (Admin / Sales)</label>
                        <input type="text"
                               class="form-control bg-light fw-semibold"
                               value="{{ $order->exists ? ($order->creator?->name ?? '-') : (auth()->user()?->name ?? '-') }}"
                               readonly
                               tabindex="-1">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Tanggal PO</label>
                        <input type="date" name="po_date" class="form-control" value="{{ old('po_date', optional($order->po_date)->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Tanggal Order <span class="text-danger">*</span></label>
                        <input type="date" name="order_date" class="form-control" value="{{ old('order_date', optional($order->order_date)->format('Y-m-d') ?? now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Status Order</label>
                        @php
                            $simplifiedStatuses = [
                                'draft' => 'Draft',
                                'stock_check' => 'Stock Check',
                                'invoice' => 'Invoice',
                                'cancel' => 'Cancel',
                            ];
                            $currStatus = old('order_status', $order->order_status ?: 'draft');
                            if (in_array($currStatus, ['invoiced', 'ready_to_invoice', 'ready_invoice'])) {
                                $currStatus = 'invoice';
                            }
                            if ($currStatus === 'cancelled') {
                                $currStatus = 'cancel';
                            }
                        @endphp
                        <select name="order_status" class="form-select">
                            @foreach($simplifiedStatuses as $val => $lbl)
                                <option value="{{ $val }}" @selected($currStatus === $val)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                        @if($order->exists && in_array($order->order_status, ['invoiced', 'completed'], true) && auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                            <div class="form-text text-muted" style="font-size: 11px;">
                                Super Admin dapat mengembalikan status <strong>Invoice</strong> ke <strong>Draft</strong> (invoice &amp; stok terkait otomatis disesuaikan jika belum ada pembayaran).
                            </div>
                        @endif
                    </div>
                    @if($order->exists && $order->invoice)
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Nomor Invoice Terbentuk</label>
                        <input type="text"
                               class="form-control bg-light fw-bold font-monospace text-primary"
                               value="{{ $order->invoice->invoice_number }}"
                               readonly
                               tabindex="-1">
                        <div class="form-text text-muted" style="font-size: 11px;">
                            Mengubah bulan/tahun <strong>Tanggal Order</strong> otomatis memperbarui nomor invoice (selama belum ada pembayaran).
                        </div>
                        @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" value="1" id="regenerate_invoice_number" name="regenerate_invoice_number">
                                <label class="form-check-label small text-danger fw-semibold" for="regenerate_invoice_number">
                                    Regenerate Nomor Invoice baru (Super Admin)
                                </label>
                            </div>
                        @endif
                    </div>
                    @endif
                    <div class="col-md-3 mb-3">
                        @php
                            $salesTypes = \App\Models\WebSetting::getOptionList('sales_types', [
                                'js' => 'JS',
                                'sjb' => 'SJB',
                                'nearby_store' => 'Nearby Store (Cabang/Toko Terdekat)',
                            ]);
                            $currentSalesType = old('sales_type', $order->sales_type);
                            if ($currentSalesType && !isset($salesTypes[$currentSalesType])) {
                                $salesTypes[$currentSalesType] = strtoupper(str_replace('_', ' ', $currentSalesType));
                            }
                        @endphp
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0">Tipe Sales <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#optionManagerModal-sales_types">+ Tambah / Edit</button>
                        </div>
                        <select name="sales_type" id="sales_type_select" class="form-select @error('sales_type') is-invalid @enderror" required>
                            <option value="" disabled @selected(!$currentSalesType)>-- Pilih Tipe --</option>
                            @foreach($salesTypes as $stKey => $stLabel)
                                <option value="{{ $stKey }}" @selected($currentSalesType === $stKey)>{{ $stLabel }}</option>
                            @endforeach
                        </select>
                        <div class="form-text text-muted" style="font-size: 11px;">
                            Pilih <strong>Nearby Store</strong> jika pemenuhan/pengiriman barang bersumber dari stok cabang fisik terdekat dari lokasi pelanggan.
                        </div>
                        @php
                            $defaultNearbyTaxMode = old(
                                'nearby_tax_mode',
                                (($order->tax_amount ?? 0) > 0 || ($order->invoice?->tax_type === 'sjb_pajak')) ? 'pajak' : 'non_pajak'
                            );
                        @endphp
                        <div id="nearby_tax_mode_wrapper" class="mt-2" style="{{ $currentSalesType === 'nearby_store' ? '' : 'display: none;' }}">
                            <label for="nearby_tax_mode_select" class="form-label small fw-semibold mb-1">Status Pajak Toko Nearby <span class="text-danger">*</span></label>
                            <select name="nearby_tax_mode" id="nearby_tax_mode_select" class="form-select form-select-sm">
                                <option value="pajak" @selected($defaultNearbyTaxMode === 'pajak')>Pajak (PPN 11% — SJB Pajak)</option>
                                <option value="non_pajak" @selected($defaultNearbyTaxMode === 'non_pajak')>Non Pajak (0% — SJB Non Pajak)</option>
                            </select>
                        </div>
                        @php
                            $currentFakturNumber = old('faktur_number', $order->faktur_number ?? $order->invoice?->faktur_number ?? '');
                            $showFakturInput = in_array($currentSalesType, ['sjb', 'sjb_pajak'], true)
                                || ($currentSalesType === 'nearby_store' && $defaultNearbyTaxMode === 'pajak')
                                || !empty($currentFakturNumber);
                        @endphp
                        <div id="faktur_number_wrapper" class="mt-2" style="{{ $showFakturInput ? '' : 'display: none;' }}">
                            <label for="faktur_number_input" class="form-label small fw-semibold mb-1">No. Seri Faktur Pajak</label>
                            <input type="text"
                                   name="faktur_number"
                                   id="faktur_number_input"
                                   value="{{ $currentFakturNumber }}"
                                   class="form-control form-control-sm @error('faktur_number') is-invalid @enderror"
                                   placeholder="Contoh: 04.0026.00.48098.8182 (opsional)">
                            <div class="form-text text-muted" style="font-size: 10.5px;">Khusus SJB Pajak / PPN. Kosongkan jika ingin auto-generate saat invoice dibuat.</div>
                        </div>
                    </div>

                    <!-- Pre-Order (Indent) Configuration -->
                    <div class="col-12 mb-3">
                        <div class="card border border-primary bg-light p-3 mb-0">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="is_pre_order" id="is_pre_order_switch" value="1" @checked(old('is_pre_order', $order->is_pre_order))>
                                    <label class="form-check-label fw-bold text-primary" for="is_pre_order_switch">
                                        <i class="feather icon-clock me-1"></i> Pesanan Pre-Order / Indent
                                    </label>
                                    <div class="text-muted small">Aktifkan opsi ini jika pesanan berupa barang inden/pre-order yang membutuhkan DP dan estimasi jadwal kedatangan.</div>
                                </div>
                            </div>
                            
                            <div id="pre_order_fields" class="row mt-3 g-3" style="{{ old('is_pre_order', $order->is_pre_order) ? '' : 'display: none;' }}">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Estimasi Tanggal Tiba (ETA)</label>
                                    <input type="date" name="pre_order_eta" class="form-control form-control-sm" value="{{ old('pre_order_eta', optional($order->pre_order_eta)->format('Y-m-d')) }}">
                                    <small class="text-muted">Target kedatangan barang dari supplier / pabrik.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Target Uang Muka / DP (Rp)</label>
                                    <input type="number" step="0.01" min="0" name="dp_amount" class="form-control form-control-sm" value="{{ old('dp_amount', $order->dp_amount ?? 0) }}" placeholder="Contoh: 5000000">
                                    <small class="text-muted">Nominal DP yang harus dibayar customer.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Catatan Pre-Order / Indent</label>
                                    <input type="text" name="pre_order_notes" class="form-control form-control-sm" value="{{ old('pre_order_notes', $order->pre_order_notes) }}" placeholder="Contoh: Indent pabrik 30 hari kerja">
                                    <small class="text-muted">Ketentuan khusus pre-order atau no. kontrak.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2 mb-2">
                    <div>
                        <h6 class="mb-0">Detail Item Pesanan</h6>
                        <small class="text-muted">Barang diambil dari stok Gudang yang tersimpan di rak.</small>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-success d-inline-flex align-items-center" data-bs-toggle="modal" data-bs-target="#salesBundleModal" data-toggle="modal" data-target="#salesBundleModal" id="btn-open-sales-bundle">
                            <i class="feather icon-gift me-1"></i>
                            Pilih Promo Bundling
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="add-item">
                            <i class="material-icons-two-tone">add</i>
                            Tambah Item
                        </button>
                    </div>
                </div>

                @php
                    $discountPercentages = [0, 1, 2, 2.5, 3, 4, 5, 6, 7, 7.5, 8, 9, 10, 11, 12, 12.5, 15, 17.5, 20, 22.5, 25, 27.5, 30, 32.5, 35, 40, 45, 50, 55, 60, 65, 70, 75, 80];
                    $productOptionsById = $productOptions->keyBy('id');
                @endphp

                <div class="table-responsive">
                    <table class="table table-bordered align-middle" id="items-table" style="min-width: 1080px;">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 25%; min-width: 230px;">Nama Produk <span class="text-danger">*</span></th>
                                <th style="width: 16%; min-width: 160px;">Ambil Dari Rak</th>
                                <th style="width: 7%; min-width: 70px;" class="text-center">Unit</th>
                                <th style="width: 9%; min-width: 95px;" class="text-center">Qty <span class="text-danger">*</span></th>
                                <th style="width: 13%; min-width: 120px;">Harga Unit (Rp) <span class="text-danger">*</span></th>
                                <th style="width: 18%; min-width: 200px;">Diskon (%)</th>
                                <th style="width: 12%; min-width: 120px;">Subtotal (Rp)</th>
                                <th style="width: 4%; min-width: 40px;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $index => $item)
                                @php
                                    $selectedCode = (string) ($item['product_code'] ?? '');
                                    $selectedProduct = $selectedCode !== '' ? $productOptionsById->get($selectedCode) : null;
                                    $qty = (float) ($item['quantity'] ?? 1);
                                    $price = (float) ($item['unit_price'] ?? ($selectedProduct?->custom_price ?? $selectedProduct?->last_purchase_price ?? 0));
                                    $d1 = (float) ($item['discount_1'] ?? 0);
                                    $d2 = (float) ($item['discount_2'] ?? 0);
                                    $d3 = (float) ($item['discount_3'] ?? 0);
                                    $d4 = (float) ($item['discount_4'] ?? 0);
                                    $netPrice = $price * (1 - $d1/100) * (1 - $d2/100) * (1 - $d3/100) * (1 - $d4/100);
                                    $lineTotal = $qty * $netPrice;
                                    $itemRackId = $item['rack_id'] ?? '';
                                    $racksForSelected = $selectedProduct?->racks_list ?? [];
                                @endphp
                                <tr class="item-row">
                                    <td>
                                        <select name="items[{{ $index }}][product_code]" class="form-select product-select no-select2" required>
                                            <option value="">-- Pilih Produk --</option>
                                            @if($selectedProduct)
                                                <option value="{{ $selectedProduct->id }}"
                                                    data-name="{{ $selectedProduct->item_name }}"
                                                    data-sku="{{ $selectedProduct->sku ?? '' }}"
                                                    data-part="{{ $selectedProduct->part_number ?? '' }}"
                                                    data-unit="{{ $selectedProduct->unit ?: 'pcs' }}"
                                                    data-price="{{ (float) ($selectedProduct->custom_price ?? $selectedProduct->last_purchase_price ?? 0) }}"
                                                    data-discount="{{ (float) ($selectedProduct->discount_percent ?? 0) }}"
                                                    data-stock="{{ (float) ($selectedProduct->available_stock ?? 0) }}"
                                                    data-location="{{ $selectedProduct->warehouse_location ?? '-' }}"
                                                    selected>
                                                    {{ $selectedProduct->item_name }}{{ $selectedProduct->sku ? ' ('.$selectedProduct->sku.')' : '' }}
                                                </option>
                                            @elseif($selectedCode !== '')
                                                <option value="{{ $selectedCode }}" selected>
                                                    {{ $item['product_name'] ?? $selectedCode }}
                                                </option>
                                            @endif
                                        </select>
                                        <input type="hidden" name="items[{{ $index }}][product_name]" class="product-name-input" value="{{ $item['product_name'] ?? $selectedProduct?->item_name }}">
                                    </td>
                                    <td>
                                        @php
                                            $savedRackInList = false;
                                            foreach ($racksForSelected as $rkCheck) {
                                                if ((string) $rkCheck['rack_id'] === (string) $itemRackId) {
                                                    $savedRackInList = true;
                                                    break;
                                                }
                                            }
                                        @endphp
                                        <select name="items[{{ $index }}][rack_id]" class="form-select form-select-sm rack-select">
                                            <option value="">-- Auto / Bebas --</option>
                                            @if($itemRackId !== '' && !$savedRackInList)
                                                <option value="{{ $itemRackId }}" selected>Rak {{ $itemRackId }} (Tersimpan)</option>
                                            @endif
                                            @foreach($racksForSelected as $rk)
                                                <option value="{{ $rk['rack_id'] }}" @selected((string) $itemRackId === (string) $rk['rack_id'])>
                                                    {{ $rk['label'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="items[{{ $index }}][unit]" class="form-control unit-input text-center px-1" value="{{ $item['unit'] ?? ($selectedProduct->unit ?? 'pcs') }}" required>
                                    </td>
                                    <td>
                                        <div class="input-group input-group-sm" style="min-width: 105px;">
                                            <button type="button" class="btn btn-outline-secondary btn-qty-minus px-2">-</button>
                                            <input type="number" step="0.01" min="0.01" name="items[{{ $index }}][quantity]" class="form-control qty-input text-center px-1" value="{{ $qty }}" required>
                                            <button type="button" class="btn btn-outline-secondary btn-qty-plus px-2">+</button>
                                        </div>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="items[{{ $index }}][unit_price]" class="form-control price-input text-end" value="{{ $price }}" required>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center flex-wrap gap-1 disc-container">
                                            {{-- Diskon 1 --}}
                                            <div class="d-flex align-items-center disc-tier-1">
                                                <select name="items[{{ $index }}][discount_1]" class="form-select form-select-sm disc-select disc1-input no-select2 text-center px-1" style="min-width: 75px;">
                                                    @php $d1Found = false; @endphp
                                                    @foreach($discountPercentages as $pct)
                                                        @php
                                                            $isSel = abs($pct - $d1) < 0.001;
                                                            if ($isSel) $d1Found = true;
                                                        @endphp
                                                        <option value="{{ $pct }}" @selected($isSel)>{{ $pct }}%</option>
                                                    @endforeach
                                                    @if(!$d1Found && $d1 > 0)
                                                        <option value="{{ $d1 }}" selected>{{ $d1 }}%</option>
                                                    @endif
                                                </select>
                                            </div>

                                            {{-- Diskon 2 --}}
                                            <div class="align-items-center gap-1 disc-tier-2" style="{{ $d2 > 0 ? 'display: flex;' : 'display: none;' }}">
                                                <span class="text-muted small fw-bold">+</span>
                                                <select name="items[{{ $index }}][discount_2]" class="form-select form-select-sm disc-select disc2-input no-select2 text-center px-1" style="min-width: 75px;">
                                                    @php $d2Found = false; @endphp
                                                    @foreach($discountPercentages as $pct)
                                                        @php
                                                            $isSel = abs($pct - $d2) < 0.001;
                                                            if ($isSel) $d2Found = true;
                                                        @endphp
                                                        <option value="{{ $pct }}" @selected($isSel)>{{ $pct }}%</option>
                                                    @endforeach
                                                    @if(!$d2Found && $d2 > 0)
                                                        <option value="{{ $d2 }}" selected>{{ $d2 }}%</option>
                                                    @endif
                                                </select>
                                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="2" title="Hapus Diskon 2" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                            </div>

                                            {{-- Diskon 3 --}}
                                            <div class="align-items-center gap-1 disc-tier-3" style="{{ $d3 > 0 ? 'display: flex;' : 'display: none;' }}">
                                                <span class="text-muted small fw-bold">+</span>
                                                <select name="items[{{ $index }}][discount_3]" class="form-select form-select-sm disc-select disc3-input no-select2 text-center px-1" style="min-width: 75px;">
                                                    @php $d3Found = false; @endphp
                                                    @foreach($discountPercentages as $pct)
                                                        @php
                                                            $isSel = abs($pct - $d3) < 0.001;
                                                            if ($isSel) $d3Found = true;
                                                        @endphp
                                                        <option value="{{ $pct }}" @selected($isSel)>{{ $pct }}%</option>
                                                    @endforeach
                                                    @if(!$d3Found && $d3 > 0)
                                                        <option value="{{ $d3 }}" selected>{{ $d3 }}%</option>
                                                    @endif
                                                </select>
                                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="3" title="Hapus Diskon 3" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                            </div>

                                            {{-- Diskon 4 --}}
                                            <div class="align-items-center gap-1 disc-tier-4" style="{{ $d4 > 0 ? 'display: flex;' : 'display: none;' }}">
                                                <span class="text-muted small fw-bold">+</span>
                                                <select name="items[{{ $index }}][discount_4]" class="form-select form-select-sm disc-select disc4-input no-select2 text-center px-1" style="min-width: 75px;">
                                                    @php $d4Found = false; @endphp
                                                    @foreach($discountPercentages as $pct)
                                                        @php
                                                            $isSel = abs($pct - $d4) < 0.001;
                                                            if ($isSel) $d4Found = true;
                                                        @endphp
                                                        <option value="{{ $pct }}" @selected($isSel)>{{ $pct }}%</option>
                                                    @endforeach
                                                    @if(!$d4Found && $d4 > 0)
                                                        <option value="{{ $d4 }}" selected>{{ $d4 }}%</option>
                                                    @endif
                                                </select>
                                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="4" title="Hapus Diskon 4" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                            </div>

                                            {{-- Add Multi-Tier Discount Button --}}
                                            <button type="button" class="btn btn-xs btn-outline-secondary add-tier-disc-btn py-0 px-1 ms-1" title="Tambah Diskon Bertingkat (+D2, +D3, +D4)" style="font-size: 0.72rem; line-height: 1.6; {{ ($d2 > 0 && $d3 > 0 && $d4 > 0) ? 'display: none;' : '' }}">
                                                <i class="feather icon-plus" style="font-size: 11px;"></i> Diskon
                                            </button>
                                        </div>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control total-display text-end fw-semibold" value="{{ number_format($lineTotal, 2, ',', '.') }}" readonly>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-item p-1" title="Hapus Baris"><i class="material-icons-two-tone">delete</i></button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Order Summary --}}
                <div class="row justify-content-end mt-3">
                    <div class="col-md-5">
                        <div class="card border bg-light">
                            <div class="card-body py-3">
                                <h6 class="fw-bold mb-3">Ringkasan Pesanan</h6>
                                <div class="d-flex justify-content-between mb-2">
                                    <span id="summary-subtotal-label" class="text-muted">Sub Total</span>
                                    <span id="summary-subtotal" class="fw-semibold">Rp 0</span>
                                </div>

                                {{-- Diskon Tambahan Manual --}}
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="order_discount" class="form-label text-muted small mb-0">Diskon Tambahan (Rp)</label>
                                        <span id="summary-discount-display" class="small text-danger fw-semibold">- Rp 0</span>
                                    </div>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white">Rp</span>
                                        <input type="number" step="any" min="0" name="discount_amount" id="order_discount" class="form-control text-end" value="{{ $formDiscountValue }}" placeholder="0">
                                    </div>
                                </div>

                                {{-- PPN 11% --}}
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div class="form-check mb-0">
                                        <input type="hidden" name="apply_ppn" value="0">
                                        <input class="form-check-input" type="checkbox" id="ppn_toggle" name="apply_ppn" value="1" {{ old('apply_ppn', $order->tax_amount > 0 ? '1' : '') == '1' ? 'checked' : '' }}>
                                        <label class="form-check-label text-muted" for="ppn_toggle">PPn (11%)</label>
                                    </div>
                                    <span id="summary-ppn" class="text-muted">Rp 0</span>
                                </div>

                                {{-- Mode Harga Sudah Termasuk PPN (Include PPN 11%) --}}
                                <div id="tax_inclusive_wrapper" class="ps-4 mb-2" style="display: none;">
                                    <div class="form-check mb-0">
                                        <input type="hidden" name="is_tax_inclusive" value="0">
                                        <input class="form-check-input" type="checkbox" id="tax_inclusive_toggle" name="is_tax_inclusive" value="1" {{ old('is_tax_inclusive', $isOrderTaxInclusive ? '1' : '0') == '1' ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold text-primary" for="tax_inclusive_toggle">Harga Sudah Termasuk PPN (Include PPN)</label>
                                    </div>
                                    <div class="text-muted" style="font-size: 11px; line-height: 1.35;">
                                        Input harga bulat (mis. 40.000) — DPP &amp; PPN 11% dihitung otomatis agar Total &amp; hasil print tetap pas.
                                    </div>
                                </div>

                                {{-- Uang Muka (DP) Manual --}}
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="order_dp" class="form-label text-muted small mb-0">Uang Muka / DP (Rp)</label>
                                        <span id="summary-dp" class="small text-muted">Rp {{ number_format((float)($order->dp_amount ?? $order->dp_paid ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white">Rp</span>
                                        <input type="number" step="any" min="0" name="dp_amount" id="order_dp" class="form-control text-end" value="{{ old('dp_amount', (float)($order->dp_amount ?? $order->dp_paid ?? 0)) }}" placeholder="0">
                                    </div>
                                </div>

                                <hr class="my-2">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="fw-bold">Total</span>
                                    <span id="summary-total" class="fw-bold text-primary fs-6">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span class="fw-semibold text-danger">Sisa Tagihan</span>
                                    <span id="summary-sisa" class="fw-semibold text-danger">Rp 0</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3 mt-3">
                    <label class="form-label">Catatan</label>
                    <textarea name="notes" class="form-control" rows="3">{{ old('notes', $order->notes) }}</textarea>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a href="{{ route('sales-finance.index') }}" class="btn btn-light">Batal</a>
                <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
            </div>
        </form>
    </div>
<!-- Modal Pilih Promo Bundling Sales -->
<div class="modal fade" id="salesBundleModal" tabindex="-1" aria-labelledby="salesBundleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold text-dark" id="salesBundleModalLabel">
                    <i class="feather icon-gift text-success me-2"></i>Pilih Paket Promo Bundling
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div id="sales-bundle-loading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="text-muted small mt-2">Memuat daftar paket promo aktif...</div>
                </div>

                <div id="sales-bundle-list-container" style="display: none;">
                    <p class="text-muted small mb-3">Pilih salah satu paket bundling dan tentukan kuantitas paket yang dipesan customer. Item produk akan otomatis dimasukkan ke tabel pesanan dengan harga promo.</p>
                    <div class="list-group" id="sales-bundle-items-list">
                        <!-- Dynamic items -->
                    </div>
                </div>

                <div id="sales-bundle-empty" class="text-center py-4 text-muted" style="display: none;">
                    <i class="feather icon-info mb-2" style="font-size: 2rem;"></i>
                    <div class="fw-semibold">Tidak ada promo bundling yang aktif saat ini.</div>
                    <small>Anda dapat membuat promo baru di menu <a href="{{ route('bundle-promos.create') }}" target="_blank">Master Promo Bundling</a>.</small>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<x-option-type-manager
    group="sales_types"
    selectId="sales_type_select"
    title="Kelola Tipe Sales"
    :options="$salesTypes"
/>
@endsection

@push('scripts')
<script>
    $(function () {
        let itemIndex = {{ count($items) }};
        const productOptions = @json($productOptions);
        const productMap = {};
        const select2ProductData = productOptions.map(function (p) {
            const id = String(p.id);
            productMap[id] = p;
            const name = String(p.item_name || '');
            const sku = String(p.sku || '');
            const part = String(p.part_number || '');
            const location = String(p.warehouse_location || '-');
            const unit = p.unit || 'pcs';
            const price = parseFloat(p.custom_price ?? p.last_purchase_price ?? 0) || 0;
            const discount = parseFloat(p.discount_percent ?? 0) || 0;
            const stock = parseFloat(p.available_stock ?? 0) || 0;

            return {
                id: id,
                text: sku ? `${name} (${sku})` : name,
                name: name,
                sku: sku,
                part: part,
                unit: unit,
                price: price,
                discount: discount,
                stock: stock,
                location: location,
                searchText: `${name} ${sku} ${part} ${location}`.toLowerCase(),
            };
        });

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatNumber(value) {
            return Number(value || 0).toLocaleString('id-ID', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
        }

        function round2(value) {
            return Math.round((Number(value) || 0) * 100) / 100;
        }

        function formatCurrencyExact(value) {
            const rounded = round2(value);
            const hasDecimals = Math.abs(rounded - Math.round(rounded)) > 0.0001;
            return 'Rp ' + new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: hasDecimals ? 2 : 0,
                maximumFractionDigits: hasDecimals ? 2 : 0,
            }).format(rounded);
        }

        function calculateRowTotal($row) {
            const qty = parseFloat($row.find('.qty-input').val()) || 0;
            const price = parseFloat($row.find('.price-input').val()) || 0;

            const d1 = parseFloat($row.find('.disc1-input').val()) || 0;
            const d2 = parseFloat($row.find('.disc2-input').val()) || 0;
            const d3 = parseFloat($row.find('.disc3-input').val()) || 0;
            const d4 = parseFloat($row.find('.disc4-input').val()) || 0;

            const netUnitPrice = price * (1 - d1 / 100) * (1 - d2 / 100) * (1 - d3 / 100) * (1 - d4 / 100);
            const lineTotal = round2(qty * netUnitPrice);

            $row.find('.total-display').val(formatNumber(lineTotal));
            calculateSummary();
        }

        const dpPaid = {{ (float)($order->dp_paid ?? 0) }};

        function calculateSummary() {
            const applyPpn = $('#ppn_toggle').is(':checked');
            const isTaxInclusive = applyPpn && $('#tax_inclusive_toggle').is(':checked');
            const discount = round2(parseFloat($('#order_discount').val()) || 0);

            let subtotalDisplay = 0;
            let ppn = 0;
            let total = 0;

            if (isTaxInclusive) {
                let inclusiveSubtotal = 0;
                let subtotalDpp = 0;

                $('#items-table tbody .item-row').each(function() {
                    const $row = $(this);
                    const qty = parseFloat($row.find('.qty-input').val()) || 0;
                    const incPrice = round2(parseFloat($row.find('.price-input').val()) || 0);
                    const d1 = parseFloat($row.find('.disc1-input').val()) || 0;
                    const d2 = parseFloat($row.find('.disc2-input').val()) || 0;
                    const d3 = parseFloat($row.find('.disc3-input').val()) || 0;
                    const d4 = parseFloat($row.find('.disc4-input').val()) || 0;
                    const mult = (1 - d1 / 100) * (1 - d2 / 100) * (1 - d3 / 100) * (1 - d4 / 100);

                    inclusiveSubtotal += round2(qty * incPrice * mult);
                    const dppPrice = round2(incPrice / 1.11);
                    subtotalDpp += round2(qty * dppPrice * mult);
                });

                inclusiveSubtotal = round2(inclusiveSubtotal);
                subtotalDpp = round2(subtotalDpp);
                total = round2(Math.max(0, inclusiveSubtotal - discount));
                const discountDpp = discount > 0 ? round2(discount / 1.11) : 0;
                let taxableBase = round2(Math.max(0, subtotalDpp - discountDpp));
                if (taxableBase > total) {
                    taxableBase = total;
                    subtotalDpp = round2(taxableBase + discountDpp);
                }
                ppn = round2(Math.max(0, total - taxableBase));
                subtotalDisplay = subtotalDpp;
                $('#summary-subtotal-label').text('Sub Total (DPP)');
            } else {
                let subtotal = 0;
                $('#items-table tbody .item-row').each(function() {
                    const val = $(this).find('.total-display').val() || '0';
                    subtotal += parseFloat(val.replace(/\./g, '').replace(',', '.')) || 0;
                });
                subtotal = round2(subtotal);
                const taxableBase = round2(Math.max(0, subtotal - discount));
                ppn = applyPpn ? round2(taxableBase * 0.11) : 0;
                total = round2(Math.max(0, taxableBase + ppn));
                subtotalDisplay = subtotal;
                $('#summary-subtotal-label').text('Sub Total');
            }

            const dpInput = round2(parseFloat($('#order_dp').val()) || 0);
            const dp = dpInput > 0 ? dpInput : dpPaid;
            const sisa = round2(Math.max(0, total - dp));

            $('#summary-subtotal').text(formatCurrencyExact(subtotalDisplay));
            $('#summary-discount-display').text('- ' + formatCurrencyExact(discount));
            $('#summary-ppn').text(applyPpn ? formatCurrencyExact(ppn) : 'Rp 0');
            $('#summary-dp').text(formatCurrencyExact(dp));
            $('#summary-total').text(formatCurrencyExact(total));
            $('#summary-sisa').text(formatCurrencyExact(sisa));
        }

        $('#order_discount, #order_dp').on('input change', calculateSummary);

        function formatProductOption(data) {
            if (data.loading) {
                return $('<span class="text-muted small py-2 d-block">Memuat produk...</span>');
            }
            if (!data.id) {
                return $('<span class="text-muted">' + escapeHtml(data.text || '-- Pilih Produk --') + '</span>');
            }

            const prod = productMap[String(data.id)];
            const $el = data.element ? $(data.element) : $();
            const name = data.name || prod?.item_name || $el.data('name') || data.text || '';
            const sku = data.sku ?? prod?.sku ?? $el.data('sku') ?? '';
            const partNumber = data.part ?? prod?.part_number ?? $el.data('part') ?? '';
            const unit = data.unit || prod?.unit || $el.data('unit') || 'pcs';
            const location = data.location || prod?.warehouse_location || $el.data('location') || '-';
            const stock = parseFloat(data.stock ?? prod?.available_stock ?? $el.data('stock') ?? 0) || 0;
            const price = parseFloat(data.price ?? prod?.custom_price ?? prod?.last_purchase_price ?? $el.data('price') ?? 0) || 0;

            const safeName = escapeHtml(name);
            const safeSku = escapeHtml(sku);
            const safePart = escapeHtml(partNumber);
            const safeUnit = escapeHtml(unit);
            const safeLocation = escapeHtml(location);

            let subMeta = [];
            if (sku) subMeta.push(`<span class="badge bg-light text-secondary border me-1"><i class="feather icon-tag me-1"></i>${safeSku}</span>`);
            if (partNumber) subMeta.push(`<span class="badge bg-light text-muted border me-1"><i class="feather icon-hash me-1"></i>${safePart}</span>`);
            const metaHtml = subMeta.length > 0 ? `<div class="mt-1">${subMeta.join('')}</div>` : '';

            const stockBadge = stock > 0
                ? `<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">${formatNumber(stock)} ${safeUnit}</span>`
                : `<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">0 ${safeUnit}</span>`;

            const priceFormatted = price > 0 ? 'Rp ' + formatNumber(price) : '<span class="text-muted">-</span>';

            return $(`
                <div class="product-opt-row">
                    <div class="col-prod-name pe-2">
                        <div class="fw-semibold text-dark text-truncate" title="${safeName}">${safeName}</div>
                        ${metaHtml}
                    </div>
                    <div class="col-prod-loc pe-2">
                        <div class="small text-truncate text-secondary" title="${safeLocation}">
                            <i class="feather icon-map-pin text-primary me-1"></i>${safeLocation}
                        </div>
                    </div>
                    <div class="col-prod-stock pe-2">
                        ${stockBadge}
                    </div>
                    <div class="col-prod-price">
                        <span class="fw-semibold text-dark small">${priceFormatted}</span>
                    </div>
                </div>
            `);
        }

        function formatProductSelection(data) {
            if (!data.id) {
                return data.text || '-- Pilih Produk --';
            }
            const prod = productMap[String(data.id)];
            const $el = data.element ? $(data.element) : $();
            const name = data.name || prod?.item_name || $el.data('name') || data.text || '';
            const sku = data.sku ?? prod?.sku ?? $el.data('sku') ?? '';
            return sku ? `${name} (${sku})` : name;
        }

        function initProductSelect($elements) {
            $elements.each(function () {
                const $el = $(this);
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.select2('destroy');
                }
                $el.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    dropdownCssClass: 'product-select2-dropdown',
                    placeholder: '-- Pilih Produk --',
                    allowClear: false,
                    templateResult: formatProductOption,
                    templateSelection: formatProductSelection,
                    ajax: {
                        delay: 60,
                        cache: false,
                        data: function (params) {
                            return {
                                q: params.term || '',
                                page: params.page || 1,
                            };
                        },
                        transport: function (params, success) {
                            const term = String((params.data && params.data.q) || '').trim().toLowerCase();
                            const page = Math.max(1, parseInt((params.data && params.data.page) || 1, 10));
                            const perPage = 50;

                            const filtered = term === ''
                                ? select2ProductData
                                : select2ProductData.filter(function (item) {
                                    return item.searchText.indexOf(term) !== -1;
                                });

                            const start = (page - 1) * perPage;
                            const end = start + perPage;

                            success({
                                results: filtered.slice(start, end),
                                pagination: {
                                    more: end < filtered.length,
                                },
                            });

                            return {
                                abort: function () {},
                            };
                        },
                        processResults: function (data) {
                            return data;
                        },
                    },
                });
            });
        }

        // Add sticky header on Select2 open
        $(document).on('select2:open', '.product-select', function() {
            const $dropdown = $('.product-select2-dropdown');
            if ($dropdown.find('.product-dropdown-header').length === 0) {
                const headerHtml = `
                    <div class="product-dropdown-header d-flex align-items-center">
                        <div class="col-prod-name pe-2">Nama Produk & SKU</div>
                        <div class="col-prod-loc pe-2">Lokasi Gudang & Rak</div>
                        <div class="col-prod-stock pe-2">Stok</div>
                        <div class="col-prod-price">Harga Satuan</div>
                    </div>
                `;
                $dropdown.find('.select2-results').prepend(headerHtml);
            }
        });

        // Initialize existing product selects
        initProductSelect($('.product-select'));

        function buildProductOptionsHtml(selectedId = '', fallbackLabel = '') {
            let options = '<option value="">-- Pilih Produk --</option>';
            const selKey = String(selectedId || '');
            if (selKey !== '') {
                const p = productMap[selKey];
                if (p) {
                    const skuText = p.sku ? ` (${escapeHtml(p.sku)})` : '';
                    const nameEsc = escapeHtml(p.item_name || '');
                    const skuEsc = escapeHtml(p.sku || '');
                    const partEsc = escapeHtml(p.part_number || '');
                    const unitEsc = escapeHtml(p.unit || 'pcs');
                    const locationEsc = escapeHtml(p.warehouse_location || '-');
                    const price = p.custom_price ?? p.last_purchase_price ?? 0;
                    const discount = p.discount_percent ?? 0;
                    options += `<option value="${escapeHtml(p.id)}" data-name="${nameEsc}" data-sku="${skuEsc}" data-part="${partEsc}" data-unit="${unitEsc}" data-price="${price}" data-discount="${discount}" data-stock="${p.available_stock || 0}" data-location="${locationEsc}" selected>${nameEsc}${skuText}</option>`;
                } else {
                    options += `<option value="${escapeHtml(selKey)}" selected>${escapeHtml(fallbackLabel || selKey)}</option>`;
                }
            }
            return options;
        }

        function buildRackOptionsHtml(productId = '', selectedRackId = '') {
            let html = '<option value="">-- Auto / Bebas --</option>';
            const prod = productId ? productMap[String(productId)] : null;
            let hasNearbyOption = false;
            if (prod && Array.isArray(prod.racks_list) && prod.racks_list.length > 0) {
                prod.racks_list.forEach(rk => {
                    if (String(rk.rack_id || '').toUpperCase().includes('NEARBY')) {
                        hasNearbyOption = true;
                    }
                    const sel = (String(selectedRackId) === String(rk.rack_id)) ? 'selected' : '';
                    html += `<option value="${escapeHtml(rk.rack_id)}" ${sel}>${escapeHtml(rk.label)}</option>`;
                });
            }
            if (!hasNearbyOption) {
                const selNearby = (String(selectedRackId || '').toUpperCase() === 'NEARBY') ? 'selected' : '';
                html += `<option value="NEARBY" ${selNearby}>Rak NEARBY (Toko / Cabang Terdekat)</option>`;
            }
            return html;
        }

        const discountPercentages = [0, 1, 2, 2.5, 3, 4, 5, 6, 7, 7.5, 8, 9, 10, 11, 12, 12.5, 15, 17.5, 20, 22.5, 25, 27.5, 30, 32.5, 35, 40, 45, 50, 55, 60, 65, 70, 75, 80];

        function buildDiscountSelectHtml(name, className, selectedVal = 0) {
            let opts = '';
            const num = parseFloat(selectedVal) || 0;
            let found = false;
            discountPercentages.forEach(pct => {
                const isSel = Math.abs(pct - num) < 0.001;
                if (isSel) found = true;
                opts += `<option value="${pct}" ${isSel ? 'selected' : ''}>${pct}%</option>`;
            });
            if (!found && num > 0) {
                opts += `<option value="${num}" selected>${num}%</option>`;
            }
            return `<select name="${name}" class="form-select form-select-sm disc-select ${className} no-select2 text-center px-1" style="min-width: 75px;">${opts}</select>`;
        }

        $('#add-item').on('click', function () {
            const optionsHtml = buildProductOptionsHtml();
            const d1Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_1]`, 'disc1-input', 0);
            const d2Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_2]`, 'disc2-input', 0);
            const d3Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_3]`, 'disc3-input', 0);
            const d4Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_4]`, 'disc4-input', 0);

            const $newRow = $(`
                <tr class="item-row">
                    <td>
                        <select name="items[${itemIndex}][product_code]" class="form-select product-select no-select2" required>
                            ${optionsHtml}
                        </select>
                        <input type="hidden" name="items[${itemIndex}][product_name]" class="product-name-input" value="">
                    </td>
                    <td>
                        <select name="items[${itemIndex}][rack_id]" class="form-select form-select-sm rack-select">
                            <option value="">-- Auto / Bebas --</option>
                        </select>
                    </td>
                    <td>
                        <input type="text" name="items[${itemIndex}][unit]" class="form-control unit-input text-center px-1" value="pcs" required>
                    </td>
                    <td>
                        <div class="input-group input-group-sm" style="min-width: 105px;">
                            <button type="button" class="btn btn-outline-secondary btn-qty-minus px-2">-</button>
                            <input type="number" step="0.01" min="0.01" name="items[${itemIndex}][quantity]" class="form-control qty-input text-center px-1" value="1" required>
                            <button type="button" class="btn btn-outline-secondary btn-qty-plus px-2">+</button>
                        </div>
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" name="items[${itemIndex}][unit_price]" class="form-control price-input text-end" value="0" required>
                    </td>
                    <td>
                        <div class="d-flex align-items-center flex-wrap gap-1 disc-container">
                            <div class="d-flex align-items-center disc-tier-1">
                                ${d1Html}
                            </div>
                            <div class="align-items-center gap-1 disc-tier-2" style="display: none;">
                                <span class="text-muted small fw-bold">+</span>
                                ${d2Html}
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="2" title="Hapus Diskon 2" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                            </div>
                            <div class="align-items-center gap-1 disc-tier-3" style="display: none;">
                                <span class="text-muted small fw-bold">+</span>
                                ${d3Html}
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="3" title="Hapus Diskon 3" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                            </div>
                            <div class="align-items-center gap-1 disc-tier-4" style="display: none;">
                                <span class="text-muted small fw-bold">+</span>
                                ${d4Html}
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="4" title="Hapus Diskon 4" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                            </div>
                            <button type="button" class="btn btn-xs btn-outline-secondary add-tier-disc-btn py-0 px-1 ms-1" title="Tambah Diskon Bertingkat (+D2, +D3, +D4)" style="font-size: 0.72rem; line-height: 1.6;">
                                <i class="feather icon-plus" style="font-size: 11px;"></i> Diskon
                            </button>
                        </div>
                    </td>
                    <td>
                        <input type="text" class="form-control total-display text-end fw-semibold" value="0,00" readonly>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger remove-item p-1" title="Hapus Baris"><i class="material-icons-two-tone">delete</i></button>
                    </td>
                </tr>
            `);
            $('#items-table tbody').append($newRow);
            initProductSelect($newRow.find('.product-select'));
            itemIndex++;
        });

        function populateProductRow($select) {
            const $row = $select.closest('tr');
            const selectedVal = $select.val();
            const $selected = $select.find('option:selected');

            if (selectedVal) {
                const prod = productMap[selectedVal];
                const name = prod?.item_name || $selected.attr('data-name') || $selected.data('name') || $selected.text().trim() || '';
                const unit = prod?.unit || $selected.attr('data-unit') || $selected.data('unit') || 'pcs';
                const price = parseFloat(prod?.custom_price ?? prod?.last_purchase_price ?? $selected.attr('data-price') ?? $selected.data('price') ?? 0);
                const disc1 = parseFloat(prod?.discount_percent ?? $selected.attr('data-discount') ?? $selected.data('discount') ?? 0);

                $row.find('.product-name-input').val(name);
                $row.find('.unit-input').val(unit);
                $row.find('.price-input').val(price);

                // Populate rack selection (selalu pastikan opsi NEARBY tersedia)
                const $rackSelect = $row.find('.rack-select');
                const currRackVal = $rackSelect.val();
                $rackSelect.html(buildRackOptionsHtml(selectedVal, currRackVal));
                
                const $disc1 = $row.find('.disc1-input');
                if (disc1 > 0 && (!$disc1.val() || parseFloat($disc1.val()) === 0)) {
                    if ($disc1.find(`option[value="${disc1}"]`).length === 0) {
                        $disc1.append(`<option value="${disc1}">${disc1}%</option>`);
                    }
                    $disc1.val(disc1);
                }
            } else {
                $row.find('.product-name-input').val('');
                $row.find('.unit-input').val('pcs');
                $row.find('.price-input').val(0);
                $row.find('.rack-select').empty().append('<option value="">-- Auto / Bebas --</option>');
            }

            calculateRowTotal($row);
        }

        $(document).on('change select2:select', '.product-select', function () {
            populateProductRow($(this));
        });

        $(document).on('change', '.disc-select', function () {
            calculateRowTotal($(this).closest('tr'));
        });

        $(document).on('input change', '.qty-input, .price-input', function () {
            calculateRowTotal($(this).closest('tr'));
        });

        $(document).on('click', '.add-tier-disc-btn', function () {
            const $row = $(this).closest('tr');
            const $tier2 = $row.find('.disc-tier-2');
            const $tier3 = $row.find('.disc-tier-3');
            const $tier4 = $row.find('.disc-tier-4');

            if ($tier2.is(':hidden')) {
                $tier2.css('display', 'flex');
            } else if ($tier3.is(':hidden')) {
                $tier3.css('display', 'flex');
            } else if ($tier4.is(':hidden')) {
                $tier4.css('display', 'flex');
                $(this).hide();
            }
        });

        $(document).on('click', '.remove-tier-disc-btn', function () {
            const $row = $(this).closest('tr');
            const tier = $(this).data('tier');
            const $wrapper = $row.find(`.disc-tier-${tier}`);
            $wrapper.find('select').val(0);
            $wrapper.hide();
            $row.find('.add-tier-disc-btn').show();
            calculateRowTotal($row);
        });

        $(document).on('click', '.remove-item', function () {
            if ($('#items-table tbody tr').length > 1) {
                $(this).closest('tr').remove();
                calculateSummary();
            }
        });

        function syncTaxInclusiveUI() {
            const isPpnChecked = $('#ppn_toggle').is(':checked');
            $('#tax_inclusive_wrapper').toggle(isPpnChecked);
            if (!isPpnChecked) {
                $('#tax_inclusive_toggle').prop('checked', false);
            }
            calculateSummary();
        }

        $('#ppn_toggle').on('change', function() {
            if ($('#sales_type_select').val() === 'nearby_store') {
                $('#nearby_tax_mode_select').val($(this).is(':checked') ? 'pajak' : 'non_pajak');
            }
            syncTaxInclusiveUI();
        });

        $('#tax_inclusive_toggle').on('change', function() {
            calculateSummary();
        });

        function syncNearbyTaxUI() {
            const isNearby = $('#sales_type_select').val() === 'nearby_store';
            $('#nearby_tax_mode_wrapper').toggle(isNearby);
            if (isNearby) {
                const mode = $('#nearby_tax_mode_select').val();
                $('#ppn_toggle').prop('checked', mode === 'pajak');
            }
            const stVal = ($('#sales_type_select').val() || '').toLowerCase();
            const showFaktur = stVal.includes('sjb') || (isNearby && $('#nearby_tax_mode_select').val() === 'pajak') || $('#ppn_toggle').is(':checked') || ($('#faktur_number_input').val() || '').trim() !== '';
            $('#faktur_number_wrapper').toggle(showFaktur);
            syncTaxInclusiveUI();
        }

        $('#sales_type_select').on('change', syncNearbyTaxUI);
        $('#ppn_toggle').on('change', syncNearbyTaxUI);
        $('#nearby_tax_mode_select').on('change', function() {
            $('#ppn_toggle').prop('checked', $(this).val() === 'pajak');
            syncNearbyTaxUI();
        });
        syncNearbyTaxUI();

        $('#is_pre_order_switch').on('change', function() {
            if ($(this).is(':checked')) {
                $('#pre_order_fields').slideDown(200);
            } else {
                $('#pre_order_fields').slideUp(200);
            }
        });

        $('#customer_select').on('change', function() {
            const $opt = $(this).find('option:selected');
            const name = $opt.data('name');

            if (name && !$('input[name="customer_name"]').val()) {
                $('input[name="customer_name"]').val(name);
            }
        });

        $('#is_walk_in_toggle').on('change', function() {
            if ($(this).is(':checked')) {
                $('#customer_select').val('').trigger('change');
                if (!$('#customer_name_input').val().trim()) {
                    $('#customer_name_input').val('CASH');
                }
            }
        });

        // Stepper buttons (+ / -)
        $(document).on('click', '.btn-qty-minus', function() {
            const $input = $(this).siblings('.qty-input');
            const currentVal = parseFloat($input.val()) || 1;
            if (currentVal > 1) {
                $input.val(currentVal - 1).trigger('change');
            }
        });

        $(document).on('click', '.btn-qty-plus', function() {
            const $input = $(this).siblings('.qty-input');
            const currentVal = parseFloat($input.val()) || 0;
            $input.val(currentVal + 1).trigger('change');
        });

        // Sales Promo Bundling Loader & Injector
        let activeSalesBundles = [];

        function loadActiveSalesBundles() {
            $('#sales-bundle-loading').show();
            $('#sales-bundle-list-container').hide();
            $('#sales-bundle-empty').hide();

            $.get('{{ route("bundle-promos.api.active") }}', function(res) {
                $('#sales-bundle-loading').hide();
                if (res.success && res.data && res.data.length > 0) {
                    activeSalesBundles = res.data;
                    renderSalesBundleList();
                    $('#sales-bundle-list-container').show();
                } else {
                    $('#sales-bundle-empty').show();
                }
            }).fail(function() {
                $('#sales-bundle-loading').hide();
                $('#sales-bundle-empty').show();
            });
        }

        function renderSalesBundleList() {
            const $list = $('#sales-bundle-items-list');
            $list.empty();

            activeSalesBundles.forEach((b, idx) => {
                let itemsListHtml = '';
                b.items.forEach(it => {
                    itemsListHtml += `<li class="small text-muted">${it.product_name} &bull; <strong>${it.qty} pcs</strong> (Rp ${new Intl.NumberFormat('id-ID').format(it.bundle_unit_price)}/pcs)</li>`;
                });

                const cardHtml = `
                    <div class="list-group-item list-group-item-action p-3 mb-2 border rounded">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div>
                                <span class="badge bg-light-primary text-primary font-monospace fw-bold me-1">${b.bundle_code}</span>
                                <strong class="fs-6 text-dark">${b.name}</strong>
                                ${b.description ? `<p class="small text-muted mb-1 mt-1">${b.description}</p>` : ''}
                                <ul class="mb-0 mt-2 ps-3">${itemsListHtml}</ul>
                            </div>
                            <div class="text-end">
                                <div class="text-muted small"><del>Rp ${new Intl.NumberFormat('id-ID').format(b.original_price)}</del></div>
                                <h5 class="text-success fw-bold mb-1">Rp ${new Intl.NumberFormat('id-ID').format(b.bundle_price)}</h5>
                                <span class="badge bg-light-danger text-danger border border-danger-subtle mb-2">Hemat ${b.savings_percentage}%</span>
                                
                                <div class="d-flex align-items-center justify-content-end gap-2 mt-2">
                                    <div class="input-group input-group-sm" style="width: 110px;">
                                        <span class="input-group-text">Paket</span>
                                        <input type="number" class="form-control text-center sales-bundle-pkg-qty" id="sales-bundle-qty-${idx}" min="1" value="1">
                                    </div>
                                    <button type="button" class="btn btn-sm btn-success btn-apply-sales-bundle" data-bundle-index="${idx}">
                                        <i class="feather icon-plus me-1"></i> Tambah
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                $list.append(cardHtml);
            });
        }

        $('#btn-open-sales-bundle').on('click', function() {
            loadActiveSalesBundles();
        });

        // Apply sales bundle items to table
        $(document).on('click', '.btn-apply-sales-bundle', function() {
            const bundleIdx = $(this).data('bundle-index');
            const bundle = activeSalesBundles[bundleIdx];
            const pkgQty = parseInt($(`#sales-bundle-qty-${bundleIdx}`).val()) || 1;

            if (!bundle || !bundle.items || bundle.items.length === 0) {
                alert('Paket promo tidak valid.');
                return;
            }

            // Check if initial row is empty (first row without selected product)
            const $firstRow = $('#items-table tbody .item-row:first');
            let isFirstRowEmpty = false;
            if ($('#items-table tbody .item-row').length === 1) {
                const pVal = $firstRow.find('.product-select').val();
                if (!pVal) {
                    isFirstRowEmpty = true;
                }
            }

            if (isFirstRowEmpty) {
                $('#items-table tbody').empty();
            }

            bundle.items.forEach(it => {
                const totalItemQty = it.qty * pkgQty;
                const optionsHtml = buildProductOptionsHtml(it.product_id, it.product_name);
                const rackOptionsHtml = buildRackOptionsHtml(it.product_id);
                const d1Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_1]`, 'disc1-input', 0);
                const d2Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_2]`, 'disc2-input', 0);
                const d3Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_3]`, 'disc3-input', 0);
                const d4Html = buildDiscountSelectHtml(`items[${itemIndex}][discount_4]`, 'disc4-input', 0);

                const $newRow = $(`
                    <tr class="item-row bg-light-success-subtle">
                        <td>
                            <select name="items[${itemIndex}][product_code]" class="form-select product-select no-select2" required>
                                ${optionsHtml}
                            </select>
                            <input type="hidden" name="items[${itemIndex}][product_name]" class="product-name-input" value="${escapeHtml(it.product_name)}">
                            <small class="text-success d-block mt-1"><i class="feather icon-gift me-1"></i>${escapeHtml(bundle.name)} (${pkgQty} paket)</small>
                        </td>
                        <td>
                            <select name="items[${itemIndex}][rack_id]" class="form-select form-select-sm rack-select">
                                ${rackOptionsHtml}
                            </select>
                        </td>
                        <td>
                            <input type="text" name="items[${itemIndex}][unit]" class="form-control unit-input text-center px-1" value="${escapeHtml(it.unit)}" required>
                        </td>
                        <td>
                            <div class="input-group input-group-sm" style="min-width: 105px;">
                                <button type="button" class="btn btn-outline-secondary btn-qty-minus px-2">-</button>
                                <input type="number" step="0.01" min="0.01" name="items[${itemIndex}][quantity]" class="form-control qty-input text-center px-1" value="${totalItemQty}" required>
                                <button type="button" class="btn btn-outline-secondary btn-qty-plus px-2">+</button>
                            </div>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="items[${itemIndex}][unit_price]" class="form-control price-input text-end" value="${it.bundle_unit_price}" required>
                        </td>
                        <td>
                            <div class="d-flex align-items-center flex-wrap gap-1 disc-container">
                                <div class="d-flex align-items-center disc-tier-1">
                                    ${d1Html}
                                </div>
                                <div class="align-items-center gap-1 disc-tier-2" style="display: none;">
                                    <span class="text-muted small fw-bold">+</span>
                                    ${d2Html}
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="2" title="Hapus Diskon 2" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                </div>
                                <div class="align-items-center gap-1 disc-tier-3" style="display: none;">
                                    <span class="text-muted small fw-bold">+</span>
                                    ${d3Html}
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="3" title="Hapus Diskon 3" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                </div>
                                <div class="align-items-center gap-1 disc-tier-4" style="display: none;">
                                    <span class="text-muted small fw-bold">+</span>
                                    ${d4Html}
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-tier-disc-btn" data-tier="4" title="Hapus Diskon 4" style="line-height: 1; text-decoration: none;"><i class="material-icons-two-tone" style="font-size: 16px;">close</i></button>
                                </div>
                                <button type="button" class="btn btn-xs btn-outline-secondary add-tier-disc-btn py-0 px-1 ms-1" title="Tambah Diskon Bertingkat (+D2, +D3, +D4)" style="font-size: 0.72rem; line-height: 1.6;">
                                    <i class="feather icon-plus" style="font-size: 11px;"></i> Diskon
                                </button>
                            </div>
                        </td>
                        <td>
                            <input type="text" class="form-control total-display text-end fw-semibold" value="0,00" readonly>
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-item p-1" title="Hapus Baris"><i class="material-icons-two-tone">delete</i></button>
                        </td>
                    </tr>
                `);

                $('#items-table tbody').append($newRow);
                $newRow.find('.product-select').val(it.product_id);
                initProductSelect($newRow.find('.product-select'));
                calculateRowTotal($newRow);
                itemIndex++;
            });

            calculateSummary();

            // Close modal
            const modalEl = document.getElementById('salesBundleModal');
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const inst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                inst.hide();
            } else {
                $('#salesBundleModal').modal('hide');
            }
        });

        // Trigger on load if customer is preselected
        if ($('#customer_select').find('option:selected').data('blocked') == 1) {
            $('#customer_select').trigger('change');
        }

        // Initialize summary on page load
        calculateSummary();
    });
</script>
@endpush
