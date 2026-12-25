@extends('layouts.dashboard',
[
    'title' => 'Produk Gudang',
    'pageTitle' => 'Produk Gudang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Produk Gudang</li>'
])

@push('styles')
<style>
    .gudang-filter-bar .form-control,
    .gudang-filter-bar .form-select {
        font-size: 0.875rem;
    }
</style>
@endpush

@section('content')
<!-- Ringkasan Total Produk & Qty Fisik (2 Kolom Seimbang) -->
<div class="row mb-3">
    <div class="col-md-6 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between p-3 p-md-4">
                <div>
                    <span class="text-muted text-uppercase fw-semibold" style="letter-spacing: 0.5px; font-size: 0.8rem;">Total Produk di Gudang</span>
                    <h2 class="mb-0 fw-bold mt-1 text-dark">{{ number_format($totalProduk ?? 0, 0, ',', '.') }}</h2>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background-color: rgba(114, 103, 239, 0.12); color: #7267ef;">
                    <i class="feather icon-package" style="font-size: 26px;"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between p-3 p-md-4">
                <div>
                    <span class="text-muted text-uppercase fw-semibold" style="letter-spacing: 0.5px; font-size: 0.8rem;">Total Qty Fisik Keseluruhan</span>
                    <h2 class="mb-0 fw-bold mt-1 text-success">{{ number_format($totalQty ?? 0, 0, ',', '.') }}</h2>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background-color: rgba(23, 198, 102, 0.12); color: #17c666;">
                    <i class="feather icon-boxes" style="font-size: 26px;"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Ringkasan Per Lokasi Gudang: JS, SJB, RK (3 Kolom Seimbang) -->
