@extends('layouts.dashboard',
[
    'title' => 'Edit Barang Masuk',
    'pageTitle' => 'Barang Masuk',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('inbound.index').'">Barang Masuk</a></li><li class="breadcrumb-item">Edit Barang Masuk</li>'
])

@section('content')

<div class="row justify-content-center">
    <div class="col-xl-10 col-lg-11">
        <div class="card">

            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="mb-1">Edit Barang Masuk: {{ $inbound->id }}</h5>
                    <small class="text-muted">
                        Status:
                        <span class="font-monospace">{{ $inbound->status }}</span>
                    </small>
                </div>

                <a href="{{ route('inbound.index') }}" class="btn btn-outline-secondary btn-sm">
                    Kembali
                </a>
            </div>

            <div class="card-body">

                <x-dashboard.form-alerts />

                @if($inbound->status == 'pending' || $inbound->status == 'partial')
                    <div class="alert alert-warning border border-warning d-flex flex-wrap align-items-center justify-content-between p-3 mb-4 rounded shadow-sm">
                        <div class="me-3 mb-2 mb-md-0">
                            <h6 class="alert-heading mb-1 text-dark fw-bold">
                                <i class="feather icon-alert-circle me-1 text-warning"></i> Barang Belum Masuk ke Rak Penyimpanan
                            </h6>
                            <div class="text-muted small">
                                Form ini untuk mengedit data dokumen / faktur. Untuk <strong>menempatkan/memasukkan barang ke dalam rak gudang</strong>, klik tombol di samping:
                            </div>
                        </div>
                        <a href="{{ route('gudang-product.create', ['inbound_id' => $inbound->id]) }}" class="btn btn-primary fw-bold text-nowrap shadow-sm">
                            <i class="feather icon-box me-1"></i> Proses Masuk ke Rak &rarr;
                        </a>
                    </div>
                @endif

                <form id="editInboundForm" method="POST" action="{{ route('inbound.update', $inbound->id) }}">
                    @csrf
                    @method('PUT')

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">ID Inbound</label>
                            <input type="text"
                                   class="form-control"
                                   value="{{ $inbound->id }}"
                                   disabled>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tanggal Masuk <span class="text-danger">*</span></label>
                            <input type="date"
                                   name="received_date"
                                   class="form-control @error('received_date') is-invalid @enderror"
                                   value="{{ old('received_date', $inbound->received_date ? \Carbon\Carbon::parse($inbound->received_date)->format('Y-m-d') : '') }}"
                                   required>
                            @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Supplier <span class="text-danger">*</span></label>
                            <select name="supplier_id"
                                    class="form-select @error('supplier_id') is-invalid @enderror"
                                    required>
                                <option value="">Pilih Supplier</option>
                                @foreach($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}"
                                        {{ old('supplier_id', $inbound->supplier_id) == $supplier->id ? 'selected' : '' }}>
                                        {{ $supplier->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('supplier_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">Produk Supplier <span class="text-danger">*</span></label>
                            <select name="supplier_product_id"
                                    class="form-select @error('supplier_product_id') is-invalid @enderror"
                                    required>
                                <option value="">Pilih Produk Supplier</option>
                                @foreach($supplierProducts as $product)
                                    <option value="{{ $product->id }}"
                                        {{ old('supplier_product_id', $inbound->supplier_product_id) == $product->id ? 'selected' : '' }}>
                                        {{ $product->sku }} - {{ $product->item_name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('supplier_product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Nomor PO Supplier (Opsional)</label>
                            <select name="supplier_po_id" class="form-select @error('supplier_po_id') is-invalid @enderror">
                                <option value="">-- Tanpa PO (Pembelian Langsung) --</option>
                                @foreach($supplierPos as $po)
                                    <option value="{{ $po->id }}" {{ old('supplier_po_id', $inbound->supplier_po_id) == $po->id ? 'selected' : '' }}>
                                        {{ $po->po_number ?? $po->id }} - {{ $po->supplier->name ?? 'Supplier' }} ({{ $po->order_date }})
                                    </option>
                                @endforeach
                            </select>
                            @error('supplier_po_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">No. Invoice / Surat Jalan (Nomor Manual Supplier)</label>
                            <input type="text"
                                   name="invoice_number"
                                   class="form-control @error('invoice_number') is-invalid @enderror"
                                   placeholder="Contoh: INV-2026/07/001 atau SJ-998"
                                   value="{{ old('invoice_number', $inbound->invoice_number) }}">
                            @error('invoice_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">Nomor surat jalan atau invoice fisik yang diberikan supplier</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Qty Diterima <span class="text-danger">*</span></label>
                            <input type="number"
                                   name="qty_received"
                                   class="form-control @error('qty_received') is-invalid @enderror"
                                   value="{{ old('qty_received', $inbound->qty_received) }}"
                                   min="0"
                                   required>
                            @error('qty_received') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-4 mb-3">
                            <label class="form-label">HPP / Harga Beli Satuan (Rp)</label>
                            <input type="number"
                                   name="hpp"
                                   step="0.01"
                                   min="0"
                                   class="form-control @error('hpp') is-invalid @enderror"
                                   value="{{ old('hpp', $inbound->hpp) }}">
                            @error('hpp') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">Harga pokok per unit dari supplier</small>
                        </div>

                        <div class="col-md-4 mb-3">
                            @php
                                $selectedRack = old('direct_rack_id', $currentRackId ?? '');
                            @endphp
                            <label class="form-label fw-semibold text-primary d-flex align-items-center justify-content-between gap-2">
                                <span>
                                    <i class="feather icon-layers me-1"></i>
                                    {{ $inbound->status === 'stored' ? 'Rak Penyimpanan (Lokasi Stok)' : 'Simpan Langsung ke Rak (Opsional)' }}
                                </span>
                                @if(!empty($currentRackId))
                                    <span class="badge bg-light text-dark border fw-normal">Saat ini: {{ $currentRackId }}</span>
                                @endif
                            </label>
                            <select name="direct_rack_id" class="form-select border-primary bg-white @error('direct_rack_id') is-invalid @enderror">
                                <option value="">-- Pilih Rak Penyimpanan --</option>
                                @if(isset($racks))
                                    @foreach($racks as $rack)
                                        <option value="{{ $rack->rak_kode }}" {{ $selectedRack === $rack->rak_kode ? 'selected' : '' }}>
                                            {{ $rack->rak_kode }} - {{ $rack->location }} (Gudang {{ strtoupper($rack->gudang ?? 'JS') }})
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                            @error('direct_rack_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">
                                @if($inbound->status === 'stored')
                                    Mengubah rak akan otomatis memindahkan stok gudang & memperbarui Kartu Stok.
                                @else
                                    Pilih rak di sini jika ingin barang ini langsung tersimpan ke rak gudang saat diupdate.
                                @endif
                            </small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12 mb-3">
                            <label class="form-label">Catatan (Opsional)</label>
                            <textarea name="notes"
                                      rows="2"
                                      class="form-control @error('notes') is-invalid @enderror"
                                      placeholder="Catatan penerimaan barang (opsional)">{{ old('notes', $inbound->notes) }}</textarea>
                            @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" id="btnUpdateInbound" class="btn btn-primary">
                            Update Barang Masuk
                        </button>

                        @if($inbound->status == 'pending' || $inbound->status == 'partial')
                            <a href="{{ route('gudang-product.create', ['inbound_id' => $inbound->id]) }}" class="btn btn-success fw-semibold">
                                <i class="feather icon-box me-1"></i> Masukkan ke Rak Gudang
                            </a>
                        @endif

                        <a href="{{ route('inbound.index') }}" class="btn btn-outline-secondary">
                            Batal
                        </a>
                    </div>

                </form>

            </div>

        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('editInboundForm');
    var submitBtn = document.getElementById('btnUpdateInbound');
    if (form && submitBtn) {
        form.addEventListener('submit', function () {
            if (submitBtn.disabled) {
                return false;
            }
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...';
        });
    }
});
</script>
@endpush