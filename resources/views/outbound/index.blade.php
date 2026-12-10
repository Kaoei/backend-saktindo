@extends('layouts.dashboard',
[
    'title' => 'Daftar Barang Keluar',
    'pageTitle' => 'Daftar Barang Keluar',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Daftar Barang Keluar</li>'
])

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')

<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="mb-1">Daftar Barang Keluar</h5>
                    <small class="text-muted">History pengeluaran barang dari gudang</small>
                </div>
            </div>

            <div class="card-body">

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <div class="table-responsive">
                    <table id="out-bound-table" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>No Outbound</th>
                                <th>Task Gudang</th>
                                <th>Barang</th>
                                <th>Rack</th>
                                <th>Qty Keluar</th>
                                <th>Tanggal Keluar</th>
                                <th>Delivery</th>
                                <th>Status</th>
                                <th class="text-end" style="width: 120px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($outBounds as $outBound)
                                <tr>
                                    <td>{{ $outBound->id }}</td>

                                    <td>
                                        <div>{{ $outBound->warehouseTask->id ?? '-' }}</div>
                                        @if($outBound->warehouseTask?->so_creator_name)
                                            <small class="text-muted d-block">Pembuat SO: <span class="fw-medium text-dark">{{ $outBound->warehouseTask->so_creator_name }}</span></small>
                                        @endif
                                    </td>

                                    <td>
                                        {{ $outBound->gudangProduct->supplierProduct->item_name ?? '-' }}
                                        <br>
                                        <small class="text-muted">
                                            SKU: {{ $outBound->gudangProduct->supplierProduct->sku ?? '-' }}
                                        </small>
                                    </td>

                                    <td>{{ $outBound->gudangProduct->rack->rak_kode ?? '-' }}</td>

                                    <td>{{ number_format($outBound->qty) }}</td>

                                    <td>
                                        {{ \Carbon\Carbon::parse($outBound->outbound_date)->format('d M Y') }}
                                    </td>

                                    <td>
                                        @if ($outBound->delivery_type == 'full')
                                            <span class="badge bg-success">Full</span>
                                        @elseif ($outBound->delivery_type == 'partial')
                                            <span class="badge bg-warning">Partial</span>
                                        @else
                                            <span class="badge bg-secondary">{{ $outBound->delivery_type }}</span>
                                        @endif
                                    </td>

                                    <td>
                                        @if ($outBound->status == 'completed')
                                            <span class="badge bg-success">Completed</span>
                                        @elseif ($outBound->status == 'draft')
                                            <span class="badge bg-secondary">Draft</span>
                                        @else
                                            <span class="badge bg-secondary">{{ $outBound->status }}</span>
                                        @endif
                                    </td>

                                    <td class="text-end">
                                        <div class="d-flex justify-content-end flex-wrap gap-1">
                                            <a href="{{ route('outbound.print', $outBound->id) }}"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Print">
                                                <i class="feather icon-printer me-1"></i>Print
                                            </a>

                                            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-edit-outbound"
                                                        title="Edit Barang Keluar (Khusus Super Admin)"
                                                        data-action="{{ route('outbound.update', $outBound->id) }}"
                                                        data-id="{{ $outBound->id }}"
                                                        data-date="{{ $outBound->outbound_date ? \Carbon\Carbon::parse($outBound->outbound_date)->format('Y-m-d') : date('Y-m-d') }}"
                                                        data-qty="{{ (int) $outBound->qty }}"
                                                        data-delivery-type="{{ $outBound->delivery_type }}"
                                                        data-status="{{ $outBound->status }}"
                                                        data-note="{{ $outBound->note ?? '' }}">
                                                    <i class="feather icon-edit me-1"></i>Edit
                                                </button>
                                            @endif

                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger btn-delete-outbound"
                                                    data-outbound-name="{{ $outBound->id }}"
                                                    data-outbound-action="{{ route('outbound.destroy', $outBound->id) }}"
                                                    title="Hapus">
                                                <i class="feather icon-trash-2 me-1"></i>Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                            @endforelse
                            @foreach(($taskOutbounds ?? collect()) as $task)
                                @php
                                    $items = $task->ordered_items;
                                    $firstItem = $items->first();
                                    $totalQty = $items->sum('quantity');
                                    $rackList = $items->pluck('rack_id')->filter()->unique()->implode(', ');
                                @endphp
                                <tr>
                                    <td><span class="badge bg-light text-dark border">Task / SJ</span></td>
                                    <td>
                                        <strong>{{ $task->id }}</strong>
                                        @if($task->invoice?->deliveryNote)
                                            <br><small class="text-muted">{{ $task->invoice->deliveryNote->delivery_note_number }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $firstItem->product_name ?? '-' }}
                                        @if($items->count() > 1)
                                            <span class="badge bg-light text-primary border ms-1">+{{ $items->count() - 1 }} item</span>
                                        @endif
                                        <br>
                                        <small class="text-muted">SO: {{ $task->sales_order_id ?? '-' }} | Inv: {{ $task->invoice->invoice_number ?? '-' }}@if($task->so_creator_name) | Pembuat SO: <strong class="text-dark">{{ $task->so_creator_name }}</strong>@endif</small>
                                    </td>
                                    <td>{{ $rackList ?: '-' }}</td>
                                    <td>{{ number_format((float) $totalQty, 0, ',', '.') }}</td>
                                    <td>{{ optional($task->updated_at ?? $task->created_at)->format('d M Y') }}</td>
                                    <td>
                                        <span class="badge bg-info text-white">Task Gudang</span>
                                    </td>
                                    <td>
                                        @if ($task->status == 'completed')
                                            <span class="badge bg-success">Completed</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Process</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if ($task->status == 'process')
                                            <a href="{{ route('outbound.create', $task->id) }}"
                                               class="btn btn-sm btn-success me-1"
                                               title="Proses Barang Keluar">
                                                <i class="feather icon-package me-1"></i>Keluar
                                            </a>
                                        @endif
                                        <a href="{{ route('warehouse-task.print', $task->id) }}"
                                           class="btn btn-sm btn-outline-primary"
                                           title="Print Checklist">
                                            <i class="feather icon-printer me-1"></i>Print
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="deleteOutboundModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Hapus Data Barang Keluar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                Apakah Anda yakin ingin menghapus data outbound
                <strong id="deleteOutboundName"></strong> ?
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Batal
                </button>

                <form id="deleteOutboundForm" method="POST">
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