<div class="row mb-4">
    <!-- Gudang JS -->
    <div class="col-lg-4 col-md-4 col-sm-12 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 p-md-4 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold" style="letter-spacing: 0.5px; font-size: 0.8rem;">Gudang JS</span>
                        <h3 class="mb-0 fw-bold mt-1 text-dark">{{ number_format($totalJS ?? 0, 0, ',', '.') }}</h3>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px; background-color: rgba(255, 162, 29, 0.12); color: #ffa21d;">
                        <i class="feather icon-building" style="font-size: 24px;"></i>
                    </div>
                </div>

                <hr class="my-2" style="border-top: 1px dashed #e2e8f0;">

                <div class="d-flex justify-content-between align-items-center my-2">
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Top 3 Rak</span>
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Qty</span>
                </div>

                <div class="flex-grow-1">
                    @forelse($topRakJS ?? [] as $rak)
                        <div class="d-flex justify-content-between align-items-center py-1">
                            <span class="text-secondary fw-semibold">{{ $rak->rack_id }}</span>
                            <span class="badge bg-light text-dark fw-bold border">{{ number_format($rak->total_qty ?? 0, 0, ',', '.') }}</span>
                        </div>
                    @empty
                        <div class="text-muted small py-2 text-center">Belum ada data</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Gudang SJB -->
    <div class="col-lg-4 col-md-4 col-sm-12 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 p-md-4 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold" style="letter-spacing: 0.5px; font-size: 0.8rem;">Gudang SJB</span>
                        <h3 class="mb-0 fw-bold mt-1 text-dark">{{ number_format($totalSJB ?? 0, 0, ',', '.') }}</h3>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px; background-color: rgba(234, 77, 77, 0.12); color: #ea4d4d;">
                        <i class="feather icon-home" style="font-size: 24px;"></i>
                    </div>
                </div>

                <hr class="my-2" style="border-top: 1px dashed #e2e8f0;">

                <div class="d-flex justify-content-between align-items-center my-2">
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Top 3 Rak</span>
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Qty</span>
                </div>

                <div class="flex-grow-1">
                    @forelse($topRakSJB ?? [] as $rak)
                        <div class="d-flex justify-content-between align-items-center py-1">
                            <span class="text-secondary fw-semibold">{{ $rak->rack_id }}</span>
                            <span class="badge bg-light text-dark fw-bold border">{{ number_format($rak->total_qty ?? 0, 0, ',', '.') }}</span>
                        </div>
                    @empty
                        <div class="text-muted small py-2 text-center">Belum ada data</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Gudang RK -->
    <div class="col-lg-4 col-md-4 col-sm-12 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 p-md-4 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold" style="letter-spacing: 0.5px; font-size: 0.8rem;">Gudang RK</span>
                        <h3 class="mb-0 fw-bold mt-1 text-dark">{{ number_format($totalRK ?? 0, 0, ',', '.') }}</h3>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px; background-color: rgba(62, 201, 214, 0.15); color: #17a2b8;">
                        <i class="feather icon-layers" style="font-size: 24px;"></i>
                    </div>
                </div>

                <hr class="my-2" style="border-top: 1px dashed #e2e8f0;">

                <div class="d-flex justify-content-between align-items-center my-2">
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Top 3 Rak</span>
                    <span class="text-muted fw-bold" style="font-size: 0.75rem; text-transform: uppercase;">Qty</span>
                </div>

                <div class="flex-grow-1">
                    @forelse($topRakRK ?? [] as $rak)
                        <div class="d-flex justify-content-between align-items-center py-1">
                            <span class="text-secondary fw-semibold">{{ $rak->rack_id }}</span>
                            <span class="badge bg-light text-dark fw-bold border">{{ number_format($rak->total_qty ?? 0, 0, ',', '.') }}</span>
                        </div>
                    @empty
                        <div class="text-muted small py-2 text-center">Belum ada data</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="mb-2 mb-md-0">
                    <h5 class="mb-1">Daftar Produk Gudang</h5>
                    <small class="text-muted">Data stok barang per rak tersinkronisasi otomatis dengan Master Produk & Inbound</small>
                </div>

                <div class="d-inline-flex align-items-center flex-wrap gap-2">
                    <form action="{{ route('gudang-product.sync') }}" method="POST" class="d-inline" onsubmit="return confirm('Jalankan sinkronisasi stok menyeluruh antara Gudang, Barang Masuk, dan Master Produk?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-info btn-sm d-inline-flex align-items-center" style="width: auto !important; flex: none !important;">
                            <i class="feather icon-refresh-cw me-1"></i>
                            Sinkronisasi Stok
                        </button>
                    </form>
                    <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center" data-toggle="modal" data-target="#manualInputModal" data-bs-toggle="modal" data-bs-target="#manualInputModal" style="width: auto !important; flex: none !important;">
                        <i class="feather icon-plus-circle me-1"></i>
                        Input Stock
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm d-inline-flex align-items-center" data-toggle="modal" data-target="#importModal" data-bs-toggle="modal" data-bs-target="#importModal" style="width: auto !important; flex: none !important;">
                        <i class="feather icon-upload me-1"></i>
                        Import Stok Excel
                    </button>
                    <a href="{{ route('gudang-product.create') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center" style="width: auto !important; flex: none !important;">
                        <i class="feather icon-download me-1"></i>
                        Dari Inbound
                        @if(($pendingInboundsCount ?? 0) > 0)
                            <span class="badge bg-warning text-dark ms-1" title="{{ $pendingInboundsCount }} barang masuk belum dialokasikan ke rak">{{ $pendingInboundsCount }} Pending</span>
                        @endif
                        @if(($partialInboundsCount ?? 0) > 0)
                            <span class="badge bg-info text-white ms-1" title="{{ $partialInboundsCount }} barang baru masuk sebagian">{{ $partialInboundsCount }} Partial</span>
                        @endif
                    </a>
                </div>
            </div>

            <div class="card-body">

                @if(($pendingInboundsCount ?? 0) > 0)
                    <div class="alert alert-warning border border-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 shadow-sm" role="alert">
                        <div>
                            <div class="fw-bold text-dark">
                                <i class="feather icon-clock me-1 text-warning"></i>
                                Terdapat {{ $pendingInboundsCount }} Barang Masuk Pending (Total +{{ number_format($totalPendingBannerQty ?? 0) }} qty Belum Masuk Rak):
                            </div>
                            <div class="small text-muted mt-1 d-flex flex-wrap gap-1">
                                @foreach($pendingInbounds as $pnd)
                                    <a href="{{ route('gudang-product.create', ['inbound_id' => $pnd->id]) }}" class="badge bg-white text-dark border text-decoration-none" title="Klik untuk masukkan ke rak gudang">
                                        {{ $pnd->supplierProduct->item_name ?? '-' }} (<b>+{{ (int) $pnd->qty_received }}</b> {{ $pnd->supplierProduct->unit ?? 'pcs' }}) <i class="feather icon-arrow-right ms-1 text-primary"></i>
                                    </a>
                                @endforeach
                                @if($pendingInboundsCount > $pendingInbounds->count())
                                    <a href="{{ route('gudang-product.create') }}" class="badge bg-warning text-dark text-decoration-none">+{{ $pendingInboundsCount - $pendingInbounds->count() }} lainnya</a>
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('gudang-product.create') }}" class="btn btn-sm btn-primary fw-semibold text-nowrap">
                            <i class="feather icon-box me-1"></i> Alokasi ke Rak
                        </a>
                    </div>
                @endif

                @if(($partialInboundsCount ?? 0) > 0)
                    <div class="alert alert-warning border border-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4 shadow-sm" role="alert">
                        <div>
                            <div class="fw-bold text-dark">
                                <i class="feather icon-alert-circle me-1 text-warning"></i>
                                Terdapat {{ $partialInboundsCount }} Dokumen Barang Masuk yang Baru Masuk Setengah / Sebagian (Status: Partial):
                            </div>
                            <div class="small text-muted mt-1">
                                @foreach($partialInbounds as $pi)
                                    @php $sisa = max(0, (int)$pi->qty_received - (int)$pi->qty_allocated); @endphp
                                    <a href="{{ route('gudang-product.create', ['inbound_id' => $pi->id]) }}" class="badge bg-white text-dark border me-1 text-decoration-none" title="Klik untuk masukkan sisa ke rak">
                                        {{ $pi->supplierProduct->item_name ?? '-' }} (Sisa: <b>{{ $sisa }}</b> pcs) <i class="feather icon-arrow-right ms-1 text-primary"></i>
                                    </a>
                                @endforeach
                                @if($partialInboundsCount > $partialInbounds->count())
                                    <span class="text-muted small">+{{ $partialInboundsCount - $partialInbounds->count() }} lainnya</span>
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('gudang-product.create') }}" class="btn btn-warning btn-sm text-dark fw-bold shadow-sm">
                            <i class="feather icon-plus-circle me-1"></i> Masukan Sisa ke Rak
                        </a>
                    </div>
                @endif

                @if (session('status'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                {{-- Filter & Search Server-Side --}}
                <form method="GET" action="{{ route('gudang-product.index') }}" class="gudang-filter-bar row g-2 align-items-end mb-3 p-3 rounded bg-light border">
                    <div class="col-md-5 col-lg-5">
                        <label for="filter-search" class="form-label small fw-semibold mb-1">Cari Produk</label>
                        <input type="text" id="filter-search" name="search" value="{{ $search ?? request('search') }}" class="form-control form-control-sm" placeholder="Ketik nama barang, SKU, brand, rak, No. PO, SJ...">
                    </div>
                    <div class="col-sm-4 col-md-3 col-lg-2">
                        <label for="filter-gudang" class="form-label small fw-semibold mb-1">Gudang</label>
                        <select id="filter-gudang" name="gudang" class="form-select form-select-sm no-select2" onchange="this.form.submit()">
                            <option value="">Semua Gudang</option>
                            <option value="JS" @selected(($gudang ?? '') === 'JS')>Gudang JS</option>
                            <option value="SJB" @selected(($gudang ?? '') === 'SJB')>Gudang SJB</option>
                            <option value="RK" @selected(($gudang ?? '') === 'RK')>Gudang RK</option>
                            <option value="NEARBY" @selected(($gudang ?? '') === 'NEARBY')>Gudang NEARBY</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2 col-lg-2">
                        <label for="filter-per-page" class="form-label small fw-semibold mb-1">Tampilkan</label>
                        <select id="filter-per-page" name="per_page" class="form-select form-select-sm no-select2" onchange="this.form.submit()">
                            @foreach([10, 25, 50, 100] as $opt)
                                <option value="{{ $opt }}" @selected(($perPage ?? 25) === $opt)>{{ $opt }} / hal</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2 col-lg-3 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                            <i class="feather icon-search me-1"></i> Cari
                        </button>
                        @if(($search ?? '') !== '' || ($gudang ?? '') !== '' || (($perPage ?? 25) !== 25))
                            <a href="{{ route('gudang-product.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                        @endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table id="gudang-product-table" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Barang</th>
                                <th>SKU</th>
                                <th>Brand</th>
                                <th>Qty</th>
                                <th>Gudang</th>
                                <th>Rak</th>
                                <th>Lokasi</th>
                                <th>Barang Masuk (Tgl / PO)</th>
                                <th>Status</th>
                                <th class="text-end" style="width: 80px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($products as $product)
                                @php
                                    $spId = $product->supplier_product_id;
                                    $siblingRacks = ($spId && isset($otherRacksByProduct[$spId])) ? $otherRacksByProduct[$spId] : collect();
                                    $otherGudangProducts = $siblingRacks->where('id', '!=', $product->id);
                                    $otherCount = $otherGudangProducts->count();
                                    $otherDetails = [];
                                    $totalProductStock = (int) $product->qty;
                                    if ($otherCount > 0) {
                                        foreach ($otherGudangProducts as $ogp) {
                                            $totalProductStock += (int) $ogp->qty;
                                            $otherDetails[] = ($ogp->rack->rak_kode ?? $ogp->rack_id ?? '-') . ' (' . $ogp->qty . ' pcs)';
                                        }
                                    }
                                    $otherDetailsText = count($otherDetails) > 0 ? implode(', ', $otherDetails) : '';
                                    $latestInbound = $spId ? ($latestInboundByProduct[$spId] ?? null) : null;
                                    $partialInboundItem = $spId ? ($partialInboundByProduct[$spId] ?? null) : null;
                                    $remainingInboundQty = $partialInboundItem ? max(0, (int)$partialInboundItem->qty_received - (int)$partialInboundItem->qty_allocated) : 0;
                                @endphp
                                <tr>
                                    <td>{{ $product->id }}</td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $product->supplierProduct->item_name ?? '-' }}</div>
                                        @if($otherCount > 0)
                                            <small class="text-primary d-block" title="{{ $otherDetailsText }}">
                                                <i class="feather icon-layers me-1"></i>Juga di: {{ $otherDetailsText }}
                                            </small>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $product->supplierProduct->sku ?? '-' }}
                                        @if($otherCount > 0)
                                            <span class="badge bg-light-primary text-primary border ms-1" title="Total semua rak: {{ $totalProductStock }} pcs">
                                                Total: {{ $totalProductStock }} pcs
                                            </span>
                                        @endif
                                    </td>
                                    <td>{{ $product->supplierProduct->brand ?? '-' }}</td>
                                    <td>
                                        <span class="fw-bold">{{ $product->qty }}</span>
                                    </td>
                                    <td>{{ $product->gudang_type }}</td>
                                    <td>
                                        <span class="badge bg-light text-dark border">{{ $product->rack->rak_kode ?? '-' }}</span>
                                    </td>
                                    <td>{{ $product->rack->location ?? '-' }}</td>
                                    <td>
                                        @if($latestInbound)
                                            <div class="small fw-semibold text-dark">
                                                <i class="feather icon-calendar me-1 text-muted"></i>{{ $latestInbound->received_date ? \Carbon\Carbon::parse($latestInbound->received_date)->format('d/m/Y') : '-' }}
                                            </div>
                                            @if($latestInbound->supplierPo)
                                                <small class="badge bg-light-primary text-primary border" title="Nomor PO Supplier">
                                                    PO: {{ $latestInbound->supplierPo->po_number }}
                                                </small>
                                            @elseif($latestInbound->supplier_po_id)
                                                <small class="badge bg-light text-dark border">
                                                    PO: {{ $latestInbound->supplier_po_id }}
                                                </small>
                                            @endif
                                            @if($latestInbound->invoice_number)
                                                <small class="badge bg-light-info text-dark border d-block mt-1" title="Nomor Manual / Surat Jalan Supplier">
                                                    SJ: {{ $latestInbound->invoice_number }}
                                                </small>
                                            @endif
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-success">
                                            {{ ucfirst($product->status) }}
                                        </span>
                                        @if($partialInboundItem && $remainingInboundQty > 0)
                                            <div class="mt-1">
                                                <a href="{{ route('gudang-product.create', ['inbound_id' => $partialInboundItem->id]) }}" 
                                                   class="badge bg-warning text-dark border border-warning text-decoration-none"
                                                   title="Ada sisa {{ $remainingInboundQty }} pcs yang belum dialokasikan ke rak. Klik untuk alokasikan.">
                                                    <i class="feather icon-clock me-1"></i>Sisa {{ $remainingInboundQty }} pcs
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        @if($partialInboundItem && $remainingInboundQty > 0)
                                            <a href="{{ route('gudang-product.create', ['inbound_id' => $partialInboundItem->id]) }}"
                                               class="btn btn-sm btn-warning py-0 px-2 me-2 text-dark shadow-sm"
                                               title="Masukkan sisa {{ $remainingInboundQty }} pcs ke rak">
                                                <i class="feather icon-box me-1"></i>+ Sisa
                                            </a>
                                        @endif
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1 align-items-center">
                                            <span class="badge {{ $product->status === 'stored' ? 'bg-light-success text-success border' : 'bg-light-secondary text-secondary border' }}" title="Status Pemeriksaan Stok">
                                                <i class="feather icon-check-circle me-1"></i>{{ $product->status === 'stored' ? 'Diperiksa' : ucfirst($product->status ?? 'Pending') }}
                                            </span>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary py-0 px-2 btn-split-rack"
                                                    data-id="{{ $product->id }}"
                                                    data-item-name="{{ $product->supplierProduct->item_name ?? '-' }}"
                                                    data-sku="{{ $product->supplierProduct->sku ?? '-' }}"
                                                    data-current-rack="{{ $product->rack->rak_kode ?? $product->rack_id ?? '-' }}"
                                                    data-current-gudang="{{ $product->gudang_type }}"
                                                    data-current-qty="{{ $product->qty }}"
                                                    title="Pindah Gudang Intern / Pindah Rak">
                                                <i class="feather icon-shuffle me-1"></i>Pindah Rak
                                            </button>
                                            <a href="{{ route('stock-cards.index', ['gudang_type' => $product->gudang_type, 'rack_id' => $product->rack_id, 'product_id' => $product->supplier_product_id]) }}"
                                               class="btn btn-sm btn-outline-info py-0 px-2"
                                               title="Lihat Kartu Stok Rak & Produk Ini">
                                                <i class="feather icon-book me-1"></i>Kartu Stok
                                            </a>
                                            <a href="{{ route('gudang-product.edit', $product->id) }}"
                                               class="btn btn-sm btn-outline-success py-0 px-2"
                                               title="Edit Stok & Rak">
                                                <i class="feather icon-edit me-1"></i>Edit
                                            </a>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger py-0 px-2 btn-delete-product"
                                                    data-product-name="{{ $product->id }}"
                                                    data-product-action="{{ route('gudang-product.destroy', $product->id) }}"
                                                    title="Delete">
                                                <i class="feather icon-trash-2 me-1"></i>Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="text-center py-5 text-muted">
                                        <div class="fw-semibold mb-1">Data produk gudang tidak ditemukan.</div>
                                        @if(($search ?? '') !== '' || ($gudang ?? '') !== '')
                                            <a href="{{ route('gudang-product.index') }}" class="btn btn-sm btn-outline-primary mt-2">Tampilkan Semua Produk</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if(method_exists($products, 'links'))
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top">
                        <small class="text-muted">
                            Menampilkan {{ $products->firstItem() ?? 0 }} - {{ $products->lastItem() ?? 0 }} dari {{ number_format($products->total(), 0, ',', '.') }} produk
                        </small>
                        <div>
                            {{ $products->links() }}
                        </div>
                    </div>
                @endif

            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Hapus Produk Gudang</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                Apakah Anda yakin ingin menghapus data
                <strong id="deleteProductName"></strong> ?
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Batal
                </button>

                <form id="deleteForm" method="POST">
                    @csrf
                    @method('DELETE')

                    <button type="submit" class="btn btn-danger">
                        Hapus
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<!-- Modal Import Excel -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="importModalLabel">Import Stok Barang (Excel / CSV)</h5>
                <button type="button" class="btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('gudang-product.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body py-4">
                    <div class="alert alert-info border-0 mb-3 small">
                        <i class="feather icon-info me-1"></i> Format file Excel 100% kompatibel dengan file spreadsheet yang digunakan pada <strong>web-led</strong>. Kolom <em>Nama Barang, Brand, Qty, Harga, Serial Number, Rak Kode, Kategori 1, Kategori 2</em> akan otomatis dikenali.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Upload File Spreadsheet</label>
                        <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        <div class="form-text mt-1 text-muted">Format yang didukung: <strong>.xlsx, .xls, .csv</strong></div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
                        <a href="{{ route('gudang-product.download-template') }}" class="btn btn-sm btn-outline-primary">
                            <i class="feather icon-download me-1"></i> Download Template
                        </a>
                        <a href="{{ route('gudang-product.importPage') }}" class="small text-decoration-none fw-semibold">
                            Halaman Panduan Impor &rarr;
                        </a>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success px-4">
                        <i class="feather icon-upload me-1"></i> Upload & Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Input Manual -->
