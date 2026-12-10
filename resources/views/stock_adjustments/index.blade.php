@extends('layouts.dashboard', [
    'title' => 'Adjust Stok',
    'pageTitle' => 'Adjust Stok Persediaan',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('gudang-product.index').'">Persediaan</a></li><li class="breadcrumb-item">Adjust Stok</li>'
])

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
@endpush

@section('content')
<div class="row g-4">
    <div class="col-12">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif
    </div>

    {{-- Form Input Adjust Stok (Super Admin Only) --}}
    <div class="col-12">
        <div class="card border shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0 fw-bold text-dark">Form Adjust Stok</h5>
                    <small class="text-muted">Penyesuaian stok fisik per rak — tercatat otomatis ke Kartu Stok (Khusus Super Admin).</small>
                </div>
                <span class="badge bg-primary px-3 py-2">Super Admin Only</span>
            </div>
            <div class="card-body">
                <form action="{{ route('stock-adjustments.store') }}" method="POST" id="stock-adjust-form" class="row g-3">
                    @csrf
                    <div class="col-md-5">
                        <label for="supplier_product_id" class="form-label fw-semibold">Produk / Barang <span class="text-danger">*</span></label>
                        <select name="supplier_product_id" id="supplier_product_id" class="form-select select2-adjust @error('supplier_product_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Produk --</option>
                            @foreach($products as $p)
                                <option value="{{ $p->id }}" @selected(old('supplier_product_id') == $p->id)>
                                    {{ $p->item_name }} ({{ $p->sku ?: $p->id }})
                                </option>
                            @endforeach
                        </select>
                        <div id="product-stock-summary" class="form-text text-primary mt-1" style="display: none;"></div>
                    </div>

                    <div class="col-md-3">
                        <label for="rack_id" class="form-label fw-semibold">Lokasi Rak <span class="text-danger">*</span></label>
                        <select name="rack_id" id="rack_id" class="form-select select2-adjust @error('rack_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Rak --</option>
                            <option value="__GLOBAL__" @selected(old('rack_id') === '__GLOBAL__')>Global (Tanpa Rak / Koreksi Saldo Kartu Stok)</option>
                            @foreach($racks as $r)
                                <option value="{{ $r->rak_kode }}" @selected(old('rack_id') == $r->rak_kode)>
                                    {{ $r->rak_kode }} ({{ strtoupper($r->gudang ?: 'JS') }})
                                </option>
                            @endforeach
                        </select>
                        <div id="rack-current-qty" class="form-text text-muted mt-1">Pilih produk & rak untuk melihat stok saat ini.</div>
                    </div>

                    <div class="col-md-2">
                        <label for="adjustment_mode" class="form-label fw-semibold">Jenis Adjust <span class="text-danger">*</span></label>
                        <select name="adjustment_mode" id="adjustment_mode" class="form-select @error('adjustment_mode') is-invalid @enderror" required>
                            <option value="add" @selected(old('adjustment_mode', 'add') === 'add')>Tambah (+)</option>
                            <option value="subtract" @selected(old('adjustment_mode') === 'subtract')>Kurang (-)</option>
                            <option value="set" @selected(old('adjustment_mode') === 'set')>Set Stok Fisik (=)</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="qty" class="form-label fw-semibold">Qty <span class="text-danger">*</span></label>
                        <input type="number" name="qty" id="qty" class="form-control @error('qty') is-invalid @enderror" value="{{ old('qty', 1) }}" min="0" required>
                    </div>

                    <div class="col-md-3">
                        <label for="transaction_date" class="form-label fw-semibold">Tanggal Adjust</label>
                        <input type="date" name="transaction_date" id="transaction_date" class="form-control @error('transaction_date') is-invalid @enderror" value="{{ old('transaction_date', now()->toDateString()) }}">
                    </div>

                    <div class="col-md-7">
                        <label for="notes" class="form-label fw-semibold">Alasan / Keterangan Adjust <span class="text-danger">*</span></label>
                        <input type="text" name="notes" id="notes" class="form-control @error('notes') is-invalid @enderror" value="{{ old('notes') }}" placeholder="Contoh: Stock opname bulanan / koreksi selisih fisik rak" maxlength="500" required>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" id="btn-submit-adjust" class="btn btn-primary w-100 fw-semibold">
                            Simpan Adjust
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Riwayat Adjust Stok --}}
    <div class="col-12">
        <div class="card border shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0 fw-bold text-dark">Riwayat Adjust Stok</h5>
                    <small class="text-muted">Menampilkan {{ $adjustments->firstItem() ?? 0 }}–{{ $adjustments->lastItem() ?? 0 }} dari {{ $adjustments->total() }} penyesuaian</small>
                </div>
                <form action="{{ route('stock-adjustments.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2">
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" style="width: 220px;" placeholder="Cari produk, SKU, ref, catatan...">
                    <select name="rack_id" class="form-select form-select-sm" style="width: 150px;">
                        <option value="">Semua Rak</option>
                        @foreach($racks as $r)
                            <option value="{{ $r->rak_kode }}" @selected($rackId === $r->rak_kode)>{{ $r->rak_kode }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="start_date" value="{{ request('start_date') }}" class="form-control form-control-sm" style="width: 145px;" aria-label="Tanggal Awal">
                    <input type="date" name="end_date" value="{{ request('end_date') }}" class="form-control form-control-sm" style="width: 145px;" aria-label="Tanggal Akhir">
                    <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                    @if($search !== '' || $rackId !== '' || request('start_date') || request('end_date'))
                        <a href="{{ route('stock-adjustments.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    @endif
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>No. Referensi</th>
                                <th>Produk / SKU</th>
                                <th>Rak / Gudang</th>
                                <th class="text-end">Masuk (+)</th>
                                <th class="text-end">Keluar (-)</th>
                                <th class="text-end">Saldo Akhir</th>
                                <th>Keterangan & Operator</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($adjustments as $adj)
                                <tr>
                                    <td class="ps-3 text-nowrap">
                                        <div class="fw-semibold">{{ $adj->transaction_date ? $adj->transaction_date->format('d M Y') : '-' }}</div>
                                        <small class="text-muted">{{ $adj->transaction_date ? $adj->transaction_date->format('H:i') : '' }}</small>
                                    </td>
                                    <td class="text-nowrap">
                                        <div class="fw-bold text-dark">{{ $adj->reference_number ?: '-' }}</div>
                                        <small class="text-muted font-monospace">{{ $adj->mutation_code }}</small>
                                    </td>
                                    <td>
                                        @if($adj->supplierProduct)
                                            <a href="{{ route('stock-cards.index', ['product_id' => $adj->supplierProduct->id]) }}" class="fw-semibold text-dark text-decoration-none">
                                                {{ $adj->supplierProduct->item_name }}
                                            </a>
                                            <div class="small text-muted">{{ $adj->supplierProduct->sku ?: '-' }}</div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge bg-light text-dark border">{{ $adj->rack_id ?: 'Global' }}</span>
                                        @if($adj->gudang_type)
                                            <small class="text-muted ms-1">{{ strtoupper($adj->gudang_type) }}</small>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-success">
                                        {{ $adj->qty_in > 0 ? '+' . number_format($adj->qty_in, 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="text-end fw-bold text-danger">
                                        {{ $adj->qty_out > 0 ? '-' . number_format($adj->qty_out, 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="text-end fw-bold text-dark">
                                        {{ number_format($adj->balance, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        <div class="text-dark">{{ $adj->notes ?: '-' }}</div>
                                        <small class="text-muted">{{ $adj->user?->name ?? 'System' }}</small>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        Belum ada data penyesuaian (Adjust Stok).
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($adjustments->hasPages())
                <div class="card-footer bg-white">
                    {{ $adjustments->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && $.fn.select2) {
        $('.select2-adjust').select2({
            theme: 'bootstrap-5',
            width: '100%'
        });
    }

    let currentAllocations = [];
    const productSelect = document.getElementById('supplier_product_id');
    const rackSelect = document.getElementById('rack_id');
    const summaryEl = document.getElementById('product-stock-summary');
    const rackQtyEl = document.getElementById('rack-current-qty');
    const formEl = document.getElementById('stock-adjust-form');
    const submitBtn = document.getElementById('btn-submit-adjust');

    let currentGlobalQty = 0;

    function updateRackQtyDisplay() {
        const selectedRack = rackSelect.value;
        if (!productSelect.value || !selectedRack) {
            rackQtyEl.textContent = 'Pilih produk & rak untuk melihat stok saat ini.';
            return;
        }
        if (selectedRack === '__GLOBAL__') {
            rackQtyEl.innerHTML = 'Saldo Kartu Stok lokasi <strong>Global (Tanpa Rak)</strong> saat ini: <strong>' + currentGlobalQty + ' pcs</strong>';
            return;
        }
        const match = currentAllocations.find(a => a.rack_id === selectedRack);
        const qty = match ? parseInt(match.qty, 10) : 0;
        rackQtyEl.innerHTML = 'Stok saat ini di Rak <strong>' + selectedRack + '</strong>: <strong>' + qty + ' pcs</strong>';
    }

    function fetchProductRacks() {
        const productId = productSelect.value;
        currentAllocations = [];
        currentGlobalQty = 0;
        if (!productId) {
            summaryEl.style.display = 'none';
            updateRackQtyDisplay();
            return;
        }
        fetch('{{ route('stock-adjustments.product-racks') }}?supplier_product_id=' + encodeURIComponent(productId), {
            headers: { 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            currentAllocations = data.allocations || [];
            currentGlobalQty = parseInt(data.global_qty ?? 0, 10);
            const globalInfo = currentGlobalQty !== 0 ? ' | Global (Tanpa Rak): ' + currentGlobalQty + ' pcs' : '';
            if (currentAllocations.length > 0) {
                const parts = currentAllocations.map(a => a.rack_id + ': ' + a.qty + ' pcs');
                summaryEl.textContent = 'Total stok fisik: ' + (data.total_qty ?? 0) + ' pcs (' + parts.join(', ') + ')' + globalInfo;
            } else {
                summaryEl.textContent = 'Total stok fisik: 0 pcs (belum ada alokasi rak)' + globalInfo;
            }
            summaryEl.style.display = 'block';
            updateRackQtyDisplay();
        })
        .catch(() => {
            summaryEl.style.display = 'none';
        });
    }

    if (window.jQuery) {
        $('#supplier_product_id').on('change', fetchProductRacks);
        $('#rack_id').on('change', updateRackQtyDisplay);
    } else {
        productSelect.addEventListener('change', fetchProductRacks);
        rackSelect.addEventListener('change', updateRackQtyDisplay);
    }

    if (productSelect.value) {
        fetchProductRacks();
    }

    formEl.addEventListener('submit', function () {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';
    });
});
</script>
@endpush
