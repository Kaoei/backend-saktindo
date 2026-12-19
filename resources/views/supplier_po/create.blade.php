@extends('layouts.dashboard', [
    'title' => 'Buat Purchase Order Supplier',
    'pageTitle' => 'Buat Purchase Order Supplier',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('supplier-po.index').'">Supplier PO</a></li><li class="breadcrumb-item">Buat</li>',
])

@push('styles')
<style>
    .qty-stepper-group {
        display: flex !important;
        flex-wrap: nowrap !important;
        align-items: stretch !important;
        min-width: 115px;
        max-width: 130px;
        margin: 0 auto;
    }
    .qty-stepper-group .btn-qty-minus {
        border-top-right-radius: 0 !important;
        border-bottom-right-radius: 0 !important;
        width: 32px !important;
        flex-shrink: 0 !important;
        font-weight: bold !important;
        padding: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .qty-stepper-group .qty-input {
        width: 52px !important;
        min-width: 45px !important;
        text-align: center !important;
        font-weight: bold !important;
        font-size: 14px !important;
        border-radius: 0 !important;
        -moz-appearance: textfield;
        padding-left: 2px !important;
        padding-right: 2px !important;
    }
    .qty-stepper-group .qty-input::-webkit-outer-spin-button,
    .qty-stepper-group .qty-input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    .qty-stepper-group .btn-qty-plus {
        border-top-left-radius: 0 !important;
        border-bottom-left-radius: 0 !important;
        width: 32px !important;
        flex-shrink: 0 !important;
        font-weight: bold !important;
        padding: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .linked-inbound-row {
        background-color: #f0f7ff !important;
    }
    .linked-inbound-row td:first-child {
        border-left: 3px solid #2563eb !important;
    }
</style>
@endpush

@section('content')
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <strong class="d-block mb-1">Gagal menyimpan Supplier PO:</strong>
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(isset($prefillItems) && $prefillItems->count() > 0 && ($prefillSource ?? null) === 'inbound')
    <div class="alert alert-primary border-0 shadow-sm mb-4" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="feather icon-package mt-1 flex-shrink-0"></i>
            <div>
                <strong>Membuat PO dari Barang Masuk Gudang (Tanpa PO)</strong><br>
                <small>{{ $prefillItems->count() }} barang masuk sudah dimuat otomatis. Saat PO disimpan, status PO otomatis menjadi <strong>Received</strong> dan stok gudang <strong>tidak ditambahkan ulang</strong> (anti stok ganda).</small>
            </div>
        </div>
    </div>
@elseif(isset($prefillItems) && $prefillItems->count() > 0)
    <div class="alert alert-info border-0 shadow-sm mb-4" role="alert">
        <div class="d-flex align-items-center">
            <i class="feather icon-info me-2 f-20"></i>
            <div>
                <strong>Data dari Dashboard Kekurangan Stok</strong><br>
                <small>{{ $prefillItems->count() }} barang sudah terisi otomatis berdasarkan data kekurangan stok. Silakan pilih Supplier, review, dan simpan PO.</small>
            </div>
        </div>
    </div>
@endif

<div id="linked-inbound-banner" class="alert alert-info border shadow-sm mb-3" style="display: none;" role="alert">
    <div class="d-flex align-items-start gap-2">
        <i class="feather icon-shield mt-1 flex-shrink-0 text-primary"></i>
        <div class="small">
            <strong>Mode Tautan Barang Masuk Gudang (Anti Stok Ganda):</strong>
            <span id="linked-inbound-count">0</span> baris item ditautkan ke Barang Masuk yang sudah ada di gudang. Saat PO disimpan, status PO otomatis menjadi <strong>Received</strong> dan stok gudang <strong>tidak akan bertambah dobel</strong>.
        </div>
    </div>
</div>

<form action="{{ route('supplier-po.store') }}" method="POST" id="po-form" class="mt-4" data-prevent-enter-submit="true">
    @csrf
    <div class="row">
        <!-- Main Form -->
        <div class="col-xl-9 col-lg-8 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <h5 class="card-title mb-0 fw-semibold text-dark">Detail Barang PO</h5>
                        <small class="text-muted">Mendukung diskon bertingkat hingga 4 level dan Paket Promo Bundling</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center fw-semibold" data-bs-toggle="modal" data-bs-target="#unlinkedInboundModal" data-toggle="modal" data-target="#unlinkedInboundModal" id="btn-open-inbound-modal">
                            <i class="feather icon-package me-1"></i>
                            Ambil dari Barang Masuk (Non-PO)
                            @if(($unlinkedInboundCount ?? 0) > 0)
                                <span class="badge bg-primary text-white ms-2">{{ $unlinkedInboundCount }}</span>
                            @endif
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success d-inline-flex align-items-center" data-bs-toggle="modal" data-bs-target="#bundleModal" data-toggle="modal" data-target="#bundleModal" id="btn-open-bundle-modal">
                            <i class="feather icon-gift me-1"></i>
                            Pilih Promo Bundling
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="items-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 200px;" class="fw-semibold">NAMA BARANG</th>
                                    <th style="width: 135px; min-width: 130px;" class="text-center fw-semibold">QTY</th>
                                    <th style="width: 130px;" class="text-center fw-semibold">HARGA UNIT</th>
                                    <th style="min-width: 260px;" class="text-center fw-semibold">DISKON BERTINGKAT (%)</th>
                                    <th style="width: 130px;" class="text-end fw-semibold">SUBTOTAL</th>
                                    <th class="text-center" style="width: 60px;">AKSI</th>
                                </tr>
                            </thead>
                            <tbody id="items-body">
                                @if(isset($prefillItems) && $prefillItems->count() > 0)
                                    @foreach($prefillItems as $idx => $prefill)
                                    @php
                                        $isLinkedInbound = !empty($prefill['inbound_id']);
                                        $inboundStatusBadge = ($prefill['inbound_status'] ?? '') === 'stored' ? 'Stored' : ucfirst((string) ($prefill['inbound_status'] ?? 'pending'));
                                    @endphp
                                    <tr class="item-row {{ $isLinkedInbound ? 'linked-inbound-row' : '' }}" @if($isLinkedInbound) data-inbound-id="{{ $prefill['inbound_id'] }}" data-inbound-orig-qty="{{ $prefill['inbound_qty_original'] ?? $prefill['qty'] }}" @endif>
                                        <td>
                                            @if($isLinkedInbound)
                                                <input type="hidden" name="items[{{ $idx }}][inbound_id]" class="inbound-id-input" value="{{ $prefill['inbound_id'] }}">
                                                <input type="hidden" name="items[{{ $idx }}][product_id]" class="linked-product-hidden" value="{{ $prefill['product_id'] }}">
                                                <select class="form-select product-select" disabled>
                                                    @foreach($products as $product)
                                                        <option value="{{ $product->id }}" data-price="{{ $product->last_purchase_price }}"
                                                            {{ $prefill['product_id'] == $product->id ? 'selected' : '' }}>
                                                            {{ $product->item_name }} ({{ $product->sku }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                                    <span class="badge bg-primary text-white font-monospace">{{ $prefill['inbound_id'] }}</span>
                                                    <span class="badge bg-light text-dark border">{{ $prefill['inbound_date'] ?? '-' }} &bull; {{ $inboundStatusBadge }}</span>
                                                    @if(!empty($prefill['inbound_pic']) && $prefill['inbound_pic'] !== '-')
                                                        <small class="text-muted">PIC: {{ $prefill['inbound_pic'] }}</small>
                                                    @endif
                                                </div>
                                                <small class="text-warning qty-diff-warning d-none mt-1">
                                                    <i class="feather icon-alert-circle me-1"></i>Qty diubah dari inbound awal ({{ $prefill['inbound_qty_original'] ?? $prefill['qty'] }}) — selisih akan disesuaikan otomatis.
                                                </small>
                                            @else
                                                <select name="items[{{ $idx }}][product_id]" class="form-select product-select" required>
                                                    <option value="">-- Pilih Barang --</option>
                                                    @foreach($products as $product)
                                                        <option value="{{ $product->id }}" data-price="{{ $product->last_purchase_price }}"
                                                            {{ $prefill['product_id'] == $product->id ? 'selected' : '' }}>
                                                            {{ $product->item_name }} ({{ $product->sku }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm qty-stepper-group">
                                                <button type="button" class="btn btn-outline-secondary btn-qty-minus">-</button>
                                                <input type="number" name="items[{{ $idx }}][qty]" class="form-control qty-input text-center" min="1" value="{{ $prefill['qty'] }}" required>
                                                <button type="button" class="btn btn-outline-secondary btn-qty-plus">+</button>
                                            </div>
                                        </td>
                                        <td>
                                            <input type="number" name="items[{{ $idx }}][price]" class="form-control price-input text-end px-1" min="0" step="0.01" value="{{ $prefill['price'] }}" required>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-1">
                                                <input type="number" name="items[{{ $idx }}][discount_1]" class="form-control form-control-sm disc1-input text-center px-1" min="0" max="100" step="0.1" value="{{ $prefill['discount_1'] ?? $prefill['discount'] ?? 0 }}" placeholder="D1 %">
                                                <span class="text-muted small">+</span>
                                                <input type="number" name="items[{{ $idx }}][discount_2]" class="form-control form-control-sm disc2-input text-center px-1" min="0" max="100" step="0.1" value="{{ $prefill['discount_2'] ?? 0 }}" placeholder="D2 %">
                                                <span class="text-muted small">+</span>
                                                <input type="number" name="items[{{ $idx }}][discount_3]" class="form-control form-control-sm disc3-input text-center px-1" min="0" max="100" step="0.1" value="{{ $prefill['discount_3'] ?? 0 }}" placeholder="D3 %">
                                                <span class="text-muted small">+</span>
                                                <input type="number" name="items[{{ $idx }}][discount_4]" class="form-control form-control-sm disc4-input text-center px-1" min="0" max="100" step="0.1" value="{{ $prefill['discount_4'] ?? 0 }}" placeholder="D4 %">
                                            </div>
                                        </td>
                                        <td class="text-end fw-bold text-success line-subtotal">
                                            Rp 0
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-danger remove-row p-1 px-2" title="Hapus Baris">
                                                <i class="feather icon-trash-2"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    @endforeach
                                @else
                                <tr class="item-row">
                                    <td>
                                        <select name="items[0][product_id]" class="form-select product-select" required>
                                            <option value="">-- Pilih Barang --</option>
                                            @foreach($products as $product)
                                                <option value="{{ $product->id }}" data-price="{{ $product->last_purchase_price }}">
                                                    {{ $product->item_name }} ({{ $product->sku }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <div class="input-group input-group-sm qty-stepper-group">
                                            <button type="button" class="btn btn-outline-secondary btn-qty-minus">-</button>
                                            <input type="number" name="items[0][qty]" class="form-control qty-input text-center" min="1" value="1" required>
                                            <button type="button" class="btn btn-outline-secondary btn-qty-plus">+</button>
                                        </div>
                                    </td>
                                    <td>
                                        <input type="number" name="items[0][price]" class="form-control price-input text-end px-1" min="0" step="0.01" value="0" required>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <input type="number" name="items[0][discount_1]" class="form-control form-control-sm disc1-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D1 %">
                                            <span class="text-muted small">+</span>
                                            <input type="number" name="items[0][discount_2]" class="form-control form-control-sm disc2-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D2 %">
                                            <span class="text-muted small">+</span>
                                            <input type="number" name="items[0][discount_3]" class="form-control form-control-sm disc3-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D3 %">
                                            <span class="text-muted small">+</span>
                                            <input type="number" name="items[0][discount_4]" class="form-control form-control-sm disc4-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D4 %">
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold text-success line-subtotal">
                                        Rp 0
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-row p-1 px-2" title="Hapus Baris">
                                            <i class="feather icon-trash-2"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top">
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="add-row">
                            <i class="feather icon-plus me-1"></i> Tambah Baris Baru
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Info Sidebar -->
        <div class="col-xl-3 col-lg-4 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom">
                    <h5 class="card-title mb-0 fw-semibold text-dark">Informasi PO</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">Supplier <span class="text-danger">*</span></label>
                        @php $selectedSupplierId = old('supplier_id', $prefillSupplierId ?? ''); @endphp
                        <select name="supplier_id" id="po-supplier-select" class="form-select" required>
                            <option value="">-- Pilih Supplier --</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" {{ (string) $selectedSupplierId === (string) $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">No. Referensi / Surat Jalan</label>
                        <input type="text" name="reference_number" id="po-reference-input" class="form-control" value="{{ old('reference_number', $prefillReferenceNumber ?? '') }}" placeholder="Contoh: REF/2026/08/012">
                    </div>

                    <div class="mb-3">
                        <label for="faktur_pajak_number" class="form-label fw-medium text-dark">No. Faktur Pajak</label>
                        <input type="text" id="faktur_pajak_number" name="faktur_pajak_number" class="form-control" value="{{ old('faktur_pajak_number') }}" maxlength="100" placeholder="Contoh: 010.000-26.00000001">
                        <small class="text-muted">Opsional — nomor seri faktur pajak masukan dari supplier</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">Tanggal PO <span class="text-danger">*</span></label>
                        <input type="date" name="order_date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">Catatan</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Tambahkan catatan khusus PO...">{{ old('notes') }}</textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">Diskon Tambahan (Nominal / Rp)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted">Rp</span>
                            <input type="number" step="any" min="0" name="additional_discount" id="additional-discount" class="form-control text-end" value="{{ old('additional_discount', 0) }}" placeholder="0">
                        </div>
                        <small class="text-muted">Potongan nominal langsung pada subtotal</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium text-dark">Pilihan Pajak <span class="text-danger">*</span></label>
                        <select name="tax_type" id="tax-type" class="form-select">
                            <option value="non_pajak" {{ old('tax_type', 'non_pajak') === 'non_pajak' ? 'selected' : '' }}>Non Pajak (Tanpa PPN)</option>
                            <option value="pajak" {{ old('tax_type') === 'pajak' ? 'selected' : '' }}>Pajak (PPN)</option>
                        </select>
                    </div>

                    <div class="mb-3" id="tax-amount-container" style="{{ old('tax_type') === 'pajak' ? '' : 'display: none;' }}">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-medium text-dark mb-0">Nominal Pajak PPN (Rp)</label>
                            <button type="button" class="btn btn-xs btn-link text-decoration-none p-0 text-primary" id="btn-calc-tax-11" style="font-size: 0.78rem;">
                                <i class="feather icon-refresh-cw me-1"></i>Otomatis 11%
                            </button>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted">Rp</span>
                            <input type="number" step="any" min="0" name="tax_amount" id="tax-amount" class="form-control text-end" value="{{ old('tax_amount', 0) }}" placeholder="0">
                        </div>
                        <small class="text-muted">Bisa di-input / diedit secara manual</small>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-muted small">Subtotal:</span>
                        <span class="fw-medium text-dark small" id="summary-subtotal">Rp 0</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-1" id="summary-discount-row" style="display: none;">
                        <span class="text-muted small">Diskon Tambahan:</span>
                        <span class="fw-medium text-danger small" id="summary-discount">- Rp 0</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2" id="summary-tax-row" style="display: none;">
                        <span class="text-muted small">Pajak (PPN):</span>
                        <span class="fw-medium text-dark small" id="summary-tax">+ Rp 0</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-3 pt-2 border-top">
                        <span class="fw-semibold text-dark">Grand Total:</span>
                        <span class="fw-bold text-success fs-5" id="grand-total">Rp 0</span>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" id="btn-submit-po" class="btn btn-primary py-2 fw-semibold">
                            <i class="feather icon-save me-1"></i> Simpan Supplier PO
                        </button>
                        <a href="{{ route('supplier-po.index') }}" class="btn btn-light py-2">
                            Batal
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Modal Pilih Promo Bundling -->
<div class="modal fade" id="bundleModal" tabindex="-1" aria-labelledby="bundleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold text-dark" id="bundleModalLabel">
                    <i class="feather icon-gift text-success me-2"></i>Pilih Paket Promo Bundling
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div id="bundle-loading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="text-muted small mt-2">Memuat daftar paket promo aktif...</div>
                </div>

                <div id="bundle-list-container" style="display: none;">
                    <p class="text-muted small mb-3">Pilih salah satu paket bundling di bawah dan tentukan jumlah paket yang ingin dipesan. Komponen produk beserta harga promo akan otomatis ditambahkan ke form PO.</p>
                    <div class="list-group" id="bundle-items-list">
                        <!-- Dynamic items -->
                    </div>
                </div>

                <div id="bundle-empty" class="text-center py-4 text-muted" style="display: none;">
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

@include('supplier_po.partials.unlinked-inbound-modal')

@endsection

@push('scripts')
<script>
    $(function() {
        let rowCount = {{ isset($prefillItems) && $prefillItems->count() > 0 ? $prefillItems->count() : 1 }};
        const products = @json($products);
        let activeBundles = [];

        function calculateLineSubtotal($row) {
            const qty = parseFloat($row.find('.qty-input').val()) || 0;
            const price = parseFloat($row.find('.price-input').val()) || 0;

            const d1 = parseFloat($row.find('.disc1-input').val()) || 0;
            const d2 = parseFloat($row.find('.disc2-input').val()) || 0;
            const d3 = parseFloat($row.find('.disc3-input').val()) || 0;
            const d4 = parseFloat($row.find('.disc4-input').val()) || 0;

            // Compounded 4-tier discount formula
            const netUnitPrice = price * (1 - d1 / 100) * (1 - d2 / 100) * (1 - d3 / 100) * (1 - d4 / 100);
            const lineSubtotal = netUnitPrice * qty;

            $row.find('.line-subtotal').text('Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(lineSubtotal)));
            return lineSubtotal;
        }

        function updateGrandTotal() {
            let itemsSubtotal = 0;
            $('.item-row').each(function() {
                itemsSubtotal += calculateLineSubtotal($(this));
            });

            const additionalDiscount = parseFloat($('#additional-discount').val()) || 0;
            const taxType = $('#tax-type').val();
            let taxAmount = parseFloat($('#tax-amount').val()) || 0;

            if (taxType === 'non_pajak') {
                taxAmount = 0;
                $('#tax-amount-container').slideUp(150);
                $('#summary-tax-row').hide();
            } else {
                $('#tax-amount-container').slideDown(150);
                if (taxAmount > 0) {
                    $('#summary-tax-row').show();
                    $('#summary-tax').text('+ Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(taxAmount)));
                } else {
                    $('#summary-tax-row').hide();
                }
            }

            const dpp = Math.max(0, itemsSubtotal - additionalDiscount);
            const grandTotal = dpp + (taxType === 'pajak' ? taxAmount : 0);

            $('#summary-subtotal').text('Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(itemsSubtotal)));

            if (additionalDiscount > 0) {
                $('#summary-discount-row').show();
                $('#summary-discount').text('- Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(additionalDiscount)));
            } else {
                $('#summary-discount-row').hide();
            }

            $('#grand-total').text('Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(grandTotal)));
        }

        $('#tax-type').on('change', function() {
            if ($(this).val() === 'pajak') {
                let itemsSubtotal = 0;
                $('.item-row').each(function() {
                    itemsSubtotal += calculateLineSubtotal($(this));
                });
                const additionalDiscount = parseFloat($('#additional-discount').val()) || 0;
                const dpp = Math.max(0, itemsSubtotal - additionalDiscount);
                const currentTax = parseFloat($('#tax-amount').val()) || 0;
                if (currentTax === 0) {
                    const defaultTax = Math.round(dpp * 0.11);
                    $('#tax-amount').val(defaultTax);
                }
            }
            updateGrandTotal();
        });

        $('#btn-calc-tax-11').on('click', function(e) {
            e.preventDefault();
            let itemsSubtotal = 0;
            $('.item-row').each(function() {
                itemsSubtotal += calculateLineSubtotal($(this));
            });
            const additionalDiscount = parseFloat($('#additional-discount').val()) || 0;
            const dpp = Math.max(0, itemsSubtotal - additionalDiscount);
            const defaultTax = Math.round(dpp * 0.11);
            $('#tax-amount').val(defaultTax);
            updateGrandTotal();
        });

        $('#additional-discount, #tax-amount').on('input change', function() {
            updateGrandTotal();
        });

        // Stepper buttons (+ / -)
        $(document).on('click', '.btn-qty-minus', function() {
            const $input = $(this).siblings('.qty-input');
            const currentVal = parseInt($input.val()) || 1;
            if (currentVal > 1) {
                $input.val(currentVal - 1).trigger('change');
            }
        });

        $(document).on('click', '.btn-qty-plus', function() {
            const $input = $(this).siblings('.qty-input');
            const currentVal = parseInt($input.val()) || 0;
            $input.val(currentVal + 1).trigger('change');
        });

        // Add row
        $('#add-row').on('click', function() {
            let optionsHtml = '<option value="">-- Pilih Barang --</option>';
            products.forEach(p => {
                optionsHtml += `<option value="${p.id}" data-price="${p.last_purchase_price}">${p.item_name} (${p.sku})</option>`;
            });

            const trHtml = `
                <tr class="item-row">
                    <td>
                        <select name="items[${rowCount}][product_id]" class="form-select product-select" required>
                            ${optionsHtml}
                        </select>
                    </td>
                    <td>
                        <div class="input-group input-group-sm qty-stepper-group">
                            <button type="button" class="btn btn-outline-secondary btn-qty-minus">-</button>
                            <input type="number" name="items[${rowCount}][qty]" class="form-control qty-input text-center" min="1" value="1" required>
                            <button type="button" class="btn btn-outline-secondary btn-qty-plus">+</button>
                        </div>
                    </td>
                    <td>
                        <input type="number" name="items[${rowCount}][price]" class="form-control price-input text-end px-1" min="0" step="0.01" value="0" required>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            <input type="number" name="items[${rowCount}][discount_1]" class="form-control form-control-sm disc1-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D1 %">
                            <span class="text-muted small">+</span>
                            <input type="number" name="items[${rowCount}][discount_2]" class="form-control form-control-sm disc2-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D2 %">
                            <span class="text-muted small">+</span>
                            <input type="number" name="items[${rowCount}][discount_3]" class="form-control form-control-sm disc3-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D3 %">
                            <span class="text-muted small">+</span>
                            <input type="number" name="items[${rowCount}][discount_4]" class="form-control form-control-sm disc4-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D4 %">
                        </div>
                    </td>
                    <td class="text-end fw-bold text-success line-subtotal">
                        Rp 0
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger remove-row p-1 px-2" title="Hapus Baris">
                            <i class="feather icon-trash-2"></i>
                        </button>
                    </td>
                </tr>
            `;

            const $newRow = $(trHtml);
            $('#items-body').append($newRow);
            rowCount++;
            bindRowEvents($newRow);
            if (typeof window.initSelect2 === 'function') {
                window.initSelect2($newRow.find('.product-select'));
            }
        });

        // Remove row
        $(document).on('click', '.remove-row', function() {
            if ($('.item-row').length > 1) {
                $(this).closest('.item-row').remove();
                updateGrandTotal();
                updateLinkedInboundBanner();
            } else {
                const $onlyRow = $(this).closest('.item-row');
                if ($onlyRow.hasClass('linked-inbound-row')) {
                    // Reset linked row to clean manual row
                    $onlyRow.remove();
                    $('#add-row').trigger('click');
                    updateGrandTotal();
                    updateLinkedInboundBanner();
                } else {
                    alert('Minimal harus ada 1 baris item PO.');
                }
            }
        });

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function updateLinkedInboundBanner() {
            const count = $('#items-body .inbound-id-input').length;
            $('#linked-inbound-count').text(count);
            if (count > 0) {
                $('#linked-inbound-banner').show();
            } else {
                $('#linked-inbound-banner').hide();
            }
        }

        function bindRowEvents($row) {
            $row.find('.product-select').on('change select2:select', function() {
                const selectedOpt = $(this).find('option:selected');
                const price = selectedOpt.attr('data-price') || 0;
                $row.find('.price-input').val(price);
                updateGrandTotal();
            });

            $row.find('.qty-input, .price-input, .disc1-input, .disc2-input, .disc3-input, .disc4-input').on('input change', function() {
                const origQty = $row.data('inbound-orig-qty');
                if (origQty !== undefined) {
                    const currQty = parseInt($row.find('.qty-input').val()) || 0;
                    if (currQty !== parseInt(origQty)) {
                        $row.find('.qty-diff-warning').removeClass('d-none').addClass('d-block');
                    } else {
                        $row.find('.qty-diff-warning').addClass('d-none').removeClass('d-block');
                    }
                }
                updateGrandTotal();
            });
        }

        // ==========================================
        // UNLINKED INBOUND (NON-PO) PICKER
        // ==========================================
        const inboundApiUrl = '{{ route("supplier-po.api.unlinked-inbounds") }}';
        let inboundPickerPage = 1;
        let inboundPickerTotalPages = 1;
        let inboundSearchTimer = null;
        let currentPageInboundItems = [];
        const selectedInboundsMap = new Map();

        function getAlreadyAddedInboundIds() {
            const ids = new Set();
            $('#items-body .inbound-id-input').each(function() {
                const v = String($(this).val() || '').trim();
                if (v) ids.add(v);
            });
            return ids;
        }

        function updateInboundPickerSelectionUi() {
            const count = selectedInboundsMap.size;
            $('#inbound-picker-selected-count').text(count);
            $('#inbound-picker-apply-count').text(count);
            $('#btn-apply-selected-inbounds').prop('disabled', count === 0);

            const $eligibleCheckboxes = $('#inbound-picker-tbody .inbound-picker-cb:not(:disabled)');
            const allChecked = $eligibleCheckboxes.length > 0 && $eligibleCheckboxes.filter(':checked').length === $eligibleCheckboxes.length;
            $('#inbound-picker-check-all').prop('checked', allChecked).prop('disabled', $eligibleCheckboxes.length === 0);
        }

        function fetchUnlinkedInbounds(page = 1) {
            inboundPickerPage = page;
            $('#inbound-picker-loading').show();
            $('#inbound-picker-error').hide();
            $('#inbound-picker-empty').hide();
            $('#inbound-picker-table-wrap').hide();

            const supplierId = $('#inbound-picker-supplier').val() || '';
            const search = ($('#inbound-picker-search').val() || '').trim();

            $.ajax({
                url: inboundApiUrl,
                method: 'GET',
                data: {
                    supplier_id: supplierId,
                    search: search,
                    page: page,
                    per_page: 15
                },
                success: function(res) {
                    $('#inbound-picker-loading').hide();
                    const items = (res && res.data) ? res.data : [];
                    const meta = (res && res.meta) ? res.meta : { page: 1, per_page: 15, total: 0, total_pages: 1 };

                    currentPageInboundItems = items;
                    inboundPickerPage = meta.page || 1;
                    inboundPickerTotalPages = Math.max(1, meta.total_pages || 1);

                    if (items.length === 0) {
                        $('#inbound-picker-empty').show();
                        updateInboundPickerSelectionUi();
                        return;
                    }

                    renderUnlinkedInboundRows(items);

                    const from = ((inboundPickerPage - 1) * meta.per_page) + 1;
                    const to = Math.min(meta.total, inboundPickerPage * meta.per_page);
                    $('#inbound-picker-meta').text(`Menampilkan ${from}-${to} dari ${meta.total} barang masuk`);
                    $('#inbound-picker-page-label').text(`Hal ${inboundPickerPage} / ${inboundPickerTotalPages}`);
                    $('#btn-inbound-prev-page').prop('disabled', inboundPickerPage <= 1);
                    $('#btn-inbound-next-page').prop('disabled', inboundPickerPage >= inboundPickerTotalPages);

                    $('#inbound-picker-table-wrap').show();
                    updateInboundPickerSelectionUi();
                },
                error: function() {
                    $('#inbound-picker-loading').hide();
                    $('#inbound-picker-error-text').text('Gagal memuat daftar barang masuk tanpa PO. Periksa koneksi lalu coba lagi.');
                    $('#inbound-picker-error').show();
                }
            });
        }

        function renderUnlinkedInboundRows(items) {
            const alreadyAdded = getAlreadyAddedInboundIds();
            const $tbody = $('#inbound-picker-tbody').empty();

            items.forEach(item => {
                const isAdded = alreadyAdded.has(String(item.id));
                const isChecked = !isAdded && selectedInboundsMap.has(String(item.id));
                const statusBadge = item.status === 'stored'
                    ? '<span class="badge bg-success">Stored</span>'
                    : (item.status === 'partial'
                        ? `<span class="badge bg-info text-white">${escapeHtml(item.status_label)}</span>`
                        : '<span class="badge bg-warning text-dark">Pending</span>');

                const racksHtml = (item.racks && item.racks.length > 0)
                    ? `<div class="mt-1">${item.racks.map(r => `<span class="badge bg-light text-dark border me-1">${escapeHtml(r)}</span>`).join('')}</div>`
                    : '';

                const priceFormatted = 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(parseFloat(item.suggested_price) || 0));

                const rowHtml = `
                    <tr class="${isAdded ? 'table-light text-muted' : ''}">
                        <td class="text-center">
                            <input type="checkbox"
                                   class="form-check-input inbound-picker-cb"
                                   value="${escapeHtml(item.id)}"
                                   ${isChecked ? 'checked' : ''}
                                   ${isAdded ? 'disabled' : ''}
                                   aria-label="Pilih ${escapeHtml(item.id)}">
                        </td>
                        <td>
                            <div class="font-monospace fw-bold text-dark">${escapeHtml(item.id)}</div>
                            <div class="text-muted">${escapeHtml(item.received_date_formatted)}</div>
                            ${item.pic_name && item.pic_name !== '-' ? `<div class="text-muted"><i class="feather icon-user me-1"></i>${escapeHtml(item.pic_name)}</div>` : ''}
                            ${isAdded ? '<span class="badge bg-secondary mt-1">Sudah di PO</span>' : ''}
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">${escapeHtml(item.supplier_name)}</div>
                            ${item.invoice_number ? `<span class="badge bg-light text-dark border mt-1">${escapeHtml(item.invoice_number)}</span>` : '<span class="text-muted">Tanpa No. SJ</span>'}
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">${escapeHtml(item.product_name)}</div>
                            <code>${escapeHtml(item.sku)}</code>
                            ${item.notes ? `<div class="text-muted mt-1">${escapeHtml(item.notes)}</div>` : ''}
                        </td>
                        <td class="text-center">
                            <span class="badge bg-primary fs-6">${item.qty_received}</span>
                            <div class="text-muted">${escapeHtml(item.unit)}</div>
                        </td>
                        <td>
                            ${statusBadge}
                            ${racksHtml}
                        </td>
                        <td class="text-end fw-semibold text-dark">${priceFormatted}</td>
                    </tr>
                `;
                $tbody.append(rowHtml);
            });
        }

        $('#btn-open-inbound-modal').on('click', function() {
            selectedInboundsMap.clear();
            const currentPoSupplier = $('#po-supplier-select').val() || '';
            $('#inbound-picker-supplier').val(currentPoSupplier);
            $('#inbound-picker-search').val('');
            updateInboundPickerSelectionUi();
            fetchUnlinkedInbounds(1);
        });

        $('#inbound-picker-supplier').on('change', function() {
            fetchUnlinkedInbounds(1);
        });

        $('#inbound-picker-search').on('input', function() {
            clearTimeout(inboundSearchTimer);
            inboundSearchTimer = setTimeout(function() {
                fetchUnlinkedInbounds(1);
            }, 300);
        });

        $('#btn-inbound-picker-reset').on('click', function() {
            $('#inbound-picker-supplier').val('');
            $('#inbound-picker-search').val('');
            fetchUnlinkedInbounds(1);
        });

        $('#btn-retry-inbound-picker').on('click', function() {
            fetchUnlinkedInbounds(inboundPickerPage);
        });

        $('#btn-inbound-prev-page').on('click', function() {
            if (inboundPickerPage > 1) fetchUnlinkedInbounds(inboundPickerPage - 1);
        });

        $('#btn-inbound-next-page').on('click', function() {
            if (inboundPickerPage < inboundPickerTotalPages) fetchUnlinkedInbounds(inboundPickerPage + 1);
        });

        $(document).on('change', '.inbound-picker-cb', function() {
            const id = String($(this).val());
            const itemObj = currentPageInboundItems.find(it => String(it.id) === id);
            if (this.checked && itemObj) {
                selectedInboundsMap.set(id, itemObj);
            } else {
                selectedInboundsMap.delete(id);
            }
            updateInboundPickerSelectionUi();
        });

        $('#inbound-picker-check-all').on('change', function() {
            const isChecked = this.checked;
            $('#inbound-picker-tbody .inbound-picker-cb:not(:disabled)').each(function() {
                this.checked = isChecked;
                const id = String($(this).val());
                const itemObj = currentPageInboundItems.find(it => String(it.id) === id);
                if (isChecked && itemObj) {
                    selectedInboundsMap.set(id, itemObj);
                } else {
                    selectedInboundsMap.delete(id);
                }
            });
            updateInboundPickerSelectionUi();
        });

        $('#btn-apply-selected-inbounds').on('click', function() {
            if (selectedInboundsMap.size === 0) return;

            const chosen = Array.from(selectedInboundsMap.values());
            const alreadyAdded = getAlreadyAddedInboundIds();

            // Hapus baris pertama jika masih kosong (belum dipilih produknya)
            const $firstRow = $('#items-body .item-row:first');
            if ($('#items-body .item-row').length === 1 && !$firstRow.hasClass('linked-inbound-row')) {
                const pVal = $firstRow.find('.product-select').val();
                if (!pVal) {
                    $('#items-body').empty();
                }
            }

            let firstSupplierId = null;
            let firstInvoiceNo = null;

            chosen.forEach(inb => {
                if (alreadyAdded.has(String(inb.id))) return;
                if (!firstSupplierId && inb.supplier_id) firstSupplierId = inb.supplier_id;
                if (!firstInvoiceNo && inb.invoice_number) firstInvoiceNo = inb.invoice_number;

                let optionsHtml = '<option value="">-- Pilih Barang --</option>';
                let foundProduct = false;
                products.forEach(p => {
                    const isSelected = String(p.id) === String(inb.supplier_product_id);
                    if (isSelected) foundProduct = true;
                    optionsHtml += `<option value="${escapeHtml(p.id)}" data-price="${p.last_purchase_price || 0}" ${isSelected ? 'selected' : ''}>${escapeHtml(p.item_name)} (${escapeHtml(p.sku)})</option>`;
                });
                if (!foundProduct) {
                    optionsHtml += `<option value="${escapeHtml(inb.supplier_product_id)}" data-price="${inb.suggested_price || 0}" selected>${escapeHtml(inb.product_name)} (${escapeHtml(inb.sku)})</option>`;
                }

                const statusText = inb.status === 'stored' ? 'Stored' : (inb.status === 'partial' ? 'Partial' : 'Pending');
                const picHtml = (inb.pic_name && inb.pic_name !== '-') ? `<small class="text-muted">PIC: ${escapeHtml(inb.pic_name)}</small>` : '';

                const trHtml = `
                    <tr class="item-row linked-inbound-row" data-inbound-id="${escapeHtml(inb.id)}" data-inbound-orig-qty="${inb.qty_received}">
                        <td>
                            <input type="hidden" name="items[${rowCount}][inbound_id]" class="inbound-id-input" value="${escapeHtml(inb.id)}">
                            <input type="hidden" name="items[${rowCount}][product_id]" class="linked-product-hidden" value="${escapeHtml(inb.supplier_product_id)}">
                            <select class="form-select product-select" disabled>
                                ${optionsHtml}
                            </select>
                            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                <span class="badge bg-primary text-white font-monospace">${escapeHtml(inb.id)}</span>
                                <span class="badge bg-light text-dark border">${escapeHtml(inb.received_date_formatted)} &bull; ${escapeHtml(statusText)}</span>
                                ${picHtml}
                            </div>
                            <small class="text-warning qty-diff-warning d-none mt-1">
                                <i class="feather icon-alert-circle me-1"></i>Qty diubah dari inbound awal (${inb.qty_received}) — selisih akan disesuaikan otomatis.
                            </small>
                        </td>
                        <td>
                            <div class="input-group input-group-sm qty-stepper-group">
                                <button type="button" class="btn btn-outline-secondary btn-qty-minus">-</button>
                                <input type="number" name="items[${rowCount}][qty]" class="form-control qty-input text-center" min="1" value="${inb.qty_received}" required>
                                <button type="button" class="btn btn-outline-secondary btn-qty-plus">+</button>
                            </div>
                        </td>
                        <td>
                            <input type="number" name="items[${rowCount}][price]" class="form-control price-input text-end px-1" min="0" step="0.01" value="${parseFloat(inb.suggested_price) || 0}" required>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1">
                                <input type="number" name="items[${rowCount}][discount_1]" class="form-control form-control-sm disc1-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D1 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_2]" class="form-control form-control-sm disc2-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D2 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_3]" class="form-control form-control-sm disc3-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D3 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_4]" class="form-control form-control-sm disc4-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D4 %">
                            </div>
                        </td>
                        <td class="text-end fw-bold text-success line-subtotal">Rp 0</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-row p-1 px-2" title="Hapus Baris">
                                <i class="feather icon-trash-2"></i>
                            </button>
                        </td>
                    </tr>
                `;

                const $newRow = $(trHtml);
                $('#items-body').append($newRow);
                rowCount++;
                bindRowEvents($newRow);
            });

            // Auto-fill supplier & nomor referensi jika belum diisi
            if (firstSupplierId && !$('#po-supplier-select').val()) {
                $('#po-supplier-select').val(firstSupplierId).trigger('change');
            }
            if (firstInvoiceNo && !$('#po-reference-input').val()) {
                $('#po-reference-input').val(firstInvoiceNo);
            }

            updateGrandTotal();
            updateLinkedInboundBanner();
            selectedInboundsMap.clear();

            const modalEl = document.getElementById('unlinkedInboundModal');
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const inst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                inst.hide();
            } else {
                $('#unlinkedInboundModal').modal('hide');
            }
        });

        // Promo Bundling Loader & Injector
        function loadActiveBundles() {
            $('#bundle-loading').show();
            $('#bundle-list-container').hide();
            $('#bundle-empty').hide();

            $.get('{{ route("bundle-promos.api.active") }}', function(res) {
                $('#bundle-loading').hide();
                if (res.success && res.data && res.data.length > 0) {
                    activeBundles = res.data;
                    renderBundleList();
                    $('#bundle-list-container').show();
                } else {
                    $('#bundle-empty').show();
                }
            }).fail(function() {
                $('#bundle-loading').hide();
                $('#bundle-empty').show();
            });
        }

        function renderBundleList() {
            const $list = $('#bundle-items-list');
            $list.empty();

            activeBundles.forEach((b, idx) => {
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
                                        <input type="number" class="form-control text-center bundle-pkg-qty" id="bundle-qty-${idx}" min="1" value="1">
                                    </div>
                                    <button type="button" class="btn btn-sm btn-success btn-apply-bundle" data-bundle-index="${idx}">
                                        <i class="feather icon-plus me-1"></i> Terapkan
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                $list.append(cardHtml);
            });
        }

        $('#btn-open-bundle-modal').on('click', function() {
            loadActiveBundles();
        });

        // Apply bundle items to table
        $(document).on('click', '.btn-apply-bundle', function() {
            const bundleIdx = $(this).data('bundle-index');
            const bundle = activeBundles[bundleIdx];
            const pkgQty = parseInt($(`#bundle-qty-${bundleIdx}`).val()) || 1;

            if (!bundle || !bundle.items || bundle.items.length === 0) {
                alert('Paket promo tidak valid.');
                return;
            }

            // Check if initial row is empty (first row with 0 price)
            const $firstRow = $('#items-body .item-row:first');
            let isFirstRowEmpty = false;
            if ($('#items-body .item-row').length === 1) {
                const pVal = $firstRow.find('.product-select').val();
                const prVal = parseFloat($firstRow.find('.price-input').val()) || 0;
                if (!pVal || prVal === 0) {
                    isFirstRowEmpty = true;
                }
            }

            if (isFirstRowEmpty) {
                $('#items-body').empty();
            }

            bundle.items.forEach(it => {
                const totalItemQty = it.qty * pkgQty;
                let optionsHtml = '<option value="">-- Pilih Barang --</option>';
                products.forEach(p => {
                    const isSelected = (p.id == it.product_id) ? 'selected' : '';
                    optionsHtml += `<option value="${p.id}" data-price="${p.last_purchase_price}" ${isSelected}>${p.item_name} (${p.sku})</option>`;
                });

                const trHtml = `
                    <tr class="item-row bg-light-success-subtle">
                        <td>
                            <select name="items[${rowCount}][product_id]" class="form-select product-select" required>
                                ${optionsHtml}
                            </select>
                            <small class="text-success d-block mt-1"><i class="feather icon-gift me-1"></i>${bundle.name} (${pkgQty} paket)</small>
                        </td>
                        <td>
                            <div class="input-group input-group-sm qty-stepper-group">
                                <button type="button" class="btn btn-outline-secondary btn-qty-minus">-</button>
                                <input type="number" name="items[${rowCount}][qty]" class="form-control qty-input text-center" min="1" value="${totalItemQty}" required>
                                <button type="button" class="btn btn-outline-secondary btn-qty-plus">+</button>
                            </div>
                        </td>
                        <td>
                            <input type="number" name="items[${rowCount}][price]" class="form-control price-input text-end px-1" min="0" step="0.01" value="${it.bundle_unit_price}" required>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1">
                                <input type="number" name="items[${rowCount}][discount_1]" class="form-control form-control-sm disc1-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D1 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_2]" class="form-control form-control-sm disc2-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D2 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_3]" class="form-control form-control-sm disc3-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D3 %">
                                <span class="text-muted small">+</span>
                                <input type="number" name="items[${rowCount}][discount_4]" class="form-control form-control-sm disc4-input text-center px-1" min="0" max="100" step="0.1" value="0" placeholder="D4 %">
                            </div>
                        </td>
                        <td class="text-end fw-bold text-success line-subtotal">
                            Rp 0
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-row p-1 px-2" title="Hapus Baris">
                                <i class="feather icon-trash-2"></i>
                            </button>
                        </td>
                    </tr>
                `;

                const $newRow = $(trHtml);
                $('#items-body').append($newRow);
                rowCount++;
                bindRowEvents($newRow);
            });

            updateGrandTotal();

            // Close modal
            const modalEl = document.getElementById('bundleModal');
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const inst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                inst.hide();
            } else {
                $('#bundleModal').modal('hide');
            }
        });

        // Bind initial rows
        $('.item-row').each(function() {
            bindRowEvents($(this));
        });

        // Calculate grand total & linked inbound banner on page load
        updateGrandTotal();
        updateLinkedInboundBanner();

        // Konfirmasi & proteksi double-submit pada form buat PO (mencegah tersimpan tak sengaja saat masih input barang)
        $('#po-form').on('submit', function(e) {
            const $btn = $('#btn-submit-po');
            if ($btn.prop('disabled')) {
                e.preventDefault();
                return false;
            }

            const itemCount = $('#items-body .item-row').length;
            const totalText = ($('#grand-total').text() || 'Rp 0').trim();
            if (!confirm(`Simpan Supplier PO dengan ${itemCount} barang (Grand Total: ${totalText})?\nPastikan seluruh barang sudah selesai diinput.`)) {
                e.preventDefault();
                return false;
            }

            $btn.prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
        });
    });
</script>
@endpush