<div class="modal fade" id="manualInputModal" tabindex="-1" aria-labelledby="manualInputModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="manualInputModalLabel">Input Stock Barang</h5>
                <button type="button" class="btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('gudang-product.storeManual') }}" id="form-manual-stock">
                @csrf
                <div class="modal-body py-4">
                    <div class="row g-3">
                        <!-- Opsi Pilih Produk Yang Sudah Ada -->
                        <div class="col-12">
                            <label class="form-label fw-bold text-primary mb-1">
                                <i class="feather icon-search me-1"></i>Pilih Produk Yang Sudah Ada (Opsional)
                            </label>
                            <select id="select-existing-product" class="form-select border-primary shadow-sm no-select2">
                                <option value="">-- Ketik Produk Baru Manual --</option>
                            </select>
                            <input type="hidden" name="supplier_product_id" id="hidden_supplier_product_id">
                            <small class="text-muted">Pilih jika ingin menambahkan stok di rak baru untuk produk yang sudah terdaftar.</small>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Nama Barang <span class="text-danger">*</span></label>
                            <input type="text" name="item_name" id="manual_item_name" class="form-control" placeholder="Contoh: Lampu LED Bulb 10W Philips" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">SKU / Serial Number</label>
                            <input type="text" name="sku" id="manual_sku" class="form-control" placeholder="Otomatis jika kosong">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Brand / Merek</label>
                            <input type="text" name="brand" id="manual_brand" class="form-control" list="brandOptions" placeholder="Pilih atau ketik baru">
                            <datalist id="brandOptions">
                                @foreach($brands ?? [] as $b)
                                    <option value="{{ $b->name }}">
                                @endforeach
                            </datalist>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Kategori Utama</label>
                            <input type="text" name="category" id="manual_category" class="form-control" list="categoryOptions" placeholder="Pilih atau ketik baru">
                            <datalist id="categoryOptions">
                                @foreach($categories ?? [] as $c)
                                    <option value="{{ $c->name }}">
                                @endforeach
                            </datalist>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Sub Kategori</label>
                            <input type="text" name="sub_category" id="manual_sub_category" class="form-control" placeholder="Contoh: Bulb / Panel / Downlight">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Harga Per Unit (Rp)</label>
                            <input type="number" name="price" id="manual_price" class="form-control" min="0" step="100" placeholder="0">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Status Penyimpanan</label>
                            <select name="status" class="form-select">
                                <option value="stored" selected>Stored (Tersimpan)</option>
                                <option value="pending">Pending</option>
                                <option value="damaged">Damaged (Rusak)</option>
                            </select>
                        </div>

                        <!-- Multi-rack allocation table -->
                        <div class="col-12 mt-3">
                            <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                                <div>
                                    <label class="form-label fw-bold mb-0 text-dark">
                                        <i class="feather icon-layers text-primary me-1"></i>
                                        Penempatan Rak & Kuantitas
                                    </label>
                                    <small class="text-muted d-block">Bisa menempatkan stok ke satu atau beberapa rak sekaligus</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="btn-add-manual-rack">
                                    <i class="feather icon-plus me-1"></i> Tambah Rak Lain
                                </button>
                            </div>

                            <div class="table-responsive border rounded bg-white p-2">
                                <table class="table table-sm align-middle mb-0" id="manual-rack-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 25%;">Gudang <span class="text-danger">*</span></th>
                                            <th style="width: 45%;">Rak Penyimpanan <span class="text-danger">*</span></th>
                                            <th style="width: 22%;">Qty <span class="text-danger">*</span></th>
                                            <th style="width: 8%;" class="text-center"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="manual-rack-body">
                                        <!-- dynamic rows -->
                                    </tbody>
                                    <tfoot>
                                        <tr class="table-light fw-bold">
                                            <td colspan="2" class="text-end">Total Stok Masuk:</td>
                                            <td colspan="2"><span id="manual-total-qty-badge" class="badge bg-primary fs-6">0 pcs</span></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="feather icon-save me-1"></i> Simpan Stok Barang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Split / Pindah Rak -->
