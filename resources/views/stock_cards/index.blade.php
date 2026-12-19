@extends('layouts.dashboard',
[
    'title' => 'Kartu Stok',
    'pageTitle' => 'Kartu Stok Persediaan',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('gudang-product.index').'">Gudang</a></li><li class="breadcrumb-item">Kartu Stok</li>'
])

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<style>
    .kpi-card {
        border: 1px solid #e9ecef;
        border-radius: 10px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    }
    .table-stock-card th {
        font-size: 0.82rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        white-space: nowrap;
        background-color: #f8fafc;
    }
    .table-stock-card td {
        font-size: 0.88rem;
        vertical-align: middle;
    }
    .badge-soft-success {
        background-color: #e8fadf;
        color: #28a745;
        border: 1px solid rgba(40, 167, 69, 0.2);
    }
    .badge-soft-danger {
        background-color: #fde8e8;
        color: #dc3545;
        border: 1px solid rgba(220, 53, 69, 0.2);
    }
    .badge-soft-info {
        background-color: #e3f2fd;
        color: #0d6efd;
        border: 1px solid rgba(13, 110, 253, 0.2);
    }
    .badge-soft-warning {
        background-color: #fff8e1;
        color: #ff9800;
        border: 1px solid rgba(255, 152, 0, 0.2);
    }
    .select2-container--bootstrap-5 .select2-selection {
        min-height: 38px;
    }
