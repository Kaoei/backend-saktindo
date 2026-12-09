@extends('layouts.dashboard', [
    'title' => 'Riwayat Pembelian',
    'pageTitle' => 'Supplier',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('suppliers.index').'">Supplier</a></li><li class="breadcrumb-item">Riwayat Pembelian</li>',
])

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
@endpush

@section('content')
@php
    $hasActiveFilter = ($startDate ?? '') !== '' || ($endDate ?? '') !== '' || ($itemName ?? '') !== '' || ($supplierId ?? '') !== '';
@endphp

<div class="row g-3">
    {{-- KPI Summary Bar --}}
    <div class="col-md-4">
        <div class="card border shadow-sm mb-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold text-uppercase">Total Item Pembelian</div>
                <div class="fs-4 fw-bold text-dark mt-1">{{ number_format($summary['total_transactions'] ?? 0) }} <span class="fs-6 fw-normal text-muted">baris</span></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border shadow-sm mb-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold text-uppercase">Total Qty Dibeli</div>
                <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($summary['total_qty'] ?? 0, 0, ',', '.') }} <span class="fs-6 fw-normal text-muted">pcs</span></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border shadow-sm mb-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold text-uppercase">Total Nilai Pembelian</div>
                <div class="fs-4 fw-bold text-success mt-1">Rp {{ number_format($summary['total_amount'] ?? 0, 0, ',', '.') }}</div>
            </div>
        </div>
    </div>

    {{-- Filter Card: Periode, Nama Barang, Nama Supplier --}}
    <div class="col-12">
        <div class="card border shadow-sm mb-0">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('suppliers.purchases') }}" id="purchase-filter-form" class="row g-3 align-items-end">
                    <div class="col-sm-6 col-lg-2">
                        <label for="filter-start-date" class="form-label small fw-semibold text-dark mb-1">Periode Awal</label>
                        <input type="date" id="filter-start-date" name="start_date" value="{{ $startDate ?? '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="filter-end-date" class="form-label small fw-semibold text-dark mb-1">Periode Akhir</label>
                        <input type="date" id="filter-end-date" name="end_date" value="{{ $endDate ?? '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="filter-item-name" class="form-label small fw-semibold text-dark mb-1">Nama Barang / SKU</label>
                        <input type="text" id="filter-item-name" name="item_name" value="{{ $itemName ?? '' }}"
                               list="purchase-product-options"
                               class="form-control form-control-sm"
                               placeholder="Ketik nama barang atau SKU...">
                        <datalist id="purchase-product-options">
                            @foreach($productOptions as $prod)
                                <option value="{{ $prod->item_name }}">{{ $prod->sku ? $prod->sku . ' — ' . $prod->item_name : $prod->item_name }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="filter-supplier-id" class="form-label small fw-semibold text-dark mb-1">Nama Supplier</label>
                        <select id="filter-supplier-id" name="supplier_id" class="form-select form-select-sm select2-supplier">
                            <option value="">-- Semua Supplier --</option>
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected(($supplierId ?? '') === $sup->id)>
                                    {{ $sup->name }} ({{ $sup->id }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                            <i class="feather icon-filter me-1"></i> Filter
                        </button>
                        @if($hasActiveFilter)
                            <a href="{{ route('suppliers.purchases') }}" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Main Table Card --}}
    <div class="col-12">
        <div class="card border shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="mb-0 fw-bold text-dark">Riwayat Pembelian</h5>
                    <small class="text-muted">Otomatis terintegrasi dengan Purchase Order (PO), Barang Masuk, dan input manual.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-light-primary text-primary px-2 py-1">{{ number_format($purchaseHistories->total()) }} transaksi</span>
                    @if(auth()->user()?->hasPermission('suppliers.create'))
                        <a href="{{ route('suppliers.purchases.create') }}" class="btn btn-primary btn-sm fw-semibold">Tambah Riwayat</a>
                    @endif
                </div>
            </div>
            <div class="card-body p-0">
                @if (session('status'))
                    <div class="alert alert-success alert-dismissible fade show m-3 mb-0" role="alert">
                        {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                @endif

                <div class="table-responsive">
                    <table id="purchases-table" class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3 text-nowrap">Tanggal</th>
                                <th>Supplier</th>
                                <th>No. PO / Invoice</th>
                                <th>Nama Barang / SKU</th>
                                <th class="text-end text-nowrap">Qty</th>
                                <th class="text-end text-nowrap">Harga Netto</th>
                                <th class="text-end text-nowrap">Total</th>
                                <th>Status</th>
                                <th class="text-end pe-3" style="width: 110px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($purchaseHistories as $history)
                                <tr>
                                    <td class="ps-3 text-nowrap">
                                        <span class="fw-semibold text-dark">{{ $history->purchase_date ? $history->purchase_date->format('d/m/Y') : '-' }}</span>
                                    </td>
                                    <td>
                                        @if($history->supplier)
                                            <a href="{{ route('suppliers.show', $history->supplier) }}" class="fw-semibold text-decoration-none">
                                                {{ $history->supplier->name }}
                                            </a>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                        <div class="small text-muted font-monospace">{{ $history->supplier_id ?: '-' }}</div>
                                    </td>
                                    <td class="text-nowrap">
                                        <div class="d-flex align-items-center gap-1">
                                            @if($history->source === 'po')
                                                <span class="badge bg-primary" style="font-size: 0.68rem;">PO</span>
                                            @elseif($history->source === 'inbound')
                                                <span class="badge bg-info text-dark" style="font-size: 0.68rem;">Inbound</span>
                                            @else
                                                <span class="badge bg-secondary" style="font-size: 0.68rem;">Manual</span>
                                            @endif
                                            <span class="fw-semibold text-dark">{{ $history->invoice_number ?: '-' }}</span>
                                        </div>
                                        @if(!empty($history->reference_number) && $history->reference_number !== $history->invoice_number)
                                            <div class="small text-muted">Ref: {{ $history->reference_number }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $history->item_name }}</div>
                                        @if(!empty($history->item_sku))
                                            <small class="badge bg-light text-secondary border font-monospace">{{ $history->item_sku }}</small>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap fw-semibold">
                                        {{ number_format((float) $history->quantity, 0, ',', '.') }}
                                    </td>
                                    <td class="text-end text-nowrap">
                                        Rp {{ number_format((float) $history->unit_price, 0, ',', '.') }}
                                    </td>
                                    <td class="text-end text-nowrap fw-bold text-dark">
                                        Rp {{ number_format((float) $history->total_amount, 0, ',', '.') }}
                                    </td>
                                    <td class="text-nowrap">
                                        @php
                                            $statusVal = strtolower((string) ($history->status ?? ''));
                                            $statusBadge = match ($statusVal) {
                                                'received', 'stored', 'paid' => 'bg-success',
                                                'pending', 'partial' => 'bg-warning text-dark',
                                                'cancelled' => 'bg-danger',
                                                default => 'bg-secondary',
                                            };
                                        @endphp
                                        <span class="badge {{ $statusBadge }}">{{ ucfirst($history->status) }}</span>
                                        @if(!empty($history->payment_status))
                                            @php
                                                $payStatus = strtolower((string) $history->payment_status);
                                                $payBadge = match ($payStatus) {
                                                    'paid' => 'bg-light-success text-success',
                                                    'partial' => 'bg-light-warning text-warning',
                                                    default => 'bg-light-danger text-danger',
                                                };
                                            @endphp
                                            <span class="badge {{ $payBadge }} ms-1">{{ strtoupper($payStatus) }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-3 text-nowrap">
                                        @if($history->source === 'po' && $history->po_id)
                                            <a href="{{ route('supplier-po.show', $history->po_id) }}" class="btn btn-sm btn-outline-primary py-0 px-2" title="Lihat Detail PO">
                                                <i class="feather icon-eye"></i>
                                            </a>
                                            <a href="{{ route('supplier-po.invoice', $history->po_id) }}" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2 ms-1" title="Cetak PO">
                                                <i class="feather icon-printer"></i>
                                            </a>
                                        @elseif($history->source === 'inbound' && $history->inbound_id)
                                            <a href="{{ route('inbound.print', $history->inbound_id) }}" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Cetak Barang Masuk">
                                                <i class="feather icon-printer"></i>
                                            </a>
                                        @elseif($history->source === 'manual' && $history->manual_model)
                                            @if(auth()->user()?->hasPermission('suppliers.edit'))
                                                <a href="{{ route('suppliers.purchases.edit', $history->manual_model) }}" class="text-success" title="Edit">
                                                    <i class="feather icon-edit f-16 text-success"></i>
                                                </a>
                                            @endif
                                            @if(auth()->user()?->hasPermission('suppliers.delete'))
                                                <form method="POST" action="{{ route('suppliers.purchases.destroy', $history->manual_model) }}" class="d-inline"
                                                      onsubmit="return confirm('Hapus riwayat ini?')">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn p-0 border-0 bg-transparent ms-2" title="Delete">
                                                        <i class="feather icon-trash-2 f-16 text-danger"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <div class="fw-semibold mb-1">Belum ada data riwayat pembelian sesuai filter.</div>
                                        @if($hasActiveFilter)
                                            <a href="{{ route('suppliers.purchases') }}" class="btn btn-sm btn-outline-primary mt-2">Reset Filter</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if($purchaseHistories->total() > 0)
                <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <small class="text-muted">
                        Menampilkan {{ $purchaseHistories->firstItem() }}–{{ $purchaseHistories->lastItem() }} dari {{ number_format($purchaseHistories->total()) }} transaksi pembelian
                    </small>
                    <div>
                        {{ $purchaseHistories->links() }}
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
        $(function () {
            $('.select2-supplier').select2({
                theme: 'bootstrap-5',
                placeholder: '-- Semua Supplier --',
                allowClear: true,
                width: '100%'
            });
        });
    </script>
@endpush