<div class="modal fade" id="splitRackModal" tabindex="-1" aria-labelledby="splitRackModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="splitRackModalLabel">
                    <i class="feather icon-shuffle text-primary me-2"></i>Bagi / Pindah Stok ke Rak Lain
                </h5>
                <button type="button" class="btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('gudang-product.splitRack') }}" id="form-split-rack">
                @csrf
                <input type="hidden" name="source_id" id="split_source_id">

                <div class="modal-body py-4">
                    <div class="card bg-light border-0 p-3 mb-3">
                        <strong id="split_item_name" class="text-dark fs-6">-</strong>
                        <div class="small text-muted mt-1">
                            <span id="split_sku" class="badge bg-secondary me-2">-</span>
                            Rak Asal: <strong id="split_current_rack" class="text-dark">-</strong>
                            (<span id="split_current_gudang">-</span>) &bull;
                            Stok Saat Ini: <span id="split_current_qty" class="badge bg-primary">0 pcs</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            Jumlah Qty yang Dipindahkan <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="number" name="qty" id="split_qty" class="form-control" min="1" required placeholder="Contoh: 10">
                            <span class="input-group-text">pcs</span>
                        </div>
                        <small class="text-muted">Kuantitas ini akan dikurangi dari rak asal dan ditambahkan ke rak tujuan.</small>
                    </div>

                    <div class="row g-2">
                        <div class="col-md-5 mb-3">
                            <label class="form-label fw-semibold">Gudang Tujuan <span class="text-danger">*</span></label>
                            <select name="target_gudang_type" id="split_target_gudang" class="form-select no-select2" required>
                                <option value="JS">Gudang JS</option>
                                <option value="SJB">Gudang SJB</option>
                                <option value="RK">Gudang RK</option>
                                <option value="NEARBY">Gudang NEARBY</option>
                            </select>
                        </div>
                        <div class="col-md-7 mb-3">
                            <label class="form-label fw-semibold">Rak Tujuan <span class="text-danger">*</span></label>
                            <select name="target_rack_id" id="split_target_rack" class="form-select no-select2" required>
                                <option value="">-- Pilih Rak Tujuan --</option>
                            </select>
                            <small class="text-muted" id="split_rack_count_hint">Menampilkan rak sesuai Gudang Tujuan yang dipilih.</small>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="feather icon-check me-1"></i> Proses Pindah / Bagi Rak
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@push('scripts')