</style>
@endpush

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="feather icon-check-circle me-2"></i> {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                <i class="feather icon-alert-triangle me-2"></i> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <!-- Card Header & Navigation Actions -->
        <div class="card shadow-sm mb-4 border-0">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-bottom pb-3 mb-3">
                    <div>
                        <h4 class="mb-1 text-dark fw-bold d-flex align-items-center">
                            <i class="feather icon-book text-primary me-2" style="font-size: 1.6rem;"></i>
                            Kartu Stok Persediaan Barang
                        </h4>
                        <p class="text-muted small mb-0">
                            Pencarian & pergerakan mutasi fisik persediaan berdasarkan <strong>Gudang</strong> dan <strong>Lokasi Rak</strong> secara kronologis.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="{{ route('stock-cards.print', request()->all()) }}" target="_blank" class="btn btn-outline-secondary btn-sm shadow-sm" title="Cetak Kartu Stok">
                            <i class="feather icon-printer me-1"></i> Cetak Kartu Stok
                        </a>
                        <a href="{{ route('stock-cards.export-excel', request()->all()) }}" class="btn btn-outline-success btn-sm shadow-sm" title="Export Excel / CSV">
                            <i class="feather icon-download me-1"></i> Export Excel
                        </a>
                        <form action="{{ route('stock-cards.recalculate') }}" method="POST" class="d-inline" onsubmit="return confirm('Hitung ulang saldo kronologis untuk data ini?')">
                            @csrf
                            @if($currentProduct)
                                <input type="hidden" name="product_id" value="{{ $currentProduct->id }}">
                            @endif
                            <button type="submit" class="btn btn-light-primary btn-sm shadow-sm" title="Sinkronkan & hitung ulang saldo berjalan">
                                <i class="feather icon-refresh-cw me-1"></i> Hitung Ulang Saldo
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Filter Form Driven by Warehouse & Rack -->
                <form action="{{ route('stock-cards.index') }}" method="GET" id="stock-card-filter-form" class="row g-3 align-items-end">
                    <!-- 1. Filter Gudang -->
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label fw-bold small text-dark mb-1">
                            <i class="feather icon-home me-1 text-primary"></i> 1. Gudang
                        </label>
                        <select name="gudang_type" id="gudang_select" class="form-select form-select-sm">
                            <option value="">Semua Gudang</option>
                            <option value="JS" {{ $gudangType === 'JS' ? 'selected' : '' }}>Gudang JS</option>
                            <option value="SJB" {{ $gudangType === 'SJB' ? 'selected' : '' }}>Gudang SJB</option>
                            <option value="RK" {{ $gudangType === 'RK' ? 'selected' : '' }}>Gudang RK</option>
                        </select>
                    </div>

                    <!-- 2. Filter Lokasi Rak -->
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label fw-bold small text-dark mb-1">
                            <i class="feather icon-layers me-1 text-primary"></i> 2. Lokasi Rak
                        </label>
                        <select name="rack_id" id="rack_select" class="form-select form-select-sm">
                            <option value="">-- Semua Rak --</option>
                            @foreach($allRacks as $r)
                                <option value="{{ $r->rak_kode }}" 
                                        data-gudang="{{ strtoupper($r->gudang ?: 'JS') }}" 
                                        {{ $rackId === $r->rak_kode ? 'selected' : '' }}>
                                    {{ $r->rak_kode }} ({{ strtoupper($r->gudang ?: 'JS') }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- 3. Filter Produk (Opsional) -->
                    <div class="col-lg-3 col-md-4">
                        <label class="form-label fw-bold small text-dark mb-1">
                            <i class="feather icon-package me-1 text-primary"></i> 3. Produk <span class="text-muted fw-normal">(Opsional)</span>
                        </label>
                        <select name="product_id" id="product_select" class="form-select select2-products">
                            <option value="">-- Semua Produk (Tampilkan Semua) --</option>
                            @if($rackId && isset($productsInRack) && $productsInRack->isNotEmpty())
                                <optgroup label="Produk di Rak {{ $rackId }} ({{ $productsInRack->count() }})">
                                    @foreach($productsInRack as $p)
                                        <option value="{{ $p->id }}" {{ $currentProduct && $currentProduct->id === $p->id ? 'selected' : '' }}>
                                            {{ $p->item_name }} ({{ $p->sku ?: 'No SKU' }}) [{{ $p->current_rack_qty ?? 0 }} pcs]
                                        </option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="Produk Lainnya">
                                    @foreach($allProducts as $p)
                                        @if(!$productsInRack->contains('id', $p->id))
                                            <option value="{{ $p->id }}" {{ $currentProduct && $currentProduct->id === $p->id ? 'selected' : '' }}>
                                                {{ $p->item_name }} ({{ $p->sku ?: 'No SKU' }}) {{ $p->brand ? '• ' . $p->brand : '' }}
                                            </option>
                                        @endif
                                    @endforeach
                                </optgroup>
                            @else
                                @foreach($allProducts as $p)
                                    <option value="{{ $p->id }}" {{ $currentProduct && $currentProduct->id === $p->id ? 'selected' : '' }}>
                                        {{ $p->item_name }} ({{ $p->sku ?: 'No SKU' }}) {{ $p->brand ? '• ' . $p->brand : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <!-- 4. Tipe Mutasi -->
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label fw-bold small text-dark mb-1">
                            <i class="feather icon-filter me-1 text-primary"></i> 4. Tipe Mutasi
                        </label>
                        <select name="mutation_type" class="form-select form-select-sm">
                            <option value="">Semua Mutasi</option>
                            <option value="initial_stock" {{ $mutationType === 'initial_stock' ? 'selected' : '' }}>Saldo Awal</option>
                            <option value="inbound" {{ $mutationType === 'inbound' ? 'selected' : '' }}>Barang Masuk (Inbound)</option>
                            <option value="outbound" {{ $mutationType === 'outbound' ? 'selected' : '' }}>Barang Keluar (Outbound)</option>
                            <option value="transfer" {{ $mutationType === 'transfer' ? 'selected' : '' }}>Pindah Rak (Transfer)</option>
                            <option value="adjustment" {{ $mutationType === 'adjustment' ? 'selected' : '' }}>Penyesuaian (Adjustment)</option>
                            <option value="return" {{ $mutationType === 'return' ? 'selected' : '' }}>Retur</option>
                        </select>
                    </div>

                    <!-- 5. Date Range & Action Buttons -->
                    <div class="col-lg-3 col-md-8">
                        <label class="form-label fw-bold small text-dark mb-1">
                            <i class="feather icon-calendar me-1 text-primary"></i> 5. Periode Tanggal
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="date" name="start_date" class="form-control" value="{{ $startDate->format('Y-m-d') }}" title="Dari Tanggal">
                            <span class="input-group-text px-1 bg-light">-</span>
                            <input type="date" name="end_date" class="form-control" value="{{ $endDate->format('Y-m-d') }}" title="Sampai Tanggal">
                            <button type="submit" class="btn btn-primary" title="Terapkan Filter">
                                <i class="feather icon-search"></i>
                            </button>
                            <a href="{{ route('stock-cards.index') }}" class="btn btn-light-secondary" title="Reset Semua Filter">
                                <i class="feather icon-rotate-ccw"></i>
                            </a>
                        </div>
                    </div>

                    <!-- Quick Click Rak Pills (Alur Cepat Pilih Rak Langsung Muncul di Bawah) -->
                    <div class="col-12 mt-2 pt-2 border-top">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="small fw-bold text-dark"><i class="feather icon-layers me-1 text-primary"></i> Pilih Cepat Rak:</span>
                            @foreach($allRacks->take(12) as $quickR)
                                <a href="{{ route('stock-cards.index', array_merge(request()->except(['page', 'product_id']), ['rack_id' => $quickR->rak_kode, 'gudang_type' => strtoupper($quickR->gudang ?: 'JS')])) }}"
                                   class="badge {{ $rackId === $quickR->rak_kode ? 'bg-primary text-white shadow-sm' : 'bg-white text-dark border' }} text-decoration-none py-1 px-2"
                                   title="Klik untuk langsung memuat mutasi rak {{ $quickR->rak_kode }} (Gudang {{ strtoupper($quickR->gudang ?: 'JS') }})">
                                    {{ $quickR->rak_kode }}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    @if($rackId)
                        <!-- Dynamic Rack Products Chips -->
                        <div class="col-12 mt-1">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-primary fs-6"><i class="feather icon-layers me-1"></i> Rak: {{ $rackId }}</span>
                                <span class="small fw-bold text-dark">Barang Tersimpan di Rak Ini:</span>
                                <a href="{{ route('stock-cards.index', array_merge(request()->except(['page', 'product_id']), ['rack_id' => $rackId])) }}" 
                                   class="badge {{ empty($productId) ? 'bg-success text-white shadow-sm' : 'bg-white text-dark border' }} text-decoration-none py-2 px-3">
                                    <i class="feather icon-grid me-1"></i> Semua Barang di Rak Ini
                                </a>
                                @if(isset($productsInRack) && $productsInRack->count() > 0)
                                    @foreach($productsInRack as $pRack)
                                        <a href="{{ route('stock-cards.index', array_merge(request()->except(['page']), ['product_id' => $pRack->id, 'rack_id' => $rackId])) }}" 
                                           class="badge {{ $currentProduct && $currentProduct->id === $pRack->id ? 'bg-success text-white shadow-sm' : 'bg-white text-dark border' }} text-decoration-none py-2 px-3"
                                           title="Klik untuk memfilter kartu stok {{ $pRack->item_name }} di rak ini">
                                            <i class="feather icon-package me-1"></i> {{ $pRack->item_name }} 
                                            <span class="badge bg-dark ms-1">{{ $pRack->current_rack_qty ?? 0 }} pcs</span>
                                        </a>
                                    @endforeach
                                @else
                                    <span class="badge bg-light-warning text-dark border py-2 px-3">
                                        <i class="feather icon-alert-circle me-1 text-warning"></i> Belum ada produk tersimpan di rak {{ $rackId }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        <!-- Banner Informasi Sesuai Filter Terpilih -->
        @if($currentProduct)
            <!-- Banner Produk Spesifik -->
            <div class="card shadow-sm mb-4 border-0 bg-light-primary border-start border-4 border-primary">
                <div class="card-body p-3">
                    <div class="row align-items-center">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-primary fs-6">{{ $currentProduct->sku ?: 'No SKU' }}</span>
                                <h5 class="fw-bold mb-0 text-dark">{{ $currentProduct->item_name }}</h5>
                            </div>
                            <div class="text-muted small">
                                <span>Kategori: <b>{{ $currentProduct->category ?: '-' }}</b></span> • 
                                <span>Sub Kategori: <b>{{ $currentProduct->sub_category ?: '-' }}</b></span> • 
                                <span>Brand: <b>{{ $currentProduct->brand ?: '-' }}</b></span> • 
                                <span>Supplier: <b>{{ $currentProduct->supplier?->name ?: 'Umum' }}</b></span>
                            </div>
                        </div>
                        <div class="col-md-5 text-md-end mt-2 mt-md-0">
                            <div class="small text-muted mb-1">Total Stok Fisik Saat Ini:</div>
                            <div class="d-flex align-items-center justify-content-md-end gap-2 flex-wrap">
                                <span class="badge bg-dark fs-6 px-3 py-2">{{ number_format($currentPhysicalStock) }} {{ $currentProduct->unit ?: 'pcs' }} (Di Rak)</span>
                                @if(($totalPendingQty ?? 0) > 0)
                                    <span class="badge bg-warning text-dark fs-6 px-3 py-2" title="Barang sudah masuk gudang tetapi belum dialokasikan ke rak">
                                        +{{ number_format($totalPendingQty) }} {{ $currentProduct->unit ?: 'pcs' }} Pending (Belum di Rak)
                                    </span>
                                @endif
                                @foreach($rackAllocations as $alloc)
                                    <span class="badge bg-white text-dark border shadow-sm">
                                        <i class="feather icon-inbox text-primary me-1"></i> {{ $alloc->rack_id ?: 'Unassigned' }}: <b>{{ $alloc->qty }}</b>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @elseif($currentRack)
            <!-- Banner Rak Terpilih -->
            <div class="card shadow-sm mb-4 border-0 bg-light-info border-start border-4 border-info">
                <div class="card-body p-3">
                    <div class="row align-items-center">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-info text-white fs-6">LOKASI RAK: {{ $currentRack->rak_kode }}</span>
                                <h5 class="fw-bold mb-0 text-dark">Gudang {{ strtoupper($currentRack->gudang ?: 'JS') }}</h5>
                            </div>
                            <div class="text-muted small">
                                <span>Deskripsi Lokasi: <b>{{ $currentRack->location ?: '-' }}</b></span> • 
                                <span>Jumlah Variasi Barang di Rak: <b>{{ $productsInRack->count() }} item</b></span>
                            </div>
                        </div>
                        <div class="col-md-5 text-md-end mt-2 mt-md-0">
                            <div class="small text-muted mb-1">Total Kuantitas Fisik di Rak Ini:</div>
                            <div class="d-flex align-items-center justify-content-md-end gap-2">
                                <span class="badge bg-dark fs-6 px-3 py-2">{{ number_format($currentPhysicalStock) }} pcs</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @elseif(!empty($gudangType))
            <!-- Banner Gudang Terpilih -->
            <div class="card shadow-sm mb-4 border-0 bg-light-warning border-start border-4 border-warning">
                <div class="card-body p-3">
                    <div class="row align-items-center">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-warning text-dark fs-6">GUDANG {{ $gudangType }}</span>
                                <h5 class="fw-bold mb-0 text-dark">Seluruh Rak di Gudang {{ $gudangType }}</h5>
                            </div>
                            <div class="text-muted small">
                                Menampilkan pergerakan mutasi barang yang tersimpan di seluruh rak Gudang {{ $gudangType }}.
                            </div>
                        </div>
                        <div class="col-md-5 text-md-end mt-2 mt-md-0">
                            <div class="small text-muted mb-1">Total Stok Fisik Gudang {{ $gudangType }}:</div>
                            <div class="d-flex align-items-center justify-content-md-end gap-2">
                                <span class="badge bg-dark fs-6 px-3 py-2">{{ number_format($currentPhysicalStock) }} pcs</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @else
            <!-- Banner Global -->
            <div class="card shadow-sm mb-4 border-0 bg-light border-start border-4 border-secondary">
                <div class="card-body p-3">
                    <div class="row align-items-center">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-secondary fs-6">SEMUA GUDANG</span>
                                <h5 class="fw-bold mb-0 text-dark">Mutasi Global Seluruh Gudang & Rak</h5>
                            </div>
                            <div class="text-muted small">
                                Menampilkan kartu stok persediaan terintegrasi (Gudang JS, Gudang SJB, & Gudang RK).
                            </div>
                        </div>
                        <div class="col-md-5 text-md-end mt-2 mt-md-0">
                            <div class="small text-muted mb-1">Total Fisik Seluruh Gudang:</div>
                            <div class="d-flex align-items-center justify-content-md-end gap-2 flex-wrap">
                                <span class="badge bg-dark fs-6 px-3 py-2">{{ number_format($currentPhysicalStock) }} pcs (Di Rak)</span>
                                @if(($totalPendingQty ?? 0) > 0)
                                    <span class="badge bg-warning text-dark fs-6 px-3 py-2" title="Barang sudah masuk gudang tetapi belum dialokasikan ke rak">
                                        +{{ number_format($totalPendingQty) }} pcs Pending (Belum di Rak)
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <!-- 1. Saldo Awal -->
            <div class="col-xl-3 col-sm-6">
                <div class="card kpi-card bg-white shadow-sm p-3 h-100 border-start border-4 border-secondary">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Saldo Awal Periode</span>
                        <span class="badge bg-light text-secondary rounded-pill px-2 py-1"><i class="feather icon-rewind"></i></span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold {{ $saldoAwalQty < 0 ? 'text-danger' : 'text-dark' }} mb-0">{{ number_format($saldoAwalQty) }}</h3>
                        <span class="text-muted small">{{ $currentProduct?->unit ?: 'pcs' }}</span>
                    </div>
                    <div class="text-muted small mt-2">
                        Nilai: <b class="{{ $saldoAwalValue < 0 ? 'text-danger' : '' }}">{{ $saldoAwalValue < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($saldoAwalValue), 0, ',', '.') }}</b>
                    </div>
                </div>
            </div>

            <!-- 2. Total Masuk -->
            <div class="col-xl-3 col-sm-6">
                <div class="card kpi-card bg-white shadow-sm p-3 h-100 border-start border-4 border-success">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Total Barang Masuk (+)</span>
                        <span class="badge bg-light-success text-success rounded-pill px-2 py-1"><i class="feather icon-arrow-down-left"></i></span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold text-success mb-0">+{{ number_format($totalMasukPeriode) }}</h3>
                        <span class="text-muted small">{{ $currentProduct?->unit ?: 'pcs' }}</span>
                    </div>
                    <div class="text-muted small mt-2">
                        Nilai: <b>Rp {{ number_format($totalNilaiMasuk, 0, ',', '.') }}</b>
                    </div>
                </div>
            </div>

            <!-- 3. Total Keluar -->
            <div class="col-xl-3 col-sm-6">
                <div class="card kpi-card bg-white shadow-sm p-3 h-100 border-start border-4 border-danger">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Total Barang Keluar (-)</span>
                        <span class="badge bg-light-danger text-danger rounded-pill px-2 py-1"><i class="feather icon-arrow-up-right"></i></span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold text-danger mb-0">-{{ number_format($totalKeluarPeriode) }}</h3>
                        <span class="text-muted small">{{ $currentProduct?->unit ?: 'pcs' }}</span>
                    </div>
                    <div class="text-muted small mt-2">
                        Nilai: <b>Rp {{ number_format($totalNilaiKeluar, 0, ',', '.') }}</b>
                    </div>
                </div>
            </div>

            <!-- 4. Saldo Akhir -->
            <div class="col-xl-3 col-sm-6">
                <div class="card kpi-card bg-white shadow-sm p-3 h-100 border-start border-4 border-primary">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Saldo Akhir Periode</span>
                        <span class="badge bg-light-primary text-primary rounded-pill px-2 py-1"><i class="feather icon-check-circle"></i></span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2">
                        <h3 class="fw-bold {{ $saldoAkhirPeriode < 0 ? 'text-danger' : 'text-primary' }} mb-0">{{ number_format($saldoAkhirPeriode) }}</h3>
                        <span class="text-muted small">{{ $currentProduct?->unit ?: 'pcs' }}</span>
                    </div>
                    <div class="text-muted small mt-2">
                        Total Valuasi: <b class="{{ $totalValuasiSaldo < 0 ? 'text-danger' : 'text-primary' }}">{{ $totalValuasiSaldo < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($totalValuasiSaldo), 0, ',', '.') }}</b>
                    </div>
                    @if(($totalPendingQty ?? 0) > 0)
                        <div class="small mt-1 fw-semibold text-warning">
                            +{{ number_format($totalPendingQty) }} Pending belum di rak (Total: {{ number_format($saldoAkhirPeriode + $totalPendingQty) }})
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if(isset($pendingInbounds) && $pendingInbounds->isNotEmpty())
            <!-- Panel Stok Pending (Barang Masuk Belum Dialokasikan ke Rak) -->
            <div class="card shadow-sm border border-warning mb-4">
                <div class="card-header bg-warning bg-opacity-25 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold text-dark d-flex align-items-center">
                            <i class="feather icon-clock text-warning me-2"></i>
                            Stok Pending — Barang Sudah Masuk Gudang (Belum Masuk Rak)
                        </h6>
                        <small class="text-dark">
                            Barang di bawah <strong>sudah fisik masuk gudang</strong> tetapi belum dialokasikan ke rak, sehingga belum masuk saldo rak berjalan. Klik <strong>Masuk Rak</strong> untuk mengalokasikannya.
                        </small>
                    </div>
                    <span class="badge bg-warning text-dark fs-6 px-3 py-2">
                        {{ $pendingInbounds->count() }} Dokumen &bull; +{{ number_format($totalPendingQty ?? 0) }} qty Pending
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th style="width: 110px;">Tgl Masuk</th>
                                <th>Barang &amp; SKU</th>
                                <th style="width: 150px;">No. Dokumen / PO</th>
                                <th style="width: 120px;">Status</th>
                                <th class="text-end" style="width: 120px;">Qty Pending (+)</th>
                                <th class="text-end" style="width: 130px;">Estimasi Nilai</th>
                                <th>PIC &amp; Catatan</th>
                                <th class="text-end" style="width: 115px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pendingInbounds as $pinb)
                                <tr class="table-warning bg-opacity-10">
                                    <td class="small fw-semibold">{{ $pinb->received_date ? \Carbon\Carbon::parse($pinb->received_date)->format('d/m/Y') : '-' }}</td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $pinb->supplierProduct->item_name ?? '-' }}</div>
                                        <small class="text-muted font-monospace">{{ $pinb->supplierProduct->sku ?? $pinb->supplier_product_id }}</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace">{{ $pinb->resolved_ref ?? $pinb->id }}</span>
                                        <div class="small text-muted font-monospace">{{ $pinb->id }}</div>
                                    </td>
                                    <td>
                                        @if($pinb->status === 'partial')
                                            <span class="badge bg-info text-white">Partial ({{ (int) $pinb->qty_allocated }}/{{ (int) $pinb->qty_received }})</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-warning">+{{ number_format($pinb->pending_qty ?? $pinb->remaining_qty) }} {{ $pinb->supplierProduct->unit ?? 'pcs' }}</td>
                                    <td class="text-end small fw-semibold text-dark">Rp {{ number_format((float) ($pinb->pending_total_value ?? 0), 0, ',', '.') }}</td>
                                    <td class="small text-muted">
                                        <div>{{ $pinb->notes ?: 'Menunggu alokasi rak gudang' }}</div>
                                        @if($pinb->pic_display_name !== '-')
                                            <div><i class="feather icon-user me-1"></i>{{ $pinb->pic_display_name }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('gudang-product.create', ['inbound_id' => $pinb->id]) }}" class="btn btn-xs btn-primary py-1 px-2 text-nowrap fw-semibold">
                                            <i class="feather icon-box me-1"></i>Masuk Rak
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Main Stock Card Table -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center">
                    <i class="feather icon-list text-primary me-2"></i> Rincian Kronologis Mutasi Stok
                </h6>
                <small class="text-muted">
                    Periode: <b>{{ $startDate->format('d/m/Y') }}</b> s/d <b>{{ $endDate->format('d/m/Y') }}</b>
                    @if($gudangType) | Gudang: <span class="badge bg-secondary text-white">{{ $gudangType }}</span> @endif
                    @if($rackId) | Rak: <span class="badge bg-info text-white">{{ $rackId }}</span> @endif
                    @if($currentProduct) | Produk: <span class="badge bg-primary text-white">{{ $currentProduct->sku ?: $currentProduct->item_name }}</span> @endif
                </small>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-stock-card align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 50px;">No</th>
                            <th style="width: 130px;">Tanggal & Waktu</th>
                            <th style="min-width: 170px;">Barang / SKU</th>
                            <th style="width: 140px;">No Dokumen / Ref</th>
                            <th style="width: 120px;">Tipe Mutasi</th>
                            <th style="width: 110px;">Lokasi Gudang / Rak</th>
                            <th class="text-end text-success" style="width: 95px;">Masuk (+)</th>
                            <th class="text-end text-danger" style="width: 95px;">Keluar (-)</th>
                            <th class="text-end fw-bold text-primary" style="width: 105px;">Saldo Akhir</th>
                            <th class="text-end" style="width: 110px;">HPP Satuan</th>
                            <th class="text-end" style="width: 120px;">Total Transaksi</th>
                            <th class="text-end" style="width: 130px;">Valuasi Saldo</th>
                            <th style="min-width: 160px;">Keterangan & Operator</th>
                            @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                <th class="text-center" style="width: 75px;">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Saldo Awal Row if on Page 1 -->
                        @if($mutations->currentPage() === 1)
                            <tr class="table-light">
                                <td class="text-center text-muted fw-bold">-</td>
                                <td class="fw-semibold text-muted">{{ $startDate->format('d M Y') }}</td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        {{ $currentProduct ? ($currentProduct->item_name . ' (' . ($currentProduct->sku ?: '-') . ')') : 'Saldo Awal Periode Terpilih' }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">SALDO AWAL</span>
                                </td>
                                <td>
                                    <span class="badge bg-secondary text-white">Saldo Awal</span>
                                </td>
                                <td class="text-muted small">
                                    {{ $rackId ? 'Rak ' . $rackId : ($gudangType ? 'Gudang ' . $gudangType : 'Semua Lokasi') }}
                                </td>
                                <td class="text-end text-muted">-</td>
                                <td class="text-end text-muted">-</td>
                                <td class="text-end fw-bold {{ $saldoAwalQty < 0 ? 'text-danger' : 'text-dark' }} fs-6">{{ number_format($saldoAwalQty) }}</td>
                                <td class="text-end text-muted">{{ $currentProduct ? ('Rp ' . number_format($unitCost, 0, ',', '.')) : '-' }}</td>
                                <td class="text-end text-muted">-</td>
                                <td class="text-end fw-semibold {{ $saldoAwalValue < 0 ? 'text-danger' : 'text-dark' }}">{{ $saldoAwalValue < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($saldoAwalValue), 0, ',', '.') }}</td>
                                <td class="text-muted small">Saldo Awal sebelum {{ $startDate->format('d/m/Y') }}</td>
                                @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                    <td></td>
                                @endif
                            </tr>
                        @endif

                        @forelse($mutations as $idx => $m)
                            <tr>
                                <td class="text-center text-muted">{{ $mutations->firstItem() + $idx }}</td>
                                <td class="text-nowrap">
                                    <div class="fw-semibold text-dark">{{ $m->transaction_date ? $m->transaction_date->format('d M Y') : '-' }}</div>
                                    <small class="text-muted">{{ $m->transaction_date ? $m->transaction_date->format('H:i') : '' }}</small>
                                </td>
                                <td>
                                    @if($m->supplierProduct)
                                        <div class="fw-bold text-dark text-truncate" style="max-width: 220px;" title="{{ $m->supplierProduct->item_name }}">
                                            <a href="{{ route('stock-cards.index', ['product_id' => $m->supplierProduct->id, 'gudang_type' => $gudangType, 'rack_id' => $rackId]) }}" class="text-decoration-none text-dark">
                                                {{ $m->supplierProduct->item_name }}
                                            </a>
                                        </div>
                                        <small class="badge bg-light text-secondary border font-monospace">{{ $m->supplierProduct->sku ?: 'No SKU' }}</small>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">{{ $m->reference_number ?: '-' }}</div>
                                    <small class="text-muted font-monospace" style="font-size: 0.72rem;">{{ $m->mutation_code }}</small>
                                </td>
                                <td>
                                    @php $badge = $m->type_badge; @endphp
                                    <span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                                </td>
                                <td>
                                    @if($m->rack_id)
                                        <span class="badge bg-light text-dark border">
                                            <i class="feather icon-inbox text-primary me-1"></i>{{ $m->rack_id }}
                                        </span>
                                    @else
                                        <span class="text-muted small">Global</span>
                                    @endif
                                    @if($m->gudang_type)
                                        <small class="badge bg-white text-secondary border ms-1">{{ $m->gudang_type }}</small>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if($m->qty_in > 0)
                                        <span class="fw-bold text-success">+{{ number_format($m->qty_in) }}</span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if($m->qty_out > 0)
                                        <span class="fw-bold text-danger">-{{ number_format($m->qty_out) }}</span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                @php
                                    $rowBalance = (int) ($m->calculated_balance ?? $m->balance);
                                    $rowBalanceVal = (float) ($m->calculated_balance_value ?? $m->balance_value);
                                @endphp
                                <td class="text-end fw-bold {{ $rowBalance < 0 ? 'text-danger' : 'text-primary' }} fs-6">
                                    {{ number_format($rowBalance) }}
                                </td>
                                <td class="text-end text-muted small">
                                    Rp {{ number_format($m->unit_cost ?: $unitCost, 0, ',', '.') }}
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($m->qty_in > 0 && $m->qty_out == 0)
                                        <span class="fw-semibold text-success">+Rp {{ number_format($m->total_cost, 0, ',', '.') }}</span>
                                    @elseif($m->qty_out > 0 && $m->qty_in == 0)
                                        <span class="fw-semibold text-danger">-Rp {{ number_format($m->total_cost, 0, ',', '.') }}</span>
                                    @else
                                        <span class="text-muted">Rp {{ number_format($m->total_cost, 0, ',', '.') }}</span>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold {{ $rowBalanceVal < 0 ? 'text-danger' : 'text-dark' }} text-nowrap">
                                    {{ $rowBalanceVal < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($rowBalanceVal), 0, ',', '.') }}
                                </td>
                                <td>
                                    <div class="text-truncate" style="max-width: 250px;" title="{{ $m->notes }}">
                                        {{ $m->notes ?: '-' }}
                                    </div>
                                    @if($m->user)
                                        <small class="text-muted"><i class="feather icon-user me-1"></i>{{ $m->user->name }}</small>
                                    @endif
                                </td>
                                @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                    <td class="text-center">
                                        <form action="{{ route('stock-cards.mutations.destroy', $m->id) }}"
                                              method="POST"
                                              class="d-inline"
                                              onsubmit="return confirm('Hapus mutasi {{ $m->reference_number ?: $m->mutation_code }}? Saldo berjalan Kartu Stok akan otomatis dihitung ulang.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="btn btn-xs btn-outline-danger py-0 px-1"
                                                    title="Hapus Mutasi (Khusus Super Admin)">
                                                <i class="feather icon-trash-2"></i>
                                            </button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            @if(empty($pendingInbounds) || $pendingInbounds->isEmpty())
                                <tr>
                                    <td colspan="{{ auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN ? 14 : 13 }}" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="feather icon-inbox text-secondary" style="font-size: 3rem;"></i>
                                            <p class="mt-2 mb-1 fw-bold">Belum ada catatan mutasi transaksi pada periode ini.</p>
                                            <small>Saldo awal barang/lokasi pada periode ini tetap tercatat dan aman.</small>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforelse

                        {{-- Tampilkan baris Stok Pending (Belum Masuk Rak) di akhir tabel Kartu Stok --}}
                        @if(isset($pendingInbounds) && $pendingInbounds->isNotEmpty() && $mutations->currentPage() === $mutations->lastPage())
                            @foreach($pendingInbounds as $pinb)
                                <tr class="table-warning">
                                    <td class="text-center fw-bold text-warning">P</td>
                                    <td class="small fw-semibold">
                                        {{ $pinb->received_date ? \Carbon\Carbon::parse($pinb->received_date)->format('d M Y') : '-' }}
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $pinb->supplierProduct->item_name ?? '-' }}</div>
                                        <small class="text-muted font-monospace">{{ $pinb->supplierProduct->sku ?? $pinb->supplier_product_id }}</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-white text-dark border font-monospace">{{ $pinb->resolved_ref ?? $pinb->id }}</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-warning text-dark">Pending (Belum di Rak)</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">Belum di Rak</span>
                                    </td>
                                    <td class="text-end fw-bold text-warning">+{{ number_format($pinb->pending_qty ?? $pinb->remaining_qty) }}</td>
                                    <td class="text-end text-muted">-</td>
                                    <td class="text-end small text-muted fst-italic">Belum di rak</td>
                                    <td class="text-end text-muted small">Rp {{ number_format((float) ($pinb->pending_unit_cost ?? 0), 0, ',', '.') }}</td>
                                    <td class="text-end small fw-semibold text-dark text-nowrap">Rp {{ number_format((float) ($pinb->pending_total_value ?? 0), 0, ',', '.') }}</td>
                                    <td class="text-end text-muted small">-</td>
                                    <td class="small">
                                        <div>Barang sudah masuk ({{ $pinb->id }}), menunggu alokasi rak.</div>
                                        <a href="{{ route('gudang-product.create', ['inbound_id' => $pinb->id]) }}" class="text-primary fw-semibold text-decoration-none">
                                            <i class="feather icon-box me-1"></i>Masuk Rak Sekarang
                                        </a>
                                    </td>
                                    @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                        <td class="text-center text-muted small">-</td>
                                    @endif
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="6" class="text-end fw-bold">TOTAL MUTASI PERIODE INI:</th>
                            <th class="text-end text-success fw-bold">+{{ number_format($totalMasukPeriode) }}</th>
                            <th class="text-end text-danger fw-bold">-{{ number_format($totalKeluarPeriode) }}</th>
                            <th class="text-end {{ $saldoAkhirPeriode < 0 ? 'text-danger' : 'text-primary' }} fw-bold fs-6">{{ number_format($saldoAkhirPeriode) }}</th>
                            <th></th>
                            <th class="text-end text-nowrap">
                                <div class="text-success fw-bold small">+Rp {{ number_format($totalNilaiMasuk, 0, ',', '.') }}</div>
                                <div class="text-danger fw-bold small">-Rp {{ number_format($totalNilaiKeluar, 0, ',', '.') }}</div>
                            </th>
                            <th class="text-end {{ $totalValuasiSaldo < 0 ? 'text-danger' : 'text-primary' }} fw-bold text-nowrap">{{ $totalValuasiSaldo < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($totalValuasiSaldo), 0, ',', '.') }}</th>
                            <th></th>
                            @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                <th></th>
                            @endif
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if($mutations->hasPages())
                <div class="card-footer bg-white border-top py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <small class="text-muted">
                            Menampilkan {{ $mutations->firstItem() }} s/d {{ $mutations->lastItem() }} dari total {{ $mutations->total() }} mutasi
                        </small>
                        <div>
                            {{ $mutations->links() }}
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        // Initialize Select2 on product dropdown
        const productSelect = $('.select2-products').select2({
            theme: 'bootstrap-5',
            placeholder: '-- Semua Produk (Tampilkan Semua) --',
            allowClear: true,
            width: '100%'
        });

        // Store original racks list
        const rackSelect = $('#rack_select');
        const allRackOptions = rackSelect.find('option').clone();

        function filterRacksByGudang(gudangVal, keepSelected) {
            const currentSelected = keepSelected ? rackSelect.val() : '';
            rackSelect.empty();

            allRackOptions.each(function() {
                const optVal = $(this).val();
                const optGudang = $(this).data('gudang');

                if (optVal === '' || !gudangVal || optGudang === gudangVal) {
                    rackSelect.append($(this).clone());
                }
            });

            if (currentSelected && rackSelect.find('option[value="' + currentSelected + '"]').length > 0) {
                rackSelect.val(currentSelected);
            } else {
                rackSelect.val('');
            }
        }

        // Apply initial filter if Gudang already selected
        const initialGudang = $('#gudang_select').val();
        if (initialGudang) {
            filterRacksByGudang(initialGudang, true);
        }

        // When Gudang changes
        $('#gudang_select').on('change', function() {
            const selectedGudang = $(this).val();
            filterRacksByGudang(selectedGudang, false);
        });

        // When user selects / changes a Rak, immediately display products & transactions below
        $('#rack_select').on('change', function() {
            const selectedRack = $(this).val();

            // Sync gudang dropdown if rack is chosen
            const selectedOpt = $(this).find('option:selected');
            const rackGudang = selectedOpt.data('gudang');
            if (rackGudang && !$('#gudang_select').val()) {
                $('#gudang_select').val(rackGudang);
            }

            // Alur disederhanakan: Pilih rak langsung memuat mutasi dan produk di bawah
            $('#stock-card-filter-form').submit();
        });
    });
</script>
@endpush