@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
<div class="modal fade" id="editOutboundModal" tabindex="-1" aria-labelledby="editOutboundModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="editOutboundForm" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold" id="editOutboundModalLabel">Edit Barang Keluar: <span id="editOutboundIdLabel"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="edit-outbound-date" class="form-label fw-semibold">Tanggal Keluar <span class="text-danger">*</span></label>
                        <input type="date" name="outbound_date" id="edit-outbound-date" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="edit-outbound-qty" class="form-label fw-semibold">Qty Keluar <span class="text-danger">*</span></label>
                        <input type="number" name="qty" id="edit-outbound-qty" class="form-control" min="1" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="edit-outbound-delivery-type" class="form-label fw-semibold">Tipe Pengiriman <span class="text-danger">*</span></label>
                        <select name="delivery_type" id="edit-outbound-delivery-type" class="form-select" required>
                            <option value="full">Full</option>
                            <option value="partial">Partial</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="edit-outbound-status" class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                        <select name="status" id="edit-outbound-status" class="form-select" required>
                            <option value="completed">Completed</option>
                            <option value="draft">Draft</option>
                        </select>
                    </div>
                </div>
                <div class="mb-0">
                    <label for="edit-outbound-note" class="form-label fw-semibold">Catatan</label>
                    <textarea name="note" id="edit-outbound-note" class="form-control" rows="2" placeholder="Catatan barang keluar..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditOutbound">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@endsection

@push('scripts')

<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script>
$(function () {
    $('#out-bound-table').DataTable({
        pageLength: 25,
        language: {
            emptyTable: 'Belum ada data barang keluar.'
        },
        columnDefs: [
            {
                orderable: false,
                targets: [8]
            }
        ]
    });

    $(document).on('click', '.btn-delete-outbound', function () {
        document.getElementById('deleteOutboundName').textContent =
            this.dataset.outboundName;

        document.getElementById('deleteOutboundForm').action =
            this.dataset.outboundAction;

        const modal = new bootstrap.Modal(document.getElementById('deleteOutboundModal'));
        modal.show();
    });

    @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
    $(document).on('click', '.btn-edit-outbound', function () {
        const $btn = $(this);
        $('#editOutboundForm').attr('action', $btn.data('action'));
        $('#editOutboundIdLabel').text($btn.data('id') || '');
        $('#edit-outbound-date').val($btn.data('date') || '');
        $('#edit-outbound-qty').val($btn.data('qty') || 1);
        $('#edit-outbound-delivery-type').val($btn.data('delivery-type') || 'full');
        $('#edit-outbound-status').val($btn.data('status') || 'completed');
        $('#edit-outbound-note').val($btn.data('note') || '');

        if (typeof $.fn.modal !== 'undefined') {
            $('#editOutboundModal').modal('show');
        } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            new bootstrap.Modal(document.getElementById('editOutboundModal')).show();
        }
    });

    $('#editOutboundForm').on('submit', function () {
        const $btn = $('#btnSubmitEditOutbound');
        if ($btn.prop('disabled')) return false;
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
    });
    @endif
});
</script>

@endpush