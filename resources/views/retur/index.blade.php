@extends('layouts.dashboard', [
    'title' => 'Retur Barang',
    'pageTitle' => 'Retur Barang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Retur Barang</li>',
])

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
        <x-dashboard.form-alerts />

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="card-title mb-0 fw-semibold">Daftar Retur Barang dari Customer</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>No. Retur</th>
                                <th>No. Sales Order</th>
                                <th>Customer</th>
                                <th>Tgl Retur</th>
                                <th>Tgl Kembali</th>
                                <th>Status</th>
                                <th>Catatan</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($returs as $retur)
                                <tr>
                                    <td class="fw-semibold">{{ $retur->id }}</td>
                                    <td>
                                        <a href="{{ route('sales-finance.show', $retur->sales_order_id) }}">
                                            {{ $retur->sales_order_id }}
                                        </a>
                                    </td>
                                    <td>{{ $retur->salesOrder->customer_name ?? 'N/A' }}</td>
                                    <td>{{ $retur->return_date->format('d/m/Y') }}</td>
                                    <td>{{ $retur->received_date ? $retur->received_date->format('d/m/Y') : '-' }}</td>
                                    <td>
                                        @if($retur->status === 'received')
                                            <span class="badge bg-success">Received (Kembali)</span>
                                        @elseif($retur->status === 'cancelled')
                                            <span class="badge bg-danger">Cancelled</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        @endif
                                    </td>
                                    <td>{{ $retur->notes ?: '-' }}</td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center flex-wrap gap-1">
                                            <a href="{{ route('sales-finance.show', $retur->sales_order_id) }}" class="btn btn-sm btn-outline-primary">
                                                Detail &amp; Manage
                                            </a>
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
                                                    <i class="feather icon-edit me-1"></i>Edit
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">Tidak ada data retur barang.</td>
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
                        <label for="edit-retur-received-date" class="form-label fw-semibold">Tanggal Kembali</label>
                        <input type="date" name="received_date" id="edit-retur-received-date" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="edit-retur-status" class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                    <select name="status" id="edit-retur-status" class="form-select" required>
                        <option value="pending">Pending</option>
                        <option value="received">Received (Kembali)</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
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
