@extends('layouts.dashboard', [
    'title' => 'Master Produk',
    'pageTitle' => 'Master Produk',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Master Produk</li>',
])

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
    <style>
        .inline-price-trigger {
            cursor: pointer;
            border-radius: 6px;
            padding: 3px 6px;
            margin: -3px -6px;
            transition: background-color 150ms ease-out;
        }
        .inline-price-trigger:hover {
            background-color: #ecfdf5;
        }
        .inline-price-editor {
            min-width: 195px;
            max-width: 230px;
        }
    </style>
@endpush

@section('content')
@php
    $isGudangReadOnly = auth()->user()?->hasRole(\App\Models\User::ROLE_GUDANG)
        && ! auth()->user()?->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN]);
@endphp
<div class="row">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white pt-4 pb-3 d-flex flex-wrap align-items-center justify-content-between gap-3 border-bottom">
                <div>
                    <h5 class="mb-1 fw-bold text-dark">Master Produk (Katalog Terpadu)</h5>
                    <small class="text-muted">
                        @if($isGudangReadOnly)
                            Mode Lihat Saja (Gudang) — cek lokasi rak penyimpanan produk dan alokasikan barang ke rak
                        @else
                            Master data barang terintegrasi langsung dengan Stok Gudang, Sales Order, dan Inbound
                        @endif
                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if(!$isGudangReadOnly)
                        <form action="{{ route('products.sync') }}" method="POST" class="d-inline" onsubmit="return confirm('Jalankan sinkronisasi dan rekonsiliasi data stok antara Master Produk, Gudang, dan Barang Masuk?')">
                            @csrf
                            <button type="submit" class="btn btn-outline-info btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3">
                                <i class="feather icon-refresh-cw me-1"></i> Sinkronisasi Stok
                            </button>
                        </form>
                        <button type="button" class="btn btn-outline-success btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3" data-toggle="modal" data-target="#importModal" data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="feather icon-upload me-1"></i> Import Produk
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3" data-toggle="modal" data-target="#exportModal" data-bs-toggle="modal" data-bs-target="#exportModal">
                            <i class="feather icon-download me-1"></i> Export Produk
                        </button>
                        <a href="{{ route('products.download-template') }}" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3">
                            <i class="feather icon-download me-1"></i> Template
                        </a>
                        <a href="{{ route('products.create') }}" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3">
                            <i class="feather icon-plus me-1"></i> Add Product
                        </a>
                    @else
                        <a href="{{ route('gudang-product.create') }}" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3">
                            <i class="feather icon-box me-1"></i> Masuk Barang ke Rak
                        </a>
                    @endif
                    <a href="{{ route('gudang-product.index') }}" class="btn btn-secondary btn-sm d-inline-flex align-items-center gap-1 shadow-sm px-3">
                        <i class="feather icon-boxes me-1"></i> Halaman Stok Gudang
                    </a>
                </div>
            </div>
            
            <div class="card-body">
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center shadow-sm border-0" role="alert">
                        <i class="feather icon-check-circle me-2 fs-5"></i>
                        <div>{{ session('success') }}</div>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center shadow-sm border-0" role="alert">
                        <i class="feather icon-alert-triangle me-2 fs-5"></i>
                        <div>{{ session('error') }}</div>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                @endif

                <!-- Filter Bar -->
                <div class="card bg-light border-0 mb-4">
                    <div class="card-body p-3">
                        <form action="{{ route('products.index') }}" method="GET" class="row g-2 align-items-center">
                            <div class="col-md-5">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="feather icon-search text-muted"></i>
                                    </span>
                                    <input type="text" name="search" class="form-control border-start-0" placeholder="Cari SKU, Nama Barang, Brand, Kategori..." value="{{ $search ?? '' }}">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <select name="category" class="form-select bg-white">
                                    <option value="">-- Semua Kategori --</option>
                                    @foreach($categoriesList as $cat)
                                        <option value="{{ $cat }}" {{ ($category ?? '') == $cat ? 'selected' : '' }}>
                                            {{ $cat }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2">
                                <select name="brand" class="form-select bg-white">
                                    <option value="">-- Semua Brand --</option>
                                    @foreach($brandsList as $b)
                                        <option value="{{ $b }}" {{ ($brand ?? '') == $b ? 'selected' : '' }}>
                                            {{ $b }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2 d-flex gap-2">
                                <button type="submit" class="btn btn-primary w-100 fw-semibold">
                                    <i class="feather icon-filter me-1"></i> Filter
                                </button>
                                @if($search || $category || $brand)
                                    <a href="{{ route('products.index') }}" class="btn btn-outline-secondary" title="Reset Filter">
                                        <i class="feather icon-rotate-ccw"></i>
                                    </a>
                                @endif
                            </div>
                        </form>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>SKU / ID</th>
                                <th>Nama Barang</th>
                                <th>Brand</th>
                                <th>Kategori</th>
                                <th>Varian</th>
                                <th>Harga Unit</th>
                                <th>Total Stok Gudang</th>
                                <th>Rak Penyimpanan</th>
                                <th class="text-end" style="width: 120px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($products as $product)
                                @php
                                    $totalQty = $product->gudangProducts->sum('qty');
                                    $effectivePrice = (float)$product->last_purchase_price > 0 
                                        ? (float)$product->last_purchase_price 
                                        : (float)($product->gudangProducts->max('price') ?? 0);
                                @endphp
                                <tr>
                                    <td>
                                        <span class="badge bg-light-secondary font-monospace text-dark">{{ $product->sku ?: $product->id }}</span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $product->item_name }}</div>
                                        @if($product->notes)
                                            <small class="text-muted">{{ $product->notes }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-light-primary text-primary">{{ $product->brand ?: '-' }}</span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark small">{{ $product->category ?: '-' }}</span>
                                    </td>
                                    <td>
                                        @if($product->sub_category)
                                            <span class="badge bg-light-info text-info fw-semibold px-2 py-1">{{ $product->sub_category }}</span>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    <td class="align-middle" style="min-width: 170px;">
                                        @if($isGudangReadOnly)
                                            <span class="fw-bold text-success">Rp {{ number_format($effectivePrice, 0, ',', '.') }}</span>
                                        @else
                                            <div class="inline-price-cell"
                                                 data-product-id="{{ $product->id }}"
                                                 data-update-url="{{ route('products.update-price', $product->id) }}"
                                                 data-price="{{ (float) $effectivePrice }}">
                                                <button type="button"
                                                        class="btn btn-link p-0 text-decoration-none fw-bold text-success d-inline-flex align-items-center gap-1 inline-price-trigger"
                                                        title="Klik untuk ubah harga unit langsung"
                                                        aria-label="Ubah harga unit {{ $product->item_name }}">
                                                    <span class="inline-price-display">Rp {{ number_format($effectivePrice, 0, ',', '.') }}</span>
                                                    <i class="feather icon-edit-2 text-muted" style="font-size: 12px;"></i>
                                                </button>
                                                <div class="inline-price-editor d-none">
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text bg-light text-muted fw-semibold">Rp</span>
                                                        <input type="number"
                                                               class="form-control inline-price-input"
                                                               value="{{ (float) $effectivePrice }}"
                                                               min="0"
                                                               step="any"
                                                               aria-label="Harga unit baru untuk {{ $product->item_name }}">
                                                        <button type="button" class="btn btn-success inline-price-save" title="Simpan harga (Enter)" aria-label="Simpan harga">
                                                            <i class="feather icon-check"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-outline-secondary inline-price-cancel" title="Batal (Esc)" aria-label="Batal">
                                                            <i class="feather icon-x"></i>
                                                        </button>
                                                    </div>
                                                    <div class="inline-price-feedback small mt-1 d-none"></div>
                                                </div>
                                                <div class="inline-price-saved small text-success fw-semibold mt-1 d-none">Tersimpan</div>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $pendingQty = (int) (($pendingQtyByProduct[$product->id] ?? 0));
                                            $unitText = $product->unit ?: 'pcs';
                                        @endphp
                                        @if($totalQty > 20)
                                            <span class="badge bg-success fs-6 px-3 py-1">{{ $totalQty }} {{ $unitText }}</span>
                                        @elseif($totalQty > 0)
                                            <span class="badge bg-warning text-dark fs-6 px-3 py-1">{{ $totalQty }} {{ $unitText }}</span>
                                        @elseif($pendingQty > 0)
                                            <span class="badge bg-warning text-dark fs-6 px-3 py-1" title="Barang sudah masuk gudang tetapi belum dimasukkan ke rak">
                                                {{ number_format($pendingQty) }} {{ $unitText }} (Pending)
                                            </span>
                                        @else
                                            <span class="badge bg-danger fs-6 px-3 py-1">Stok Kosong</span>
                                        @endif
                                        @if($totalQty > 0 && $pendingQty > 0)
                                            <div class="mt-1">
                                                <span class="badge bg-warning text-dark" title="Sudah masuk gudang, menunggu alokasi ke rak">
                                                    +{{ number_format($pendingQty) }} {{ $unitText }} Pending
                                                </span>
                                            </div>
                                        @elseif($totalQty <= 0 && $pendingQty > 0)
                                            <div class="small mt-1">
                                                <a href="{{ route('gudang-product.create') }}" class="text-primary fw-semibold text-decoration-none">
                                                    <i class="feather icon-box me-1"></i>Belum masuk rak
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @forelse($product->gudangProducts as $gp)
                                            <div class="small">
                                                <span class="badge bg-light text-dark border me-1">{{ $gp->rack->rak_kode ?? $gp->rack_id }}</span>
                                                <span>({{ $gp->qty }} {{ $product->unit ?: 'pcs' }})</span>
                                            </div>
                                        @empty
                                            <span class="text-muted small">- Belum di Rak -</span>
                                        @endforelse
                                    </td>
                                    <td class="text-end">
                                        @if($isGudangReadOnly)
                                            <a href="{{ route('gudang-product.index', ['search' => $product->sku ?: $product->item_name]) }}" class="btn btn-sm btn-outline-primary text-nowrap" title="Lihat &amp; Kelola Stok di Rak Gudang">
                                                <i class="feather icon-layers me-1"></i> Cek Rak
                                            </a>
                                        @else
                                            <a href="{{ route('products.edit', $product->id) }}" class="btn btn-icon btn-light-primary me-1" title="Edit Master Produk">
                                                <i class="feather icon-edit-2"></i>
                                            </a>
                                            <form method="POST" action="{{ route('products.destroy', $product->id) }}" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus produk master ini beserta seluruh data stoknya?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-icon btn-light-danger" title="Hapus Produk">
                                                    <i class="feather icon-trash-2"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <i class="feather icon-box f-40 d-block mb-3 text-muted"></i>
                                        <h6 class="fw-semibold text-dark mb-1">Belum ada data Master Produk.</h6>
                                        <div class="mt-2 small">
                                            Gunakan tombol <strong>Import Excel</strong> atau <strong>Input Stock</strong> di Halaman Stok Gudang untuk menambahkan produk baru.
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <small class="text-muted fw-semibold">
                        Menampilkan {{ $products->firstItem() ?? 0 }} sampai {{ $products->lastItem() ?? 0 }} dari {{ $products->total() }} total barang
                    </small>
                    <div>
                        {{ $products->links('pagination::bootstrap-5') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Import Produk -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-primary text-white py-3 px-4">
                <h5 class="modal-title text-white d-flex align-items-center font-weight-bold" id="importModalLabel">
                    <i class="feather icon-upload me-2 fs-5"></i> Import Data Produk via Excel
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" style="background: rgba(255,255,255,0.2); border: none; width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; outline: none; cursor: pointer;">
                    <i class="feather icon-x" style="font-size: 16px;"></i>
                </button>
            </div>
            <form action="{{ route('products.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body p-4">
                    <!-- Step 1: Download Template -->
                    <div class="card bg-light border-0 shadow-sm mb-4">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <div>
                                <div class="fw-bold text-dark font-size-sm mb-1 d-flex align-items-center">
                                    <span class="badge bg-primary rounded-circle me-2" style="width: 22px; height: 22px; line-height: 16px;">1</span>
                                    Unduh Template Excel Format Terbaru
                                </div>
                                <small class="text-muted">Gunakan template resmi agar header kolom sesuai secara otomatis.</small>
                            </div>
                            <a href="{{ route('products.download-template') }}" class="btn btn-sm btn-outline-primary fw-semibold rounded-pill px-3">
                                <i class="feather icon-download me-1"></i> Unduh Template (.xlsx)
                            </a>
                        </div>
                    </div>

                    <!-- Step 2: Upload File -->
                    <div class="mb-3">
                        <div class="fw-bold text-dark font-size-sm mb-2 d-flex align-items-center">
                            <span class="badge bg-primary rounded-circle me-2" style="width: 22px; height: 22px; line-height: 16px;">2</span>
                            Upload File Spreadsheet (.xlsx / .xls)
                        </div>

                        <label for="excel_file_input" class="p-4 border border-2 border-dashed rounded text-center bg-white d-block hover-bg-light transition-all cursor-pointer mb-0">
                            <i class="feather icon-file-text f-36 text-primary mb-2 d-block"></i>
                            <div class="text-dark fw-semibold" id="import-upload-label">
                                Drag and drop file Excel Anda di sini, atau <span class="text-primary text-decoration-underline">Pilih File</span>
                            </div>
                            <small class="text-muted d-block mt-1">Format didukung: .xlsx, .xls (Mulai membaca baris data dari baris 6)</small>
                            <input type="file" name="excel_file" id="excel_file_input" class="d-none" accept=".xlsx, .xls" required>
                        </label>

                        <div id="file-selected-info" class="alert alert-success d-none mt-3 mb-0 align-items-center justify-content-between py-2 px-3">
                            <div class="d-flex align-items-center">
                                <i class="feather icon-check-circle me-2 fs-5"></i>
                                <span id="selected-file-name" class="fw-semibold text-truncate" style="max-width: 350px;"></span>
                            </div>
                            <button type="button" class="btn-close" id="btn-clear-file" style="font-size: 0.8rem;"></button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-3 px-4">
                    <button type="button" class="btn btn-outline-secondary px-4 rounded-pill" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary px-4 rounded-pill shadow-sm fw-semibold">
                        <i class="feather icon-check-circle me-1"></i> Proses Import Data
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Export Produk -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-primary text-white py-3 px-4">
                <h5 class="modal-title text-white d-flex align-items-center font-weight-bold" id="exportModalLabel">
                    <i class="feather icon-download me-2 fs-5"></i> Export Katalog Produk
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="background: rgba(255,255,255,0.2); border: none; width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; outline: none; cursor: pointer;">
                    <i class="feather icon-x" style="font-size: 16px;"></i>
                </button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="mb-3 text-primary">
                    <i class="feather icon-file-text" style="font-size: 48px;"></i>
                </div>
                <h6 class="fw-bold text-dark mb-2">Export Semua Data Produk & Variasi</h6>
                <p class="text-secondary small mb-4">File Excel yang di-export menggunakan format standar TikTok Seller Center yang telah dirapikan secara otomatis (termasuk styling header dan auto-width).</p>

                <div class="d-grid gap-2">
                    <a href="{{ route('products.export') }}" class="btn btn-primary btn-lg rounded-pill shadow-sm fw-semibold">
                        <i class="feather icon-download me-2"></i> Download Export Excel (.xlsx)
                    </a>
                    <a href="{{ route('products.download-template') }}" class="btn btn-outline-secondary rounded-pill mt-2">
                        <i class="feather icon-file me-1"></i> Unduh Blank Template Saja
                    </a>
                </div>
            </div>
            <div class="modal-footer bg-light py-3 px-4 justify-content-center">
                <button type="button" class="btn btn-outline-secondary px-4 rounded-pill" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    $(document).on('click', '[data-target="#importModal"], [data-bs-target="#importModal"]', function (e) {
        e.preventDefault();
        const el = document.getElementById('importModal');
        if (el) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const modal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
                modal.show();
            } else if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
                $('#importModal').modal('show');
            }
        }
    });

    $(document).on('click', '[data-target="#exportModal"], [data-bs-target="#exportModal"]', function (e) {
        e.preventDefault();
        const el = document.getElementById('exportModal');
        if (el) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const modal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
                modal.show();
            } else if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
                $('#exportModal').modal('show');
            }
        }
    });

    $(document).on('click', '[data-dismiss="modal"], [data-bs-dismiss="modal"]', function (e) {
        e.preventDefault();
        const modalEl = $(this).closest('.modal');
        if (modalEl.length) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const inst = bootstrap.Modal.getInstance(modalEl[0]);
                if (inst) {
                    inst.hide();
                    return;
                }
            }
            modalEl.modal('hide');
        }
    });

    // Inline Edit Harga Unit langsung dari daftar Master Produk
    const csrfToken = $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}';

    function closeInlinePriceEditor($cell) {
        const currentPrice = $cell.data('price');
        $cell.find('.inline-price-input').val(currentPrice);
        $cell.find('.inline-price-feedback').addClass('d-none').text('');
        $cell.find('.inline-price-editor').addClass('d-none');
        $cell.find('.inline-price-trigger').removeClass('d-none');
    }

    function saveInlinePrice($cell) {
        const $saveBtn = $cell.find('.inline-price-save');
        if ($saveBtn.prop('disabled')) return;

        const $input = $cell.find('.inline-price-input');
        const $feedback = $cell.find('.inline-price-feedback');
        const rawVal = String($input.val() ?? '').trim();
        const parsed = parseFloat(rawVal);

        if (rawVal === '' || isNaN(parsed) || parsed < 0) {
            $feedback.removeClass('d-none text-success').addClass('text-danger').text('Masukkan angka harga yang valid (>= 0).');
            $input.focus();
            return;
        }

        const url = $cell.data('update-url');
        const origHtml = $saveBtn.html();
        $saveBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>');
        $cell.find('.inline-price-cancel, .inline-price-input').prop('disabled', true);
        $feedback.addClass('d-none').text('');

        fetch(url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ price: parsed })
        })
        .then(async (res) => {
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.success) {
                const errMsg = (payload.errors && payload.errors.price && payload.errors.price[0])
                    || payload.message
                    || 'Gagal menyimpan harga unit.';
                throw new Error(errMsg);
            }
            return payload;
        })
        .then((payload) => {
            const newPrice = payload.data.price;
            const formatted = payload.data.formatted_price;
            $cell.data('price', newPrice);
            $cell.attr('data-price', newPrice);
            $cell.find('.inline-price-display').text(formatted);
            $cell.find('.inline-price-input').val(newPrice);
            $cell.find('.inline-price-editor').addClass('d-none');
            $cell.find('.inline-price-trigger').removeClass('d-none');

            const $saved = $cell.find('.inline-price-saved');
            $saved.removeClass('d-none');
            clearTimeout($cell.data('saved-timer'));
            $cell.data('saved-timer', setTimeout(() => $saved.addClass('d-none'), 2200));
        })
        .catch((err) => {
            $feedback.removeClass('d-none text-success').addClass('text-danger').text(err.message || 'Gagal menyimpan harga unit.');
        })
        .finally(() => {
            $saveBtn.prop('disabled', false).html(origHtml);
            $cell.find('.inline-price-cancel, .inline-price-input').prop('disabled', false);
        });
    }

    $(document).on('click', '.inline-price-trigger', function () {
        const $cell = $(this).closest('.inline-price-cell');
        $('.inline-price-cell').not($cell).each(function () {
            if (!$(this).find('.inline-price-editor').hasClass('d-none')) {
                closeInlinePriceEditor($(this));
            }
        });
        $cell.find('.inline-price-saved').addClass('d-none');
        $(this).addClass('d-none');
        $cell.find('.inline-price-editor').removeClass('d-none');
        const $input = $cell.find('.inline-price-input');
        $input.val($cell.data('price')).trigger('focus').trigger('select');
    });

    $(document).on('click', '.inline-price-cancel', function () {
        closeInlinePriceEditor($(this).closest('.inline-price-cell'));
    });

    $(document).on('click', '.inline-price-save', function () {
        saveInlinePrice($(this).closest('.inline-price-cell'));
    });

    $(document).on('keydown', '.inline-price-input', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            saveInlinePrice($(this).closest('.inline-price-cell'));
        } else if (e.key === 'Escape') {
            e.preventDefault();
            closeInlinePriceEditor($(this).closest('.inline-price-cell'));
        }
    });
});

document.addEventListener('DOMContentLoaded', function() {
    const fileInput = document.getElementById('excel_file_input');
    const fileInfo = document.getElementById('file-selected-info');
    const fileNameDisplay = document.getElementById('selected-file-name');
    const clearBtn = document.getElementById('btn-clear-file');
    const uploadLabel = document.getElementById('import-upload-label');

    if (fileInput) {
        fileInput.addEventListener('change', function() {
            if (this.files && this.files.length > 0) {
                fileNameDisplay.textContent = this.files[0].name;
                fileInfo.classList.remove('d-none');
                fileInfo.classList.add('d-flex');
                uploadLabel.innerHTML = 'File terpilih: <span class="text-success fw-bold">' + this.files[0].name + '</span>';
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function(e) {
                e.preventDefault();
                fileInput.value = '';
                fileInfo.classList.add('d-none');
                fileInfo.classList.remove('d-flex');
                uploadLabel.innerHTML = 'Drag and drop file Excel Anda di sini, atau <span class="text-primary text-decoration-underline">Pilih File</span>';
            });
        }
    }
});
</script>
@endpush
