@extends('layouts.dashboard',
[
    'title' => 'Barang Masuk',
    'pageTitle' => 'Barang Masuk',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Barang Masuk</li>'
])

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')

<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h5 class="mb-1">Daftar Barang Masuk</h5>
                    <small class="text-muted">Data inbound dari supplier terintegrasi otomatis dengan Stok Gudang & Master Produk</small>
                </div>

                <div class="d-flex gap-2">
                    <form action="{{ route('inbound.sync') }}" method="POST" class="d-inline" onsubmit="return confirm('Jalankan sinkronisasi dan rekonsiliasi data stok antara Barang Masuk, Gudang, dan Master Produk?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-info btn-sm">
                            <i class="feather icon-refresh-cw me-1"></i>
                            Sinkronisasi Stok
                        </button>
                    </form>
                    <a href="{{ route('inbound.create') }}" class="btn btn-primary btn-sm">
                        <i class="feather icon-plus-circle me-1"></i>
                        Tambah Barang Masuk
                    </a>
                </div>
            </div>

            <div class="card-body">

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                {{-- Status Bar Migrasi & Saldo Awal Filter --}}
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 p-2 px-3 rounded bg-light border">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary fs-6">{{ $inbounds->count() }} Data Barang Masuk</span>
                        @if(!$showSaldoAwal && ($saldoAwalCount ?? 0) > 0)
                            <span class="badge bg-secondary" title="Data migrasi stok awal disembunyikan agar list barang masuk tetap rapi">
                                <i class="feather icon-eye-off me-1"></i>{{ $saldoAwalCount }} Saldo Awal Migrasi Disembunyikan
                            </span>
                        @endif
                    </div>
                    @if(($saldoAwalCount ?? 0) > 0)
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="toggleSaldoAwal" {{ $showSaldoAwal ? 'checked' : '' }} onchange="window.location.href = '{{ route('inbound.index') }}' + (this.checked ? '?show_saldo_awal=1' : '')">
                            <label class="form-check-label small fw-semibold text-muted" for="toggleSaldoAwal">
                                Tampilkan Saldo Awal Migrasi ({{ $saldoAwalCount }})
                            </label>
                        </div>
                    @endif
                </div>

                <div class="row mb-3">

                    <div class="col-md-3">
                        <label class="form-label">Filter Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="belum_di_rak">Belum di rak</option>
                            <option value="Pending">Pending</option>
                            <option value="Partial">Partial</option>
                            <option value="Stored">Stored</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Filter Supplier</label>
                        <select id="filterSupplier" class="form-select">
                            <option value="">Semua Supplier</option>

                            @foreach($inbounds->pluck('supplier.name')->filter()->unique() as $supplier)
                                <option value="{{ $supplier }}">
                                    {{ $supplier }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="filterStartDate" class="form-label">Tanggal Awal</label>
                        <input type="date"
                            id="filterStartDate"
                            class="form-control">
                    </div>

                    <div class="col-md-2">
                        <label for="filterEndDate" class="form-label">Tanggal Akhir</label>
                        <input type="date"
                            id="filterEndDate"
                            class="form-control">
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="button"
                                id="resetFilter"
                                class="btn btn-secondary w-100">
                            Reset Filter
                        </button>
                    </div>

                </div>
                <div class="table-responsive">
                    <table id="inbound-table" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>ID Inbound</th>
                                <th>Tanggal Masuk</th>
                                <th>No. PO</th>
                                <th>No. Manual (Invoice / SJ)</th>
                                <th>Supplier</th>
                                <th>Barang</th>
                                <th>SKU</th>
                                <th>Qty Masuk</th>
                                <th>Total Stok Gudang</th>
                                <th>Lokasi Rak</th>
                                <th>Status</th>
                                <th class="text-center" style="width: 85px;">Diperiksa</th>
                                <th class="text-end" style="width: 120px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @php
                                $canCreatePoFromInbound = auth()->user()?->hasPermission('suppliers.view')
                                    || auth()->user()?->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN]);
                            @endphp
                            @forelse($inbounds as $inbound)
                                @php
                                    $currentGudangStock = $inbound->supplierProduct ? $inbound->supplierProduct->gudangProducts->sum('qty') : 0;
                                @endphp
                                <tr>
                                    <td>
                                        <span class="font-monospace fw-bold">{{ $inbound->id }}</span>
                                        @if($inbound->pic_display_name !== '-')
                                            <div class="small text-muted mt-1" title="PIC Gudang (Penginput)">
                                                <i class="feather icon-user me-1"></i>{{ $inbound->pic_display_name }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="text-dark fw-semibold">
                                            <i class="feather icon-calendar me-1 text-muted"></i>{{ $inbound->received_date ? \Carbon\Carbon::parse($inbound->received_date)->format('d/m/Y') : '-' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($inbound->supplierPo)
                                            <span class="badge bg-light-primary text-primary border">
                                                <i class="feather icon-file-text me-1"></i>{{ $inbound->supplierPo->po_number }}
                                            </span>
                                            @if($inbound->supplierPo->reference_number)
                                                <div class="small text-muted mt-1" title="Nomor Referensi/SJ Supplier">
                                                    Ref: <span class="fw-semibold text-dark">{{ $inbound->supplierPo->reference_number }}</span>
                                                </div>
                                            @endif
                                        @elseif($inbound->supplier_po_id)
                                            <span class="badge bg-light text-dark border">{{ $inbound->supplier_po_id }}</span>
                                        @else
                                            <span class="badge bg-light text-muted border">Non-PO</span>
                                            @if($canCreatePoFromInbound && $inbound->isEligibleForPoLink())
                                                <div class="mt-1">
                                                    <a href="{{ route('supplier-po.create', ['inbound_ids' => $inbound->id]) }}"
                                                       class="btn btn-xs btn-outline-primary py-0 px-2"
                                                       style="font-size: 11px;"
                                                       title="Buat Supplier PO dari Barang Masuk ini tanpa menambah stok ganda">
                                                        <i class="feather icon-file-plus me-1"></i>Buat PO
                                                    </a>
                                                </div>
                                            @endif
                                        @endif

                                        @if(str_contains(strtolower($inbound->notes ?? ''), 'saldo awal') || str_contains(strtolower($inbound->notes ?? ''), 'auto reconcile') || str_contains(strtolower($inbound->notes ?? ''), 'import excel'))
                                            <div class="mt-1">
                                                <span class="badge bg-light-warning text-dark border small" title="{{ $inbound->notes }}">
                                                    <i class="feather icon-database me-1 text-warning"></i>Migrasi / Saldo Awal
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($inbound->invoice_number)
                                            <span class="badge bg-light-info text-dark border fw-bold">
                                                <i class="feather icon-tag me-1 text-info"></i>{{ $inbound->invoice_number }}
                                            </span>
                                        @elseif($inbound->supplierPo && $inbound->supplierPo->reference_number)
                                            <span class="badge bg-light-info text-dark border fw-bold" title="Dari Ref PO Supplier">
                                                <i class="feather icon-tag me-1 text-info"></i>{{ $inbound->supplierPo->reference_number }}
                                            </span>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    <td>{{ $inbound->supplier->name ?? '-' }}</td>
                                    <td>
                                        <div class="fw-bold">{{ $inbound->supplierProduct->item_name ?? '-' }}</div>
                                        @if($inbound->supplierProduct && $inbound->supplierProduct->brand)
                                            <small class="badge bg-light text-primary border">{{ $inbound->supplierProduct->brand }}</small>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-light-secondary text-dark">{{ $inbound->supplierProduct->sku ?? '-' }}</span></td>
                                    <td><span class="badge bg-primary fs-6">{{ $inbound->qty_received }}</span></td>
                                    <td>
                                        @php
                                            $unitLabel = $inbound->supplierProduct->unit ?? 'pcs';
                                            $pendingProductQty = (int) (($pendingQtyByProduct[$inbound->supplier_product_id] ?? 0));
                                        @endphp
                                        <span class="badge bg-success fs-6">{{ $currentGudangStock }} {{ $unitLabel }}</span>
                                        @if($pendingProductQty > 0)
                                            <div class="mt-1">
                                                <span class="badge bg-warning text-dark" title="Sudah masuk gudang, menunggu alokasi ke rak">
                                                    +{{ number_format($pendingProductQty) }} {{ $unitLabel }} Pending
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $placedRacks = [];
                                            if ($inbound->supplierProduct && $inbound->supplierProduct->gudangProducts) {
                                                foreach ($inbound->supplierProduct->gudangProducts as $gp) {
                                                    if ($gp->qty > 0) {
                                                        $placedRacks[] = ($gp->rack->rak_kode ?? $gp->rack_id ?? '-') . ' (' . $gp->qty . ')';
                                                    }
                                                }
                                            }
                                        @endphp
                                        @if(count($placedRacks) > 0)
                                            @foreach($placedRacks as $pr)
                                                <span class="badge bg-light text-dark border me-1">{{ $pr }}</span>
                                            @endforeach
                                        @else
                                            <span class="text-muted small">Belum di rak</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($inbound->status == 'pending')
                                            <span class="badge bg-warning">Pending</span>
                                        @elseif ($inbound->status == 'partial')
                                            <span class="badge bg-info text-white" title="Teralokasi: {{ (int)$inbound->qty_allocated }} / {{ $inbound->qty_received }}">
                                                Partial ({{ (int)$inbound->qty_allocated }}/{{ $inbound->qty_received }})
                                            </span>
                                        @elseif ($inbound->status == 'stored')
                                            <span class="badge bg-success">Stored</span>
                                        @else
                                            <span class="badge bg-secondary">{{ $inbound->status }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <form action="{{ route('inbound.toggle-check', $inbound->id) }}" method="POST" class="d-inline form-toggle-check-inbound">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="btn btn-sm {{ $inbound->is_checked ? 'btn-success' : 'btn-outline-secondary' }} py-0 px-2 btn-toggle-check-inbound"
                                                    aria-pressed="{{ $inbound->is_checked ? 'true' : 'false' }}"
                                                    aria-label="{{ $inbound->is_checked ? 'Batalkan status diperiksa' : 'Tandai sudah diperiksa' }}"
                                                    title="{{ $inbound->is_checked ? 'Sudah diperiksa oleh ' . ($inbound->checked_by ?: '-') . ($inbound->checked_at ? ' (' . $inbound->checked_at->format('d/m/Y H:i') . ')' : '') . ' — klik untuk batalkan' : 'Tandai sudah diperiksa' }}">
                                                @if($inbound->is_checked)
                                                    <i class="feather icon-check"></i>
                                                @else
                                                    <i class="feather icon-square"></i>
                                                @endif
                                            </button>
                                        </form>
                                        <div class="checked-by-meta text-muted mt-1 {{ ($inbound->is_checked && $inbound->checked_by) ? '' : 'd-none' }}" style="font-size: 10px;">{{ ($inbound->is_checked && $inbound->checked_by) ? $inbound->checked_by : '' }}</div>
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('inbound.pdf', $inbound->id) }}"
                                            class="text-danger me-2"
                                            title="Download PDF">
                                                <i class="feather icon-download f-18"></i>
                                        </a>
                                        @if($inbound->status == 'pending' || $inbound->status == 'partial')
                                            <a href="{{ route('gudang-product.create', ['inbound_id' => $inbound->id]) }}"
                                                class="btn btn-sm btn-primary py-0 px-2 me-1 text-white shadow-sm"
                                                title="Tempatkan barang ke rak gudang">
                                                    <i class="feather icon-box me-1"></i> Masuk Rak
                                            </a>
                                            <a href="{{ route('inbound.edit', $inbound->id) }}"
                                            class="text-success me-2"
                                            title="Edit">
                                                <i class="feather icon-edit f-18"></i>
                                            </a>
                                            <form action="{{ route('inbound.cancel', $inbound->id) }}"
                                                method="POST"
                                                class="d-inline me-2">
                                                @csrf
                                                @method('PATCH')

                                                <button type="submit"
                                                        class="btn p-0 border-0 bg-transparent text-warning"
                                                        title="Cancel"
                                                        onclick="return confirm('Batalkan inbound ini?')">
                                                    <i class="feather icon-x-circle f-18"></i>
                                                </button>
                                            </form>

                                        @elseif($inbound->status == 'stored' && auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                            <a href="{{ route('inbound.edit', $inbound->id) }}"
                                               class="text-warning me-2"
                                               title="Edit Barang Masuk Stored (Khusus Super Admin)">
                                                <i class="feather icon-edit f-18"></i>
                                            </a>
                                        @endif
                                        <a href="{{ route('inbound.print', $inbound->id) }}"
                                           class="text-info me-2"
                                           title="Print Barang Masuk"
                                           target="_blank">
                                            <i class="feather icon-printer f-18"></i>
                                        </a>
                                        @if(! (auth()->user()?->hasRole(\App\Models\User::ROLE_GUDANG) && ! auth()->user()?->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN])))
                                            <button type="button"
                                                    class="btn p-0 border-0 bg-transparent text-danger btn-delete-inbound"
                                                    data-inbound-name="{{ $inbound->id }}"
                                                    data-inbound-action="{{ route('inbound.destroy', $inbound->id) }}"
                                                    title="Hapus">
                                                <i class="feather icon-trash-2 f-18"></i>
                                            </button>
                                        @endif

                                    </td>
                                </tr>
                            @empty
                            @endforelse
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Hapus Barang Masuk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                Apakah Anda yakin ingin menghapus data
                <strong id="deleteInboundName"></strong> ?
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Batal
                </button>

                <form id="deleteForm" method="POST">
                    @csrf
                    @method('DELETE')

                    <button type="submit" class="btn btn-danger" id="btnConfirmDelete">
                        Hapus
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

@endsection

@push('scripts')

<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script>
$(function () {

    const table = $('#inbound-table').DataTable({
        pageLength: 25,
        order: [], // Pertahankan urutan data dari server (terbaru di paling atas)
        language: {
            emptyTable: 'Belum ada data barang masuk.'
        },
        columnDefs: [
            {
                orderable: false,
                targets: [11, 12]
            }
        ]
    });

    // Filter Status (kolom 10) + Filter khusus "Belum di rak" (kolom 9 & 10)
    $('#filterStatus').on('change', function () {
        const val = this.value || '';
        if (val === 'belum_di_rak') {
            table.column(10).search('').draw();
        } else {
            table.column(10).search(val).draw();
        }
    });

    // Filter Supplier (kolom 4)
    $('#filterSupplier').on('change', function () {
        table.column(4).search(this.value).draw();
    });

    // Filter Khusus: Status "Belum di rak" & Rentang Periode Tanggal Masuk (kolom 1: dd/mm/yyyy)
    $.fn.dataTable.ext.search.push(function (settings, data) {
        if (settings.nTable && settings.nTable.id !== 'inbound-table') {
            return true;
        }

        // 1. Cek Filter Status "Belum di rak"
        if ($('#filterStatus').val() === 'belum_di_rak') {
            const rakText = (data[9] || '').toLowerCase();
            const statusText = (data[10] || '').toLowerCase();
            const isCancelled = statusText.includes('cancel');
            const isUnracked = rakText.includes('belum di rak') || statusText.includes('pending') || statusText.includes('partial');
            if (isCancelled || !isUnracked) {
                return false;
            }
        }

        // 2. Cek Filter Rentang Tanggal Masuk
        const startDate = $('#filterStartDate').val();
        const endDate = $('#filterEndDate').val();
        if (!startDate && !endDate) {
            return true;
        }

        const raw = (data[1] || '').trim();
        let rowIso = '';
        const dmyMatch = raw.match(/(\d{2})\/(\d{2})\/(\d{4})/);
        if (dmyMatch) {
            rowIso = `${dmyMatch[3]}-${dmyMatch[2]}-${dmyMatch[1]}`;
        } else {
            const isoMatch = raw.match(/(\d{4}-\d{2}-\d{2})/);
            if (isoMatch) {
                rowIso = isoMatch[1];
            }
        }

        if (!rowIso) {
            return false;
        }
        if (startDate && rowIso < startDate) {
            return false;
        }
        if (endDate && rowIso > endDate) {
            return false;
        }
        return true;
    });

    $('#filterStartDate, #filterEndDate').on('change', function () {
        table.draw();
    });

    // Reset Filter
    $('#resetFilter').on('click', function () {

        $('#filterStatus').val('').trigger('change.select2');
        $('#filterSupplier').val('').trigger('change.select2');
        $('#filterStartDate').val('');
        $('#filterEndDate').val('');

        table.search('').columns().search('').draw();
    });

    // Modal delete
    $(document).on('click', '.btn-delete-inbound', function () {
        const inboundName = $(this).attr('data-inbound-name') || this.dataset.inboundName;
        const inboundAction = $(this).attr('data-inbound-action') || this.dataset.inboundAction;

        $('#deleteInboundName').text(inboundName);
        $('#deleteForm').attr('action', inboundAction);
        $('#btnConfirmDelete').prop('disabled', false).text('Hapus');

        const modalEl = document.getElementById('deleteModal');
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.show();
        } else {
            $('#deleteModal').modal('show');
        }
    });

    $('#deleteForm').on('submit', function () {
        $('#btnConfirmDelete').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Menghapus...');
    });

    // AJAX toggle status "Diperiksa" tanpa reload halaman (posisi scroll, halaman DataTables & filter tetap terjaga)
    function showInboundCheckError(message) {
        let toastEl = document.getElementById('inbound-check-toast');
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.id = 'inbound-check-toast';
            toastEl.className = 'alert alert-danger shadow-sm position-fixed';
            toastEl.style.cssText = 'bottom: 20px; right: 20px; z-index: 1080; max-width: 340px; margin: 0;';
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = message;
        toastEl.classList.remove('d-none');
        clearTimeout(toastEl._hideTimer);
        toastEl._hideTimer = setTimeout(function () {
            toastEl.classList.add('d-none');
        }, 4000);
    }

    $(document).on('submit', '.form-toggle-check-inbound', async function (e) {
        e.preventDefault();

        const form = this;
        const $td = $(form).closest('td');
        const btn = form.querySelector('.btn-toggle-check-inbound');
        if (!btn || btn.disabled) {
            return;
        }

        const prevHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: new FormData(form),
                credentials: 'same-origin'
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const data = await response.json();
            if (!data || !data.success) {
                throw new Error('Invalid response');
            }

            const isChecked = Boolean(data.is_checked);
            btn.classList.toggle('btn-success', isChecked);
            btn.classList.toggle('btn-outline-secondary', !isChecked);
            btn.setAttribute('aria-pressed', isChecked ? 'true' : 'false');
            btn.setAttribute('aria-label', isChecked ? 'Batalkan status diperiksa' : 'Tandai sudah diperiksa');
            btn.innerHTML = isChecked
                ? '<i class="feather icon-check"></i>'
                : '<i class="feather icon-square"></i>';

            const checkedBy = data.checked_by || '';
            const checkedAt = data.checked_at ? (' (' + data.checked_at + ')') : '';
            btn.title = isChecked
                ? ('Sudah diperiksa oleh ' + (checkedBy || '-') + checkedAt + ' — klik untuk batalkan')
                : 'Tandai sudah diperiksa';

            const metaEl = $td.find('.checked-by-meta')[0];
            if (metaEl) {
                if (isChecked && checkedBy) {
                    metaEl.textContent = checkedBy;
                    metaEl.classList.remove('d-none');
                } else {
                    metaEl.textContent = '';
                    metaEl.classList.add('d-none');
                }
            }

            if ($td.length) {
                table.cell($td[0]).invalidate('dom');
            }
        } catch (err) {
            btn.innerHTML = prevHtml;
            showInboundCheckError('Gagal memperbarui status ceklis. Silakan coba lagi.');
        } finally {
            btn.disabled = false;
        }
    });

});
</script>

@endpush