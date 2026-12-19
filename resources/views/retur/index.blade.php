@extends('layouts.dashboard', [
    'title' => 'Retur Barang',
    'pageTitle' => 'Retur Barang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Retur Barang</li>',
])

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
        <x-dashboard.form-alerts />

        <!-- KPI Summary Row -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3 col-xl">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">Total Dokumen Retur</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ number_format($summary['total'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">Retur Penjualan (Customer)</div>
                        <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($summary['sales'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">Retur Pembelian (Supplier)</div>
                        <div class="fs-4 fw-bold text-info mt-1">{{ number_format($summary['purchase'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">Menunggu Proses (Pending)</div>
                        <div class="fs-4 fw-bold text-warning mt-1">{{ number_format($summary['pending'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-12 col-xl">
                <div class="card border-0 shadow-sm h-100 mb-0">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">Total Nilai Retur (Aktif)</div>
                        <div class="fs-5 fw-bold text-success mt-1">Rp {{ number_format($summary['total_amount'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="card-title mb-0 fw-semibold">Daftar Retur Barang (Customer &amp; Supplier)</h5>
                    <small class="text-muted">Pencatatan retur penjualan &amp; pembelian terintegrasi otomatis dengan Stok Rak &amp; Kartu Stok</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('returs.create', ['type' => 'sales']) }}" class="btn btn-primary btn-sm d-inline-flex align-items-center fw-semibold">
                        <i class="feather icon-plus-circle me-1"></i> Buat Retur Barang
                    </a>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="card-body border-bottom bg-light py-3">
                <form method="GET" action="{{ route('returs.index') }}">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4 col-lg-3">
                            <label for="filter-retur-search" class="form-label small fw-semibold text-dark mb-1">Cari No. Retur / Ref / Pihak</label>
                            <input type="text" id="filter-retur-search" name="search" class="form-control form-control-sm bg-white" value="{{ $search ?? '' }}" placeholder="No. Retur, SO, PO, Customer/Supplier...">
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <label for="filter-retur-type" class="form-label small fw-semibold text-dark mb-1">Jenis Retur</label>
                            <select id="filter-retur-type" name="type" class="form-select form-select-sm bg-white">
                                <option value="">Semua Jenis</option>
                                <option value="sales" @selected(($type ?? '') === 'sales')>Retur Penjualan (Customer)</option>
                                <option value="purchase" @selected(($type ?? '') === 'purchase')>Retur Pembelian (Supplier)</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <label for="filter-retur-status" class="form-label small fw-semibold text-dark mb-1">Status</label>
                            <select id="filter-retur-status" name="status" class="form-select form-select-sm bg-white">
                                <option value="">Semua Status</option>
                                <option value="pending" @selected(($status ?? '') === 'pending')>Pending</option>
                                <option value="received" @selected(($status ?? '') === 'received')>Selesai (Received)</option>
                                <option value="cancelled" @selected(($status ?? '') === 'cancelled')>Dibatalkan</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <label for="filter-retur-start" class="form-label small fw-semibold text-dark mb-1">Dari Tanggal</label>
                            <input type="date" id="filter-retur-start" name="start_date" class="form-control form-control-sm bg-white" value="{{ $startDate ?? '' }}">
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <label for="filter-retur-end" class="form-label small fw-semibold text-dark mb-1">Sampai Tanggal</label>
                            <input type="date" id="filter-retur-end" name="end_date" class="form-control form-control-sm bg-white" value="{{ $endDate ?? '' }}">
                        </div>
                        <div class="col-12 col-md-6 col-lg-1 d-flex gap-1">
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold w-100" title="Terapkan Filter">
                                <i class="feather icon-filter"></i>
                            </button>
                            @if($hasActiveFilters ?? false)
                                <a href="{{ route('returs.index') }}" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                                    <i class="feather icon-rotate-ccw"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>No. Retur &amp; PIC</th>
                                <th>Jenis</th>
                                <th>Referensi (SO / PO)</th>
                                <th>Customer / Supplier</th>
                                <th>Tgl Retur / Selesai</th>
                                <th class="text-center">Item &amp; Qty</th>
                                <th class="text-end">Nominal Retur</th>
                                <th>Status</th>
                                <th class="text-center" style="min-width: 190px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($returs as $retur)
                                <tr>
                                    <td>
                                        <a href="{{ route('returs.show', $retur->id) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                                            {{ $retur->id }}
                                        </a>
                                        @if($retur->pic_display_name !== '-')
                                            <div class="small text-muted">
                                                <i class="feather icon-user me-1"></i>{{ $retur->pic_display_name }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($retur->is_purchase)
                                            <span class="badge bg-info text-white">Ke Supplier</span>
                                        @else
                                            <span class="badge bg-primary text-white">Dari Customer</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($retur->is_purchase && $retur->supplier_po_id)
                                            <a href="{{ route('supplier-po.show', $retur->supplier_po_id) }}" class="fw-semibold text-decoration-none">
                                                {{ $retur->supplierPo->po_number ?? $retur->supplier_po_id }}
                                            </a>
                                        @elseif(!$retur->is_purchase && $retur->sales_order_id)
                                            <a href="{{ route('sales-finance.show', $retur->sales_order_id) }}" class="fw-semibold text-decoration-none">
                                                {{ $retur->sales_order_id }}
                                            </a>
                                            @if($retur->reference_number && $retur->reference_number !== $retur->sales_order_id)
                                                <div class="small text-muted">{{ $retur->reference_number }}</div>
                                            @endif
                                        @else
                                            <span class="text-muted">{{ $retur->reference_display }}</span>
                                        @endif
                                    </td>
                                    <td class="fw-semibold text-dark">{{ $retur->party_display_name }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $retur->return_date ? $retur->return_date->format('d/m/Y') : '-' }}</div>
                                        @if($retur->received_date)
                                            <div class="small text-success">Selesai: {{ $retur->received_date->format('d/m/Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($retur->items->count() > 0)
                                            <span class="badge bg-light text-dark border fw-bold">{{ $retur->items->count() }} item ({{ $retur->total_qty }} qty)</span>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold text-dark">
                                        Rp {{ number_format((float) ($retur->total_amount ?? 0), 0, ',', '.') }}
                                    </td>
                                    <td>
                                        @if($retur->status === 'received')
                                            <span class="badge bg-success">Selesai (Received)</span>
                                            @if($retur->stock_synced)
                                                <div class="small text-success mt-1"><i class="feather icon-check-circle me-1"></i>Stok tersinkron</div>
                                            @endif
                                        @elseif($retur->status === 'cancelled')
                                            <span class="badge bg-danger">Cancelled</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center flex-wrap gap-1">
                                            <a href="{{ route('returs.show', $retur->id) }}" class="btn btn-sm btn-outline-primary" title="Detail Retur">
                                                Detail
                                            </a>
                                            <a href="{{ route('returs.pdf', $retur->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak Bukti Retur PDF">
                                                <i class="feather icon-printer"></i>
                                            </a>
                                            @if($retur->status === 'pending')
                                                <form action="{{ route('returs.receive', $retur->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Selesaikan retur {{ $retur->id }} dan perbarui stok gudang + Kartu Stok?');">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-success" title="Proses & Sinkron Stok">
                                                        <i class="feather icon-check"></i>
                                                    </button>
                                                </form>
                                            @endif
                                            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-edit-retur"
                                                        title="Edit Retur (Khusus Super Admin)"
                                                        data-action="{{ route('returs.update', $retur->id) }}"
                                                        data-id="{{ $retur->id }}"
                                                        data-return-date="{{ $retur->return_date ? $retur->return_date->format('Y-m-d') : '' }}"
                                                        data-received-date="{{ $retur->received_date ? $retur->received_date->format('Y-m-d') : '' }}"
                                                        data-status="{{ $retur->status }}"
                                                        data-notes="{{ $retur->notes ?? '' }}">
                                                    <i class="feather icon-edit"></i>
                                                </button>
                                                <form action="{{ route('returs.destroy', $retur->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus retur {{ $retur->id }}? Jika stok sudah tersinkron, mutasi stok akan otomatis dibalik.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Retur">
                                                        <i class="feather icon-trash-2"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-5">
                                        <i class="feather icon-inbox d-block mb-2" style="font-size: 2rem;"></i>
                                        <div class="fw-semibold text-dark">
                                            {{ ($hasActiveFilters ?? false) ? 'Tidak ada data retur yang sesuai dengan filter.' : 'Belum ada data retur barang.' }}
                                        </div>
                                        <a href="{{ route('returs.create') }}" class="btn btn-sm btn-primary mt-2">
                                            <i class="feather icon-plus me-1"></i> Buat Retur Pertama
                                        </a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-3">
                    {{ $returs->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
<div class="modal fade" id="editReturModal" tabindex="-1" aria-labelledby="editReturModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="editReturForm" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold" id="editReturModalLabel">Edit Retur Barang: <span id="editReturIdLabel"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="edit-retur-date" class="form-label fw-semibold">Tanggal Retur <span class="text-danger">*</span></label>
                        <input type="date" name="return_date" id="edit-retur-date" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="edit-retur-received-date" class="form-label fw-semibold">Tanggal Selesai</label>
                        <input type="date" name="received_date" id="edit-retur-received-date" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="edit-retur-status" class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                    <select name="status" id="edit-retur-status" class="form-select" required>
                        <option value="pending">Pending</option>
                        <option value="received">Received (Selesai &amp; Sinkron Stok)</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <small class="text-muted">Mengubah status ke/dari Received otomatis menyinkronkan atau membalik stok gudang.</small>
                </div>
                <div class="mb-0">
                    <label for="edit-retur-notes" class="form-label fw-semibold">Catatan</label>
                    <textarea name="notes" id="edit-retur-notes" class="form-control" rows="2" placeholder="Catatan retur barang..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditRetur">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
@push('scripts')
<script>
$(function () {
    $(document).on('click', '.btn-edit-retur', function () {
        const $btn = $(this);
        $('#editReturForm').attr('action', $btn.data('action'));
        $('#editReturIdLabel').text($btn.data('id') || '');
        $('#edit-retur-date').val($btn.data('return-date') || '');
        $('#edit-retur-received-date').val($btn.data('received-date') || '');
        $('#edit-retur-status').val($btn.data('status') || 'pending');
        $('#edit-retur-notes').val($btn.data('notes') || '');

        if (typeof $.fn.modal !== 'undefined') {
            $('#editReturModal').modal('show');
        } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            new bootstrap.Modal(document.getElementById('editReturModal')).show();
        }
    });

    $('#editReturForm').on('submit', function () {
        const $btn = $('#btnSubmitEditRetur');
        if ($btn.prop('disabled')) return false;
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
    });
});
</script>
@endpush
@endif