<script>
$(function () {
    const racksData = @json($racks ?? []);
    const productOptionsUrl = @json(route('gudang-product.productOptions'));

    // Initialize AJAX Select2 for existing product picker inside Manual Stock modal (prevents loading 2,800+ options into DOM)
    function initExistingProductSelect2() {
        const $el = $('#select-existing-product');
        if (!$el.length || !$.fn.select2 || $el.hasClass('select2-hidden-accessible')) {
            return;
        }
        $el.select2({
            theme: 'bootstrap-5',
            width: '100%',
            dropdownParent: $('#manualInputModal'),
            placeholder: '-- Cari Produk Existing (Nama / SKU / Brand) --',
            allowClear: true,
            ajax: {
                url: productOptionsUrl,
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        q: params.term || '',
                        page: params.page || 1
                    };
                },
                processResults: function (data) {
                    return {
                        results: data.results || [],
                        pagination: {
                            more: Boolean(data.pagination && data.pagination.more)
                        }
                    };
                },
                cache: true
            }
        });
    }

    initExistingProductSelect2();
    $('#manualInputModal').on('shown.bs.modal', initExistingProductSelect2);

    // Inisialisasi tooltips
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        $('[data-bs-toggle="tooltip"]').tooltip();
    }

    // Modal Delete
    $(document).on('click', '.btn-delete-product', function () {
        document.getElementById('deleteProductName').textContent = this.dataset.productName;
        document.getElementById('deleteForm').action = this.dataset.productAction;

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            modal.show();
        } else {
            $('#deleteModal').modal('show');
        }
    });

    // Modal Split / Pindah Rak
    let splitCurrentRackCode = '';

    function populateSplitTargetRacks(selectedGudang) {
        const targetGudang = String(selectedGudang || '').toUpperCase().trim();
        const $rackSelect = $('#split_target_rack');
        const prevVal = $rackSelect.val();

        if ($rackSelect.hasClass('select2-hidden-accessible')) {
            $rackSelect.select2('destroy');
        }

        $rackSelect.empty().append('<option value="">-- Pilih Rak Tujuan --</option>');

        let matchedCount = 0;
        racksData.forEach(function (rack) {
            const rackGudang = String(rack.gudang || '').toUpperCase().trim();
            if (targetGudang && rackGudang !== targetGudang) {
                return;
            }
            const code = String(rack.rak_kode || '');
            const loc = rack.location ? (' - ' + rack.location) : '';
            const disabledAttr = (splitCurrentRackCode && code === splitCurrentRackCode) ? 'disabled' : '';
            const $opt = $('<option>', {
                value: code,
                text: code + loc + ' [' + (rackGudang || '-') + ']',
                disabled: !!disabledAttr
            }).attr('data-gudang', rackGudang);
            $rackSelect.append($opt);
            matchedCount++;
        });

        if (prevVal && $rackSelect.find('option[value="' + prevVal.replace(/"/g, '\\"') + '"]:not(:disabled)').length > 0) {
            $rackSelect.val(prevVal);
        } else {
            $rackSelect.val('');
        }

        $('#split_rack_count_hint').text(
            matchedCount > 0
                ? 'Tersedia ' + matchedCount + ' rak di Gudang ' + (targetGudang || 'Semua') + '.'
                : 'Belum ada rak terdaftar pada Gudang ' + targetGudang + '.'
        );

        if ($.fn.select2) {
            $rackSelect.select2({
                theme: 'bootstrap-5',
                width: '100%',
                dropdownParent: $('#splitRackModal'),
                placeholder: '-- Pilih Rak Tujuan --'
            });
        }
    }

    $(document).on('click', '.btn-split-rack', function () {
        const id = $(this).data('id');
        const itemName = $(this).data('item-name');
        const sku = $(this).data('sku');
        const currentRack = String($(this).data('current-rack') || '').trim();
        const currentGudang = String($(this).data('current-gudang') || 'JS').toUpperCase().trim();
        const currentQty = parseInt($(this).data('current-qty')) || 0;

        splitCurrentRackCode = (currentRack === '-' ? '' : currentRack);

        $('#split_source_id').val(id);
        $('#split_item_name').text(itemName);
        $('#split_sku').text('SKU: ' + sku);
        $('#split_current_rack').text(currentRack || '-');
        $('#split_current_gudang').text('Gudang ' + currentGudang);
        $('#split_current_qty').text(currentQty + ' pcs');
        $('#split_qty').attr('max', currentQty).val('');

        if ($('#split_target_gudang option[value="' + currentGudang + '"]').length === 0) {
            $('#split_target_gudang').append($('<option>', { value: currentGudang, text: 'Gudang ' + currentGudang }));
        }
        $('#split_target_gudang').val(currentGudang);
        populateSplitTargetRacks(currentGudang);

        const el = document.getElementById('splitRackModal');
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
            modal.show();
        } else {
            $('#splitRackModal').modal('show');
        }
    });

    // Filter Rak Tujuan saat Gudang Tujuan diganti (JS / SJB / RK / NEARBY)
    $('#split_target_gudang').on('change', function() {
        populateSplitTargetRacks($(this).val());
    });

    // Match gudang on target rack change
    $('#split_target_rack').on('change', function() {
        const selectedGudang = String($(this).find('option:selected').attr('data-gudang') || '').toUpperCase().trim();
        if (selectedGudang && $('#split_target_gudang option[value="' + selectedGudang + '"]').length > 0) {
            $('#split_target_gudang').val(selectedGudang);
        }
    });

    // Auto-fill when selecting existing product in manual input (supports Select2 AJAX object)
    function applySelectedProductMeta(item) {
        if (item && item.id) {
            $('#hidden_supplier_product_id').val(item.id);
            $('#manual_item_name').val(item.item_name || '');
            $('#manual_sku').val(item.sku || '');
            $('#manual_brand').val(item.brand || '');
            $('#manual_category').val(item.category || '');
            $('#manual_sub_category').val(item.sub_category || '');
            $('#manual_price').val(item.last_purchase_price || 0);
        } else {
            $('#hidden_supplier_product_id').val('');
            $('#manual_item_name').val('');
            $('#manual_sku').val('');
            $('#manual_brand').val('');
            $('#manual_category').val('');
            $('#manual_sub_category').val('');
            $('#manual_price').val('');
        }
    }

    $('#select-existing-product').on('select2:select', function (e) {
        applySelectedProductMeta(e.params && e.params.data ? e.params.data : null);
    }).on('select2:clear', function () {
        applySelectedProductMeta(null);
    }).on('change', function () {
        if (!$(this).val()) {
            applySelectedProductMeta(null);
        }
    });

    // Multi-rack rows in manual input modal
    let manualRowIndex = 0;
    const $manualRackBody = $('#manual-rack-body');
    const $manualTotalBadge = $('#manual-total-qty-badge');

    function buildManualRackOptions(selectedGudang = '', selectedRack = '') {
        let html = '<option value="">-- Pilih Rak --</option>';
        racksData.forEach(r => {
            const gudangLabel = r.gudang ? r.gudang.toUpperCase() : (r.location && ['JS', 'SJB', 'RK'].includes(r.location.toUpperCase()) ? r.location.toUpperCase() : '');
            const isSelected = (selectedRack && String(r.rak_kode) === String(selectedRack)) ? 'selected' : '';
            const locationText = r.location ? ` - ${r.location}` : '';
            const gudangBadge = gudangLabel ? ` [${gudangLabel}]` : '';
            html += `<option value="${r.rak_kode}" data-gudang="${gudangLabel}" ${isSelected}>${r.rak_kode}${gudangBadge}${locationText}</option>`;
        });
        return html;
    }

    function addManualRackRow(gudangType = 'JS', rackId = '', qty = 1) {
        const index = manualRowIndex++;
        const optionsHtml = buildManualRackOptions(gudangType, rackId);

        const trHtml = `
            <tr class="manual-rack-row" data-index="${index}">
                <td>
                    <select name="allocations[${index}][gudang_type]" class="form-select form-select-sm manual-gudang-select" required>
                        <option value="JS" ${gudangType === 'JS' ? 'selected' : ''}>Gudang JS</option>
                        <option value="SJB" ${gudangType === 'SJB' ? 'selected' : ''}>Gudang SJB</option>
                        <option value="RK" ${gudangType === 'RK' ? 'selected' : ''}>Gudang RK</option>
                    </select>
                </td>
                <td>
                    <select name="allocations[${index}][rack_id]" class="form-select form-select-sm manual-rack-select" required>
                        ${optionsHtml}
                    </select>
                </td>
                <td>
                    <input type="number" name="allocations[${index}][qty]" class="form-control form-control-sm manual-qty-input text-end" min="1" value="${qty}" required>
                </td>
                <td class="text-center align-middle">
                    <button type="button" class="btn btn-sm btn-outline-danger p-1 remove-manual-rack-btn" title="Hapus">
                        <i class="feather icon-trash-2"></i>
                    </button>
                </td>
            </tr>
        `;

        const $tr = $(trHtml);
        $manualRackBody.append($tr);

        $tr.find('.manual-rack-select').on('change', function() {
            const rackGudang = $(this).find('option:selected').attr('data-gudang');
            if (rackGudang && (rackGudang === 'JS' || rackGudang === 'SJB' || rackGudang === 'RK')) {
                $tr.find('.manual-gudang-select').val(rackGudang);
            }
        });

        $tr.find('.manual-qty-input').on('input change', function() {
            recalculateManualTotal();
        });

        $tr.find('.remove-manual-rack-btn').on('click', function() {
            if ($manualRackBody.find('.manual-rack-row').length > 1) {
                $tr.remove();
                recalculateManualTotal();
            } else {
                alert('Minimal harus ada 1 alokasi rak.');
            }
        });

        recalculateManualTotal();
    }

    function recalculateManualTotal() {
        let total = 0;
        $manualRackBody.find('.manual-qty-input').each(function() {
            total += parseInt($(this).val()) || 0;
        });
        $manualTotalBadge.text(total + ' pcs');
    }

    $('#btn-add-manual-rack').on('click', function() {
        addManualRackRow('JS', '', 1);
    });

    // Initialize 1 row in manual input modal on ready
    if ($manualRackBody.children().length === 0) {
        addManualRackRow('JS', '', 1);
    }

    // Modal open handlers
    $(document).on('click', '[data-target="#manualInputModal"], [data-bs-target="#manualInputModal"]', function (e) {
        e.preventDefault();
        const el = document.getElementById('manualInputModal');
        if (el) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const modal = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
                modal.show();
            } else if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
                $('#manualInputModal').modal('show');
            }
        }
    });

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
});
</script>

@endpush