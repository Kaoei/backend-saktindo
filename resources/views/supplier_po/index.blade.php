@extends('layouts.dashboard', [
    'title' => 'Supplier Purchase Orders',
    'pageTitle' => 'Supplier Purchase Orders',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Supplier PO</li>',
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

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h5 class="card-title mb-0 fw-semibold">Daftar Purchase Order ke Supplier</h5>
            <button type="button" id="btn-print-selected-po" class="btn btn-sm btn-outline-dark fw-semibold" disabled>
                <i class="feather icon-printer me-1"></i> Print Faktur Terpilih (<span id="selected-po-count">0</span>)
            </button>
            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                <form id="bulk-delete-po-form" action="{{ route('supplier-po.bulk-delete') }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus semua Supplier PO yang dipilih?');">
                    @csrf
                    <div id="bulk-delete-po-inputs"></div>
                    <button type="submit" id="btn-delete-selected-po" class="btn btn-sm btn-outline-danger fw-semibold" disabled>
                        <i class="feather icon-trash-2 me-1"></i> Hapus Terpilih (<span id="selected-po-delete-count">0</span>)
                    </button>
                </form>
            @endif
        </div>
        <a href="{{ route('supplier-po.create') }}" class="btn btn-primary d-flex align-items-center">
            <span class="material-icons-two-tone text-white me-1">add</span>
            Buat PO Supplier
        </a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 36px;">
                            <input type="checkbox" id="select-all-supplier-po" class="form-check-input" title="Pilih semua PO Supplier">
                        </th>
                        <th>No. PO</th>
                        <th>No. Referensi</th>
                        <th>Supplier</th>
                        <th>Tgl Order</th>
                        <th class="text-end">Total Amount</th>
                        <th>Status</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($supplierPos as $po)
                        <tr>
                            <td class="text-center">
                                <input type="checkbox"
                                       class="form-check-input supplier-po-checkbox"
                                       value="{{ $po->id }}"
                                       data-invoice-url="{{ route('supplier-po.invoice', $po->id) }}"
                                       aria-label="Pilih {{ $po->po_number }}">
                            </td>
                            <td class="fw-semibold">{{ $po->po_number }}</td>
                            <td>
                                @if($po->reference_number)
                                    <span class="badge bg-light text-dark border">{{ $po->reference_number }}</span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>{{ $po->supplier->name ?? 'N/A' }}</td>
                            <td>{{ $po->order_date->format('d/m/Y') }}</td>
                            <td class="text-end fw-bold text-success">Rp {{ number_format($po->total_amount, 0, ',', '.') }}</td>
                            <td>
                                @if($po->status === 'received')
                                    <span class="badge bg-success">Received</span>
                                    @php
                                        $picNames = $po->inbounds
                                            ->map(fn ($inb) => $inb->pic_display_name)
                                            ->filter(fn ($n) => $n !== '-')
                                            ->unique()
                                            ->values();
                                    @endphp
                                    @if($picNames->isNotEmpty())
                                        <div class="small text-muted mt-1" title="PIC Gudang penerima barang">
                                            <i class="feather icon-user me-1"></i>{{ $picNames->implode(', ') }}
                                        </div>
                                    @endif
                                @elseif($po->status === 'cancelled')
                                    <span class="badge bg-danger">Cancelled</span>
                                @else
                                    <span class="badge bg-warning text-dark">Pending</span>
                                @endif
                            </td>
                            <td class="text-center">
                               <div class="d-flex justify-content-center flex-wrap gap-1">

                                    {{-- Detail --}}
                                    <a href="{{ route('supplier-po.show', $po->id) }}"
                                    class="btn btn-sm btn-outline-info">
                                        Detail
                                    </a>

                                    {{-- Edit (Khusus Sales, Finance, Super Admin) --}}
                                    @if(($canEditPo ?? false) && $po->status !== 'cancelled')
                                        <a href="{{ route('supplier-po.edit', $po->id) }}"
                                        class="btn btn-sm btn-outline-warning"
                                        title="Edit Purchase Order">
                                            <i class="feather icon-edit me-1"></i>
                                            Edit
                                        </a>
                                    @endif

                                    {{-- Process --}}
                                    @if($po->status === 'pending')
                                      <a href="{{ route('inbound.create', ['supplier_po_id' => $po->id]) }}"
                                        class="btn btn-sm btn-primary">
                                            <i class="feather icon-play me-1"></i>
                                            Process
                                        </a>
                                    @endif
                                    @if($po->status === 'received')
                                        <a href="{{ route('supplier-po.invoice', $po->id) }}"
                                        class="btn btn-sm btn-success"
                                        target="_blank">
                                            <i class="feather icon-file-text me-1"></i>
                                            Faktur
                                        </a>
                                    @endif

                                    @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                        <form action="{{ route('supplier-po.destroy', $po->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus Supplier PO {{ $po->po_number }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Purchase Order">
                                                <i class="feather icon-trash-2"></i>
                                            </button>
                                        </form>
                                    @endif

                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Belum ada Purchase Order Supplier.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">
            {{ $supplierPos->links() }}
        </div>
    </div>
</div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        function updatePoSelection() {
            const checked = $('.supplier-po-checkbox:checked');
            $('#selected-po-count').text(checked.length);
            $('#btn-print-selected-po').prop('disabled', checked.length === 0);

            const $bulkDeleteBtn = $('#btn-delete-selected-po');
            if ($bulkDeleteBtn.length) {
                $('#selected-po-delete-count').text(checked.length);
                $bulkDeleteBtn.prop('disabled', checked.length === 0);
                const $inputs = $('#bulk-delete-po-inputs').empty();
                checked.each(function () {
                    $inputs.append($('<input>', { type: 'hidden', name: 'po_ids[]', value: $(this).val() }));
                });
            }
        }

        $(document).on('change', '.supplier-po-checkbox', function () {
            if (!$(this).is(':checked')) {
                $('#select-all-supplier-po').prop('checked', false);
            }
            updatePoSelection();
        });

        $('#select-all-supplier-po').on('change', function () {
            $('.supplier-po-checkbox').prop('checked', $(this).is(':checked'));
            updatePoSelection();
        });

        $('#btn-print-selected-po').on('click', function () {
            $('.supplier-po-checkbox:checked').each(function () {
                const url = $(this).data('invoice-url');
                if (url) {
                    window.open(url, '_blank');
                }
            });
        });
    });
</script>
@endpush
