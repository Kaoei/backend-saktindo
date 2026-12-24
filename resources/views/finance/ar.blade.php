@extends('layouts.dashboard', [
    'title' => 'Accounts Receivable (Piutang)',
    'pageTitle' => 'Accounts Receivable (Piutang)',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.index').'">Finance</a></li><li class="breadcrumb-item">Piutang</li>',
])

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status') || session('success'))
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>{{ session('status') ?? session('success') }}</div>
                    @if(session('ar_batch_receipt_url'))
                        <a href="{{ session('ar_batch_receipt_url') }}" target="_blank" class="btn btn-sm btn-dark fw-semibold">
                            <i class="feather icon-printer me-1"></i> Cetak Bukti Pelunasan Gabungan ({{ session('ar_batch_code') }})
                        </a>
                    @endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @php
            $activePrintParams = array_filter([
                'search' => request('search'),
                'ppn_type' => request('ppn_type'),
                'tax_type' => request('tax_type'),
                'status' => request('status'),
                'revised_only' => request()->boolean('revised_only') ? '1' : null,
                'start_date' => request('start_date'),
                'end_date' => request('end_date'),
            ], fn ($v) => $v !== null && $v !== '');

            $settlementDateParams = array_filter([
                'type' => 'ar',
                'entity' => request('tax_type'),
                'start_date' => request('start_date'),
                'end_date' => request('end_date'),
            ], fn ($v) => $v !== null && $v !== '');
        @endphp

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h5 class="card-title mb-0 fw-semibold">Daftar Tagihan Piutang Customer</h5>
                    <div class="btn-group">
                        <a href="{{ route('finance.ar.print', $activePrintParams) }}" target="_blank" class="btn btn-sm btn-outline-dark fw-semibold" title="Print Laporan Daftar Piutang sesuai filter aktif">
                            <i class="feather icon-printer me-1"></i> Print Laporan Piutang
                        </a>
                        <button type="button" class="btn btn-sm btn-outline-dark dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" data-toggle="dropdown" aria-expanded="false">
                            <span class="visually-hidden">Pilih Laporan</span>
                        </button>
                        <ul class="dropdown-menu">
                            <li>
                                <a class="dropdown-item fw-semibold text-primary" href="{{ route('finance.ar.print', $activePrintParams) }}" target="_blank">
                                    <i class="feather icon-file-text me-1"></i> Daftar Piutang Sesuai Filter (PDF)
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header">Laporan Pelunasan Piutang</h6></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', $settlementDateParams) }}" target="_blank">Semua Metode</a></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', array_merge($settlementDateParams, ['payment_group' => 'tf_bca'])) }}" target="_blank">Per TF BCA</a></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', array_merge($settlementDateParams, ['payment_group' => 'tf_mandiri'])) }}" target="_blank">Per Mandiri</a></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', array_merge($settlementDateParams, ['payment_group' => 'qris'])) }}" target="_blank">Per QRIS</a></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', array_merge($settlementDateParams, ['payment_group' => 'cash'])) }}" target="_blank">Per Cash</a></li>
                            <li><a class="dropdown-item" href="{{ route('finance.report.print', array_merge($settlementDateParams, ['payment_group' => 'giro'])) }}" target="_blank">Per Giro</a></li>
                        </ul>
                    </div>
                    @if(auth()->user()?->canConfirmPayment())
                        <button type="button" id="btn-open-batch-payment" class="btn btn-sm btn-success text-white fw-semibold" data-bs-toggle="modal" data-bs-target="#batchPaymentModal" data-toggle="modal" data-target="#batchPaymentModal" disabled>
                            <i class="feather icon-check-square me-1"></i> Pelunasan Sekaligus (<span id="selected-ar-count">0</span>)
                        </button>
                        <button type="button" id="btn-clear-ar-selection" class="btn btn-sm btn-outline-secondary d-none" title="Kosongkan semua invoice yang dipilih">
                            <i class="feather icon-x me-1"></i> Kosongkan Pilihan
                        </button>
                    @endif
                </div>
            </div>

            {{-- Filter Bar dengan Periode Tanggal --}}
            <div class="card-body border-bottom bg-light py-3">
                <form method="GET" action="{{ route('finance.ar') }}" id="ar-filter-form">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4 col-xl-3">
                            <label for="ar-filter-search" class="form-label small fw-semibold text-dark mb-1">Cari Invoice / Faktur / Customer</label>
                            <input type="text" id="ar-filter-search" name="search" value="{{ request('search') }}" class="form-control form-control-sm bg-white" placeholder="Cari invoice / faktur / customer...">
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="ar-filter-start" class="form-label small fw-semibold text-dark mb-1">Dari Tanggal</label>
                            <input type="date" id="ar-filter-start" name="start_date" value="{{ request('start_date') }}" class="form-control form-control-sm bg-white">
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <label for="ar-filter-end" class="form-label small fw-semibold text-dark mb-1">Sampai Tanggal</label>
                            <input type="date" id="ar-filter-end" name="end_date" value="{{ request('end_date') }}" class="form-control form-control-sm bg-white">
                        </div>
                        <div class="col-6 col-md-3 col-xl-1">
                            <label for="ar-filter-ppn" class="form-label small fw-semibold text-dark mb-1">Pajak</label>
                            <select id="ar-filter-ppn" name="ppn_type" class="form-select form-select-sm bg-white no-select2" onchange="this.form.submit()">
                                <option value="">Semua</option>
                                <option value="ppn" @selected(request('ppn_type') === 'ppn')>PPN</option>
                                <option value="non_ppn" @selected(request('ppn_type') === 'non_ppn')>Non-PPN</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <label for="ar-filter-entity" class="form-label small fw-semibold text-dark mb-1">Entitas</label>
                            <select id="ar-filter-entity" name="tax_type" class="form-select form-select-sm bg-white no-select2" onchange="this.form.submit()">
                                <option value="">Semua Entitas</option>
                                <option value="js" @selected(request('tax_type') === 'js')>JS</option>
                                <option value="sjb" @selected(request('tax_type') === 'sjb')>Semua SJB</option>
                                <option value="sjb_pajak" @selected(request('tax_type') === 'sjb_pajak')>SJB Pajak</option>
                                <option value="sjb_non_pajak" @selected(request('tax_type') === 'sjb_non_pajak')>SJB Non Pajak</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-2">
                            <label for="ar-filter-status" class="form-label small fw-semibold text-dark mb-1">Status</label>
                            <select id="ar-filter-status" name="status" class="form-select form-select-sm bg-white no-select2" onchange="this.form.submit()">
                                <option value="">Aktif (Belum &amp; Lunas)</option>
                                <option value="outstanding" @selected(request('status') === 'outstanding')>Outstanding</option>
                                <option value="partial" @selected(request('status') === 'partial')>Sebagian (Partial)</option>
                                <option value="paid" @selected(request('status') === 'paid')>Lunas</option>
                                <option value="cancelled" @selected(request('status') === 'cancelled')>Dibatalkan / Dialihkan</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
                        <div class="d-flex flex-wrap align-items-center gap-3 small">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="filter-revised-only" name="revised_only" value="1" @checked(request()->boolean('revised_only')) onchange="this.form.submit()">
                                <label class="form-check-label text-dark" for="filter-revised-only">Hanya Sudah Diubah</label>
                            </div>
                            @if(isset($arSummary))
                                <span class="text-muted">
                                    Total: <strong class="text-dark">{{ number_format($arSummary['count']) }}</strong> invoice
                                    &bull; Tagihan: <strong class="text-primary">Rp {{ number_format($arSummary['total_tagihan'], 0, ',', '.') }}</strong>
                                    &bull; Sisa Outstanding: <strong class="text-danger">Rp {{ number_format($arSummary['total_outstanding'], 0, ',', '.') }}</strong>
                                </span>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                                <i class="feather icon-filter me-1"></i> Terapkan Filter
                            </button>
                            @if(request()->hasAny(['search', 'ppn_type', 'tax_type', 'status', 'revised_only', 'start_date', 'end_date']))
                                <a href="{{ route('finance.ar') }}" class="btn btn-sm btn-outline-secondary fw-semibold">
                                    <i class="feather icon-rotate-ccw me-1"></i> Reset
                                </a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="ar-table" class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 36px;">
                                    <input type="checkbox" id="select-all-ar-invoices" class="form-check-input" title="Pilih semua piutang belum lunas">
                                </th>
                                <th>No. Invoice</th>
                                <th>No. Faktur Pajak</th>
                                <th>Customer</th>
                                <th>Tgl Invoice</th>
                                <th>Jatuh Tempo</th>
                                <th class="text-end">Total Tagihan</th>
                                <th class="text-end">Dibayar</th>
                                <th class="text-end">Outstanding</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($invoices as $invoice)
                                @php
                                    $canConfirm = (bool) auth()->user()?->canConfirmPayment();
                                    $canBatchPay = $canConfirm && $invoice->status !== 'paid' && $invoice->status !== 'cancelled' && (float) $invoice->outstanding_amount > 0;
                                    $isNearbyOrder = ($invoice->salesOrder?->sales_type === 'nearby_store');
                                    $isWalkInCustomer = \App\Models\Master_customer::isWalkInCustomerName($invoice->salesOrder?->customer_name)
                                        || \App\Models\Master_customer::isWalkInCustomerName($invoice->salesOrder?->customer?->nama_customer);
                                    $entityLabel = $isNearbyOrder
                                        ? ($invoice->tax_type === 'sjb_pajak' ? 'NEARBY PAJAK' : 'NEARBY NON PAJAK')
                                        : strtoupper(str_replace('_', ' ', (string) $invoice->tax_type));
                                @endphp
                                <tr data-invoice-id="{{ $invoice->id }}" data-can-batch-pay="{{ $canBatchPay ? '1' : '0' }}">
                                    <td class="text-center">
                                        @if($canBatchPay)
                                            <input type="checkbox"
                                                   class="form-check-input ar-invoice-checkbox"
                                                   value="{{ $invoice->id }}"
                                                   data-number="{{ $invoice->invoice_number }}"
                                                   data-customer="{{ $invoice->salesOrder->customer_name ?? '-' }}"
                                                   data-outstanding="{{ (float) $invoice->outstanding_amount }}"
                                                   aria-label="Pilih {{ $invoice->invoice_number }}">
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <a href="{{ route('finance.showPiutang', $invoice->id) }}" class="fw-semibold text-primary text-decoration-none">
                                                {{ $invoice->invoice_number }}
                                            </a>
                                            <span class="badge {{ str_starts_with((string) $invoice->tax_type, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}" style="font-size: 9px;">
                                                {{ $entityLabel }}
                                            </span>
                                            @if(($invoice->invoice_type ?? '') === 'gabungan')
                                                <span class="badge bg-secondary" style="font-size: 9px;">GABUNGAN</span>
                                            @endif
                                            @if($isWalkInCustomer && $invoice->status !== 'paid' && $invoice->status !== 'cancelled')
                                                <span class="badge bg-dark text-white" style="font-size: 9px;" title="Transaksi Walk-In / Cash menunggu konfirmasi metode pembayaran dari Finance">CASH / PERLU KONFIRMASI</span>
                                            @endif
                                            @if($invoice->is_revised)
                                                <span
                                                    class="badge bg-warning text-dark"
                                                    style="font-size: 9px;"
                                                    title="Diubah {{ $invoice->revised_at ? $invoice->revised_at->format('d/m/Y H:i') : '' }} oleh {{ $invoice->revised_by ?? 'Admin' }}{{ $invoice->revision_note ? ' — ' . $invoice->revision_note : '' }}"
                                                >
                                                    Sudah Diubah{{ ($invoice->revision_count ?? 0) > 1 ? ' (' . $invoice->revision_count . 'x)' : '' }}
                                                </span>
                                            @endif
                                        </div>
                                        @if(!empty($invoice->transferred_from_display))
                                            <div class="small text-muted mt-1" title="Pindahan dari: {{ $invoice->transferred_from_display }}">
                                                Dari JS: {{ \Illuminate\Support\Str::limit($invoice->transferred_from_display, 42) }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="small {{ !empty($invoice->faktur_number) ? 'fw-semibold text-dark' : 'text-muted' }}">
                                                {{ $invoice->faktur_number ?: '-' }}
                                            </span>
                                            <button type="button"
                                                    class="btn btn-sm btn-link p-0 text-primary btn-edit-faktur-pajak"
                                                    data-number="{{ $invoice->invoice_number }}"
                                                    data-faktur="{{ $invoice->faktur_number ?? '' }}"
                                                    data-action="{{ route('finance.invoices.update-faktur', $invoice->id) }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editFakturPajakArModal"
                                                    data-toggle="modal"
                                                    data-target="#editFakturPajakArModal"
                                                    title="Input / Edit No. Faktur Pajak">
                                                <i class="feather icon-edit-2" style="font-size: 13px;"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td>{{ $invoice->salesOrder->customer_name ?? '-' }}</td>
                                    <td>{{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d/m/Y') }}</td>
                                    <td>{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') : '-' }}</td>
                                    <td class="text-end">Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td>
                                    <td class="text-end text-success">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</td>
                                    <td class="text-end text-danger fw-bold">Rp {{ number_format($invoice->outstanding_amount, 0, ',', '.') }}</td>
                                    <td>
                                        @if($invoice->status === 'paid')
                                            <span class="badge bg-success">Lunas</span>
                                        @elseif($invoice->status === 'partial')
                                            <span class="badge bg-info text-dark">Sebagian</span>
                                        @elseif($invoice->status === 'outstanding')
                                            <span class="badge bg-warning text-dark">Outstanding</span>
                                        @else
                                            <span class="badge bg-secondary">{{ ucfirst($invoice->status) }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex flex-wrap justify-content-center gap-1">
                                            <a href="{{ route('finance.showPiutang', $invoice->id) }}" class="btn btn-sm btn-outline-secondary" title="Detail Piutang">
                                                <i class="feather icon-eye"></i>
                                            </a>
                                            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-edit-ar"
                                                        title="Edit Piutang (Khusus Super Admin)"
                                                        data-action="{{ route('finance.ar.update', $invoice->id) }}"
                                                        data-number="{{ $invoice->invoice_number }}"
                                                        data-customer="{{ $invoice->salesOrder->customer_name ?? '-' }}"
                                                        data-invoice-date="{{ $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->format('Y-m-d') : '' }}"
                                                        data-due-date="{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d') : '' }}"
                                                        data-faktur="{{ $invoice->faktur_number ?? '' }}"
                                                        data-total="{{ (float) $invoice->grand_total }}"
                                                        data-paid="{{ (float) $invoice->paid_amount }}">
                                                    <i class="feather icon-edit"></i> Edit
                                                </button>
                                            @endif
                                            <a href="{{ route('finance.invoices.print', ['invoice' => $invoice->id, 'mode' => 'html']) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Print Invoice (Pilih Printer &amp; Ukuran Kertas)">
                                                <i class="feather icon-printer"></i> Invoice
                                            </a>
                                            @if((float) $invoice->paid_amount > 0 || $invoice->status === 'paid')
                                                @php
                                                    $invBatchCode = $invoice->payments
                                                        ?->reverse()
                                                        ->first(fn ($p) => !empty($p->batch_code) && (($arBatchCounts[$p->batch_code] ?? 0) > 1))
                                                        ?->batch_code;
                                                @endphp
                                                @if($invBatchCode)
                                                    <a href="{{ route('finance.ar.batch-receipt', $invBatchCode) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Print Bukti Pelunasan Gabungan ({{ $invBatchCode }})">
                                                        <i class="feather icon-file-text"></i> Bukti Gabungan
                                                    </a>
                                                @else
                                                    <a href="{{ route('finance.invoices.receipt', $invoice->id) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Print Bukti Pelunasan (PDF)">
                                                        <i class="feather icon-file-text"></i> Bukti
                                                    </a>
                                                @endif
                                            @endif
                                            @if($invoice->status !== 'paid' && $invoice->status !== 'cancelled' && $invoice->outstanding_amount > 0)
                                                @if($canConfirm)
                                                    <button type="button" class="btn btn-sm btn-success btn-pay text-white"
                                                            data-id="{{ $invoice->id }}"
                                                            data-number="{{ $invoice->invoice_number }}"
                                                            data-customer="{{ $invoice->salesOrder->customer_name ?? '-' }}"
                                                            data-tax-type="{{ $invoice->tax_type }}"
                                                            data-due-date="{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') : '-' }}"
                                                            data-outstanding="{{ $invoice->outstanding_amount }}"
                                                            data-action="{{ route('finance.payment.store', $invoice->id) }}">
                                                        Konfirmasi Pelunasan
                                                    </button>
                                                @endif
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-send-ar-email"
                                                        data-id="{{ $invoice->id }}"
                                                        data-number="{{ $invoice->invoice_number }}"
                                                        data-customer="{{ $invoice->salesOrder->customer_name ?? '-' }}"
                                                        data-email="{{ $invoice->salesOrder?->customer?->email ?? '' }}"
                                                        data-action="{{ route('finance.invoices.send-email', $invoice->id) }}"
                                                        title="Kirim Tagihan by Email">
                                                    <i class="feather icon-mail"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if(method_exists($invoices, 'links'))
                    <div class="d-flex justify-content-end mt-3">
                        {{ $invoices->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
<div class="modal fade" id="editArModal" tabindex="-1" aria-labelledby="editArModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formEditArModal" action="" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold" id="editArModalLabel">Edit Piutang (AR)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3 bg-light p-2 rounded">
                    <div class="col-6">
                        <label class="form-label text-muted mb-0 small">No. Invoice</label>
                        <div class="fw-bold text-dark" id="edit-ar-number">-</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label text-muted mb-0 small">Customer</label>
                        <div class="fw-bold text-dark" id="edit-ar-customer">-</div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="edit-ar-invoice-date" class="form-label fw-semibold">Tanggal Invoice <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_date" id="edit-ar-invoice-date" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="edit-ar-due-date" class="form-label fw-semibold">Jatuh Tempo</label>
                        <input type="date" name="due_date" id="edit-ar-due-date" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="edit-ar-faktur" class="form-label fw-semibold">No. Faktur Pajak</label>
                    <input type="text" name="faktur_number" id="edit-ar-faktur" class="form-control" maxlength="255">
                </div>
                <div class="mb-3">
                    <label for="edit-ar-total" class="form-label fw-semibold">Total Tagihan (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="grand_total" id="edit-ar-total" class="form-control" min="0" step="0.01" required>
                    <small class="text-muted">Sudah terbayar: <strong class="text-success" id="edit-ar-paid-label">Rp 0</strong>.</small>
                </div>
                <div class="mb-0">
                    <label for="edit-ar-notes" class="form-label fw-semibold">Catatan Revisi</label>
                    <input type="text" name="notes" id="edit-ar-notes" class="form-control" placeholder="Alasan perubahan data piutang...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditAr">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form id="arPaymentModalForm" action="" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="type" value="ar">
            <input type="hidden" name="id" id="modal-invoice-id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="paymentModalLabel">Konfirmasi &amp; Catat Pelunasan Piutang</h5>
                <button type="button" class="btn-close close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label text-muted mb-0">No. Invoice</label>
                    <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-invoice-number" readonly>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label text-muted mb-0">Nama Customer</label>
                        <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-customer-name" readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label text-muted mb-0">Jatuh Tempo</label>
                        <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-due-date" readonly>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted mb-0">Sisa Tagihan (Outstanding)</label>
                    <input type="text" class="form-control-plaintext text-danger fw-bold p-0 fs-5" id="modal-invoice-outstanding" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="mb-3">
                    <label for="ar-modal-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                    <select name="method" id="ar-modal-payment-method" class="form-select" required>
                        <option value="">-- Pilih Metode Pembayaran --</option>
                        <option value="cash">Tunai / Cash</option>
                        <option value="transfer_bank">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="giro">Giro / Cheque</option>
                    </select>
                </div>

                <!-- Detail Giro Container -->
                <div id="ar-modal-giro-fields" class="card bg-light border p-3 mb-3" style="display: none;">
                    <div class="d-flex align-items-center mb-2">
                        <i class="feather icon-credit-card text-primary me-2"></i>
                        <h6 class="mb-0 fw-bold text-primary">Detail Warkat Giro</h6>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
                            <input type="text" name="bank_name" id="ar-modal-giro-bank" class="form-control form-control-sm" placeholder="Contoh: BCA / Mandiri / BRI">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">No. Bilyet Giro <span class="text-danger">*</span></label>
                            <input type="text" name="giro_number" id="ar-modal-giro-number" class="form-control form-control-sm" placeholder="Nomor Bilyet Giro">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Tgl Jatuh Tempo Giro <span class="text-danger">*</span></label>
                            <input type="date" name="giro_due_date" id="ar-modal-giro-due-date" class="form-control form-control-sm" value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Status Giro <span class="text-danger">*</span></label>
                            <select name="giro_status" id="ar-modal-giro-status" class="form-select form-select-sm">
                                <option value="pending">Pending (Menunggu Jatuh Tempo)</option>
                                <option value="cleared">Cleared (Langsung Cair)</option>
                                <option value="rejected">Rejected (Ditolak)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="ar-modal-receiving-account" class="form-label fw-semibold">Kas / Rekening Penerimaan <span class="text-danger">*</span></label>
                    <select name="receiving_account" id="ar-modal-receiving-account" class="form-select" required>
                        <option value="">-- Pilih Kas / Rekening Penerimaan --</option>
                        <optgroup label="Kas / Tunai">
                            <option value="js">Kas / Tunai JS</option>
                            <option value="sjb">Kas / Tunai SJB</option>
                        </optgroup>
                        <optgroup label="Rekening Bank">
                            <option value="bca_sjb">BCA SJB</option>
                            <option value="mandiri_sjb">Mandiri SJB</option>
                            <option value="bca_js">BCA JS</option>
                            <option value="mandiri_js">Mandiri JS</option>
                        </optgroup>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nomor Referensi (Opsional)</label>
                    <input type="text" name="reference_number" class="form-control" placeholder="Contoh: No. Transfer Bank / Bukti Setor">
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                        <label for="modal-payment-amount" class="form-label mb-0" id="ar-modal-amount-label">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                        <button type="button" id="btn-ar-modal-exact-cash" class="btn btn-xs btn-outline-secondary" style="display: none;">Uang Pas</button>
                    </div>
                    <input type="number" name="amount" id="modal-payment-amount" class="form-control" min="0" step="any" required>
                    <small class="form-text text-muted mt-1" id="ar-modal-cash-hint" style="display: none;">
                        Masukkan uang tunai yang diterima dari customer (contoh: tagihan 30.000, bayar 50.000 &rarr; kembalian 20.000).
                    </small>
                </div>
                <div id="ar-modal-cash-change-box" class="border rounded p-3 mb-3 bg-light" style="display: none;">
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Tagihan Efektif</span>
                        <span class="fw-semibold text-dark" id="ar-cash-net-due">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Nominal Bayar (Uang Diterima)</span>
                        <span class="fw-semibold text-dark" id="ar-cash-received">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-2">
                        <span class="text-muted">Nominal Dibukukan (Pelunasan)</span>
                        <span class="fw-semibold text-primary" id="ar-cash-booked">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold text-dark" id="ar-cash-change-label">Kembalian</span>
                        <span class="fw-bold fs-5 text-success" id="ar-cash-change-amount">Rp 0</span>
                    </div>
                </div>
                <div class="card bg-light border p-2 mb-3">
                    <div class="fw-semibold small text-dark mb-1">Penghapusan Selisih / Pembulatan (Opsional)</div>
                    <div class="row g-2">
                        <div class="col-6">
                            <select name="rounding_type" id="ar-modal-rounding-type" class="form-select form-select-sm">
                                <option value="none">Tidak Ada Selisih</option>
                                <option value="underpayment">Hapus Sisa Selisih (Write-off)</option>
                                <option value="overpayment">Kelebihan Bayar</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input type="number" name="rounding_amount" id="ar-modal-rounding-amount" class="form-control form-control-sm" min="0" step="any" value="0" placeholder="Nominal selisih">
                        </div>
                    </div>
                    <small class="text-muted mt-1 d-block" style="font-size: 11px;">Contoh: jika sisa Rp 100,01 atau Rp 0,06, isi nominal selisih &amp; pilih <strong>Hapus Sisa Selisih</strong> agar status langsung Lunas.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label">Catatan (Opsional)</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Catatan tambahan"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                <button type="submit" id="btn-submit-ar-payment" class="btn btn-success fw-semibold">Konfirmasi &amp; Simpan Pelunasan</button>
            </div>
        </form>
    </div>
</div>
<!-- Modal Kirim Email Tagihan AR -->
<div class="modal fade" id="sendInvoiceEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="formSendInvoiceEmail" action="">
                @csrf
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title text-white fw-bold"><i class="feather icon-mail me-1"></i> Kirim Ulang Tagihan by Email</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">No. Invoice</label>
                        <input type="text" class="form-control" id="emailModalInvoiceNumber" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Customer</label>
                        <input type="text" class="form-control" id="emailModalCustomerName" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Tujuan <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" id="emailModalRecipient" placeholder="contoh: finance@perusahaan.com" required>
                        <small class="text-muted">Tagihan invoice dan rekening pembayaran akan dikirim ke email ini.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pesan Tambahan (Opsional)</label>
                        <textarea name="message" class="form-control" rows="3" placeholder="Pesan khusus untuk client"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="feather icon-send me-1"></i> Kirim Email Tagihan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal Pelunasan Piutang Sekaligus (Batch Payment) -->
<div class="modal fade" id="batchPaymentModal" tabindex="-1" aria-labelledby="batchPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="arBatchPaymentForm" action="{{ route('finance.payment.batch') }}" method="POST" class="modal-content">
            @csrf
            <div id="batch-ar-hidden-inputs"></div>
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title text-white fw-semibold" id="batchPaymentModalLabel">
                    <i class="feather icon-check-square me-1"></i> Pelunasan Piutang Sekaligus (<span id="batch-modal-count">0</span> Invoice)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border mb-3">
                    <div class="fw-semibold text-dark mb-1">Daftar Invoice yang Akan Dilunasi:</div>
                    <div id="batch-modal-list" class="small text-secondary">Belum ada invoice dipilih.</div>
                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                        <span class="fw-semibold">Total Pelunasan Gabungan:</span>
                        <span class="fs-5 fw-bold text-success" id="batch-modal-total">Rp 0</span>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Pembayaran <span class="text-danger">*</span></label>
                        <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="batch-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                        <select name="method" id="batch-payment-method" class="form-select" required>
                            <option value="">-- Pilih Metode Pembayaran --</option>
                            <option value="cash">Tunai / Cash</option>
                            <option value="transfer_bank">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                            <option value="giro">Giro / Cheque</option>
                        </select>
                    </div>

                    <div id="batch-giro-fields" class="col-12" style="display: none;">
                        <div class="card bg-light border p-3 mb-0">
                            <h6 class="mb-2 fw-bold text-primary">Detail Warkat Giro</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
                                    <input type="text" name="bank_name" id="batch-giro-bank" class="form-control form-control-sm" placeholder="Contoh: BCA / Mandiri">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">No. Bilyet Giro <span class="text-danger">*</span></label>
                                    <input type="text" name="giro_number" id="batch-giro-number" class="form-control form-control-sm" placeholder="Nomor Bilyet Giro">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Tgl Jatuh Tempo Giro <span class="text-danger">*</span></label>
                                    <input type="date" name="giro_due_date" id="batch-giro-due-date" class="form-control form-control-sm" value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Status Giro</label>
                                    <select name="giro_status" class="form-select form-select-sm">
                                        <option value="pending">Pending (Menunggu Jatuh Tempo)</option>
                                        <option value="cleared">Cleared (Langsung Cair)</option>
                                        <option value="rejected">Rejected (Ditolak)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="batch-receiving-account" class="form-label fw-semibold">Kas / Rekening Penerimaan <span class="text-danger">*</span></label>
                        <select name="receiving_account" id="batch-receiving-account" class="form-select" required>
                            <option value="">-- Pilih Kas / Rekening Penerimaan --</option>
                            <optgroup label="Kas / Tunai">
                                <option value="js">Kas / Tunai JS</option>
                                <option value="sjb">Kas / Tunai SJB</option>
                            </optgroup>
                            <optgroup label="Rekening Bank">
                                <option value="bca_sjb">BCA SJB</option>
                                <option value="mandiri_sjb">Mandiri SJB</option>
                                <option value="bca_js">BCA JS</option>
                                <option value="mandiri_js">Mandiri JS</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nomor Referensi (Opsional)</label>
                        <input type="text" name="reference_number" class="form-control" placeholder="No. Transfer / Bukti Setor">
                    </div>
                    <div class="col-12" id="batch-cash-fields" style="display: none;">
                        <div class="border rounded p-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                <label for="batch-cash-received" class="form-label fw-semibold mb-0">Nominal Bayar / Uang Tunai Diterima (Rp) <span class="text-danger">*</span></label>
                                <button type="button" id="btn-batch-exact-cash" class="btn btn-xs btn-outline-secondary">Uang Pas</button>
                            </div>
                            <input type="number" name="cash_received" id="batch-cash-received" class="form-control" min="0" step="any" placeholder="Contoh: 50000">
                            <small class="form-text text-muted">
                                Masukkan uang tunai yang diterima dari customer (boleh lebih besar dari total tagihan untuk menghitung kembalian).
                            </small>
                            <div class="mt-2 pt-2 border-top small">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-muted">Total Tagihan Gabungan</span>
                                    <span class="fw-semibold text-dark" id="batch-cash-net-due">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-muted">Uang Tunai Diterima</span>
                                    <span class="fw-semibold text-dark" id="batch-cash-received-display">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                                    <span class="fw-bold text-dark" id="batch-cash-change-label">Kembalian</span>
                                    <span class="fw-bold fs-6 text-success" id="batch-cash-change-amount">Rp 0</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Catatan (Opsional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Catatan pelunasan batch"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                <button type="submit" id="btn-submit-batch-payment" class="btn btn-success fw-semibold">
                    <i class="feather icon-check-circle me-1"></i> Proses Pelunasan Sekaligus
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Input / Edit No. Faktur Pajak -->
<div class="modal fade" id="editFakturPajakArModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="formEditFakturPajakAr" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Input / Ubah No. Faktur Pajak</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">No. Invoice</label>
                    <input type="text" class="form-control" id="fakturArInvoiceNumber" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">No. Seri Faktur Pajak</label>
                    <input type="text" name="faktur_number" id="fakturArNumberInput" class="form-control" placeholder="Contoh: 04.0026.00.48098.8182">
                    <small class="text-muted">Kosongkan untuk menghapus nomor faktur pajak.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Faktur Pajak</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(function () {
            let arTable = null;
            if ($('#ar-table').length) {
                arTable = $('#ar-table').DataTable({
                    paging: false,
                    info: false,
                    order: [],
                    language: { emptyTable: 'Tidak ada data piutang ditemukan.' },
                    columnDefs: [
                        { orderable: false, searchable: false, targets: [0, 10] }
                    ]
                });
            }

            $(document).on('click', '.btn-edit-faktur-pajak', function () {
                $('#fakturArInvoiceNumber').val($(this).data('number') || '');
                $('#fakturArNumberInput').val($(this).data('faktur') || '');
                $('#formEditFakturPajakAr').attr('action', $(this).data('action') || '');
            });

            // Batch multi-select pelunasan piutang (persisted across search, filter, and pagination via sessionStorage)
            const AR_SELECTION_STORAGE_KEY = 'finance_ar_selected_invoices_v1';
            const arBatchJustCompleted = @json((bool) session('ar_batch_code'));
            const selectedAr = new Map();
            const fmtRp = (v) => {
                const num = Math.round((Number(v) || 0) * 100) / 100;
                const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
                return 'Rp ' + new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: hasDecimals ? 2 : 0,
                    maximumFractionDigits: hasDecimals ? 2 : 0
                }).format(num);
            };

            function saveSelectedAr() {
                try {
                    const serialized = Array.from(selectedAr.entries());
                    if (serialized.length > 0) {
                        sessionStorage.setItem(AR_SELECTION_STORAGE_KEY, JSON.stringify(serialized));
                    } else {
                        sessionStorage.removeItem(AR_SELECTION_STORAGE_KEY);
                    }
                } catch (e) {}
            }

            function loadSelectedAr() {
                try {
                    if (arBatchJustCompleted) {
                        sessionStorage.removeItem(AR_SELECTION_STORAGE_KEY);
                        return;
                    }
                    const raw = sessionStorage.getItem(AR_SELECTION_STORAGE_KEY);
                    if (!raw) return;
                    const parsed = JSON.parse(raw);
                    if (!Array.isArray(parsed)) return;
                    parsed.forEach(function (entry) {
                        if (Array.isArray(entry) && entry.length === 2 && entry[0] && entry[1]) {
                            const id = String(entry[0]);
                            selectedAr.set(id, {
                                number: String(entry[1].number || id),
                                customer: String(entry[1].customer || '-'),
                                outstanding: parseFloat(entry[1].outstanding) || 0,
                            });
                        }
                    });
                } catch (e) {}
            }

            function syncVisibleArCheckboxes() {
                const $visibleCbs = $('#ar-table tbody .ar-invoice-checkbox');
                let checkedVisible = 0;

                // Prune any row currently on screen that is already paid / cancelled
                $('#ar-table tbody tr[data-invoice-id]').each(function () {
                    const rowId = String($(this).attr('data-invoice-id') || '');
                    const canPay = String($(this).attr('data-can-batch-pay') || '0') === '1';
                    if (rowId && !canPay && selectedAr.has(rowId)) {
                        selectedAr.delete(rowId);
                    }
                });

                $visibleCbs.each(function () {
                    const $cb = $(this);
                    const id = String($cb.val());
                    const isSelected = selectedAr.has(id);
                    $cb.prop('checked', isSelected);
                    if (isSelected) {
                        checkedVisible++;
                        // Keep live outstanding & metadata fresh if visible
                        selectedAr.set(id, {
                            number: $cb.data('number') || id,
                            customer: $cb.data('customer') || '-',
                            outstanding: parseFloat($cb.data('outstanding')) || 0,
                        });
                    }
                });

                $('#select-all-ar-invoices').prop('checked', $visibleCbs.length > 0 && checkedVisible === $visibleCbs.length);
            }

            let currentArBatchTotal = 0;

            function refreshBatchUI() {
                const count = selectedAr.size;
                $('#selected-ar-count').text(count);
                $('#batch-modal-count').text(count);
                $('#btn-open-batch-payment').prop('disabled', count === 0);
                $('#btn-submit-batch-payment').prop('disabled', count === 0);
                $('#btn-clear-ar-selection').toggleClass('d-none', count === 0);

                const $hidden = $('#batch-ar-hidden-inputs').empty();
                let total = 0;
                const rows = [];

                selectedAr.forEach(function (item, id) {
                    total += item.outstanding;
                    $hidden.append($('<input>', { type: 'hidden', name: 'invoice_ids[]', value: id }));
                    rows.push(
                        '<div class="d-flex justify-content-between align-items-center gap-2 py-1 border-bottom">' +
                        '<span><strong>' + $('<div>').text(item.number).html() + '</strong> &mdash; ' + $('<div>').text(item.customer).html() + '</span>' +
                        '<span class="d-flex align-items-center gap-2 shrink-0">' +
                        '<span class="fw-semibold text-danger">' + fmtRp(item.outstanding) + '</span>' +
                        '<button type="button" class="btn btn-sm btn-link text-muted p-0 btn-remove-selected-ar" data-id="' + $('<div>').text(id).html() + '" title="Hapus dari pilihan" aria-label="Hapus dari pilihan">&times;</button>' +
                        '</span>' +
                        '</div>'
                    );
                });

                currentArBatchTotal = Math.round(total * 100) / 100;
                $('#batch-modal-list').html(rows.length ? rows.join('') : 'Belum ada invoice dipilih.');
                $('#batch-modal-total').text(fmtRp(currentArBatchTotal));
                if ($('#batch-payment-method').val() === 'cash') {
                    const currentCash = parseFloat($('#batch-cash-received').val());
                    if (!Number.isFinite(currentCash) || currentCash <= 0) {
                        $('#batch-cash-received').val(currentArBatchTotal > 0 ? currentArBatchTotal : '');
                    }
                    updateBatchCashChangePreview();
                }
                saveSelectedAr();
            }

            $(document).on('change', '.ar-invoice-checkbox', function () {
                const $cb = $(this);
                const id = String($cb.val());
                if ($cb.is(':checked')) {
                    selectedAr.set(id, {
                        number: $cb.data('number') || id,
                        customer: $cb.data('customer') || '-',
                        outstanding: parseFloat($cb.data('outstanding')) || 0,
                    });
                } else {
                    selectedAr.delete(id);
                }
                const $visibleCbs = $('#ar-table tbody .ar-invoice-checkbox');
                $('#select-all-ar-invoices').prop('checked', $visibleCbs.length > 0 && $visibleCbs.filter(':checked').length === $visibleCbs.length);
                refreshBatchUI();
            });

            $('#select-all-ar-invoices').on('change', function () {
                const checked = $(this).is(':checked');
                $('#ar-table tbody .ar-invoice-checkbox').each(function () {
                    const $cb = $(this);
                    const id = String($cb.val());
                    $cb.prop('checked', checked);
                    if (checked) {
                        selectedAr.set(id, {
                            number: $cb.data('number') || id,
                            customer: $cb.data('customer') || '-',
                            outstanding: parseFloat($cb.data('outstanding')) || 0,
                        });
                    } else {
                        selectedAr.delete(id);
                    }
                });
                refreshBatchUI();
            });

            $(document).on('click', '.btn-remove-selected-ar', function () {
                const id = String($(this).attr('data-id') || '');
                if (!id) return;
                selectedAr.delete(id);
                syncVisibleArCheckboxes();
                refreshBatchUI();
            });

            $('#btn-clear-ar-selection').on('click', function () {
                selectedAr.clear();
                syncVisibleArCheckboxes();
                refreshBatchUI();
            });

            if (arTable) {
                arTable.on('draw.dt', function () {
                    syncVisibleArCheckboxes();
                });
            }

            loadSelectedAr();
            syncVisibleArCheckboxes();
            refreshBatchUI();

            function updateBatchCashChangePreview() {
                const isCash = $('#batch-payment-method').val() === 'cash';
                $('#batch-cash-fields').toggle(isCash);
                $('#batch-cash-received').prop('required', isCash);
                if (!isCash) {
                    return;
                }

                const netDue = Math.round(currentArBatchTotal * 100) / 100;
                const rawVal = $('#batch-cash-received').val();
                const received = rawVal === '' ? netDue : Math.max(0, parseFloat(rawVal) || 0);
                const change = Math.round((received - netDue) * 100) / 100;

                $('#batch-cash-net-due').text(formatIdrAr(netDue));
                $('#batch-cash-received-display').text(formatIdrAr(received));

                if (change > 0) {
                    $('#batch-cash-change-label').text('Kembalian');
                    $('#batch-cash-change-amount').removeClass('text-danger').addClass('text-success').text(formatIdrAr(change));
                } else if (change < 0) {
                    $('#batch-cash-change-label').text('Kekurangan Uang Tunai');
                    $('#batch-cash-change-amount').removeClass('text-success').addClass('text-danger').text(formatIdrAr(Math.abs(change)));
                } else {
                    $('#batch-cash-change-label').text('Kembalian');
                    $('#batch-cash-change-amount').removeClass('text-danger').addClass('text-success').text('Rp 0 (Uang Pas)');
                }
            }

            $('#batch-payment-method').on('change', function () {
                const method = $(this).val();
                const isGiro = method === 'giro';
                $('#batch-giro-fields').toggle(isGiro);
                $('#batch-giro-bank, #batch-giro-number, #batch-giro-due-date').prop('required', isGiro);

                if (method === 'cash') {
                    if (!$('#batch-cash-received').val() && currentArBatchTotal > 0) {
                        $('#batch-cash-received').val(currentArBatchTotal);
                    }
                    if (!$('#batch-receiving-account').val()) {
                        $('#batch-receiving-account').val('sjb').trigger('change');
                    }
                }
                updateBatchCashChangePreview();
            });

            $('#batch-cash-received').on('input change', updateBatchCashChangePreview);
            $('#btn-batch-exact-cash').on('click', function () {
                $('#batch-cash-received').val(Math.round(currentArBatchTotal * 100) / 100).trigger('input');
            });

            $('#arBatchPaymentForm').on('submit', function (e) {
                if ($('#batch-payment-method').val() === 'cash') {
                    const received = parseFloat($('#batch-cash-received').val());
                    if (Number.isFinite(received) && received + 0.01 < currentArBatchTotal) {
                        e.preventDefault();
                        updateBatchCashChangePreview();
                        $('#batch-cash-received').focus();
                        return false;
                    }
                }
                $('#btn-submit-batch-payment').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
            });

            let activeModalTaxType = 'sjb_non_pajak';
            let activeModalOutstanding = 0;

            function formatIdrAr(value) {
                const num = Number(value) || 0;
                const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
                return 'Rp ' + new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: hasDecimals ? 2 : 0,
                    maximumFractionDigits: hasDecimals ? 2 : 0
                }).format(num);
            }

            function updateArCashChangePreview() {
                const method = $('#ar-modal-payment-method').val();
                const roundingType = $('#ar-modal-rounding-type').val() || 'none';
                const roundingAmount = Math.max(0, parseFloat($('#ar-modal-rounding-amount').val()) || 0);
                const inputVal = Math.max(0, parseFloat($('#modal-payment-amount').val()) || 0);

                if (method === 'cash' && roundingType !== 'overpayment') {
                    $('#ar-modal-amount-label').html('Nominal Bayar / Uang Tunai Diterima (Rp) <span class="text-danger">*</span>');
                    $('#ar-modal-cash-hint').show();
                    $('#btn-ar-modal-exact-cash').show();
                    $('#ar-modal-cash-change-box').show();
                    $('#modal-payment-amount').removeAttr('max');

                    const netDue = roundingType === 'underpayment'
                        ? Math.max(0, Math.round((activeModalOutstanding - roundingAmount) * 100) / 100)
                        : Math.round(activeModalOutstanding * 100) / 100;
                    const booked = Math.min(inputVal, netDue);
                    const change = Math.max(0, Math.round((inputVal - netDue) * 100) / 100);
                    const remaining = Math.max(0, Math.round((netDue - inputVal) * 100) / 100);

                    $('#ar-cash-net-due').text(formatIdrAr(netDue));
                    $('#ar-cash-received').text(formatIdrAr(inputVal));
                    $('#ar-cash-booked').text(formatIdrAr(booked));

                    if (change > 0) {
                        $('#ar-cash-change-label').text('Kembalian');
                        $('#ar-cash-change-amount').removeClass('text-warning text-muted').addClass('text-success').text(formatIdrAr(change));
                    } else if (remaining > 0) {
                        $('#ar-cash-change-label').text('Sisa Belum Terbayar (Sebagian)');
                        $('#ar-cash-change-amount').removeClass('text-success text-muted').addClass('text-warning').text(formatIdrAr(remaining));
                    } else {
                        $('#ar-cash-change-label').text('Kembalian');
                        $('#ar-cash-change-amount').removeClass('text-warning').addClass('text-success').text('Rp 0 (Uang Pas)');
                    }
                } else {
                    $('#ar-modal-amount-label').html('Jumlah Pembayaran (Rp) <span class="text-danger">*</span>');
                    $('#ar-modal-cash-hint').hide();
                    $('#btn-ar-modal-exact-cash').hide();
                    $('#ar-modal-cash-change-box').hide();
                    if (activeModalOutstanding > 0 && roundingType !== 'overpayment') {
                        $('#modal-payment-amount').attr('max', activeModalOutstanding);
                    } else {
                        $('#modal-payment-amount').removeAttr('max');
                    }
                }
            }

            function toggleArGiro() {
                const method = $('#ar-modal-payment-method').val();
                if (method === 'giro') {
                    $('#ar-modal-giro-fields').slideDown(200);
                    $('#ar-modal-giro-bank, #ar-modal-giro-number, #ar-modal-giro-due-date').prop('required', true);
                } else {
                    $('#ar-modal-giro-fields').slideUp(200);
                    $('#ar-modal-giro-bank, #ar-modal-giro-number, #ar-modal-giro-due-date').prop('required', false);
                }

                // Bantu otomatis arahkan ke Kas JS/SJB jika memilih Cash & belum memilih rekening
                if (method === 'cash' && !$('#ar-modal-receiving-account').val()) {
                    $('#ar-modal-receiving-account').val(activeModalTaxType === 'js' ? 'js' : 'sjb').trigger('change');
                }

                updateArCashChangePreview();
            }

            $('#ar-modal-payment-method').on('change', toggleArGiro);
            $('#modal-payment-amount, #ar-modal-rounding-type, #ar-modal-rounding-amount').on('input change', updateArCashChangePreview);
            $('#btn-ar-modal-exact-cash').on('click', function () {
                const roundingType = $('#ar-modal-rounding-type').val() || 'none';
                const roundingAmount = Math.max(0, parseFloat($('#ar-modal-rounding-amount').val()) || 0);
                const netDue = roundingType === 'underpayment'
                    ? Math.max(0, Math.round((activeModalOutstanding - roundingAmount) * 100) / 100)
                    : Math.round(activeModalOutstanding * 100) / 100;
                $('#modal-payment-amount').val(netDue).trigger('input');
            });

            $('#arPaymentModalForm').on('submit', function () {
                const paidId = String($('#modal-invoice-id').val() || '');
                if (paidId && selectedAr.has(paidId)) {
                    selectedAr.delete(paidId);
                    saveSelectedAr();
                }
                $('#btn-submit-ar-payment').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
            });

            $(document).on('click', '.btn-pay', function (e) {
                e.preventDefault();
                const action = $(this).data('action');
                const id = $(this).data('id');
                const number = $(this).data('number');
                const customer = $(this).data('customer') || '-';
                const dueDate = $(this).data('due-date') || '-';
                const outstanding = parseFloat($(this).data('outstanding')) || 0;
                activeModalOutstanding = outstanding;
                activeModalTaxType = String($(this).data('tax-type') || 'sjb_non_pajak');

                $('#arPaymentModalForm').attr('action', action);
                $('#modal-invoice-id').val(id);
                $('#modal-invoice-number').val(number);
                $('#modal-customer-name').val(customer);
                $('#modal-due-date').val(dueDate);
                $('#modal-invoice-outstanding').val('Rp ' + new Intl.NumberFormat('id-ID').format(outstanding));
                $('#modal-payment-amount').val(outstanding).removeAttr('max');
                $('#ar-modal-rounding-type').val('none').trigger('change');
                $('#ar-modal-rounding-amount').val(0);

                $('#ar-modal-payment-method').val('').trigger('change');
                $('#ar-modal-receiving-account').val('').trigger('change');
                $('#btn-submit-ar-payment').prop('disabled', false).text('Konfirmasi & Simpan Pelunasan');
                toggleArGiro();

                const modalEl = document.getElementById('paymentModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modalInstance.show();
                } else if (typeof $.fn.modal !== 'undefined') {
                    $('#paymentModal').modal('show');
                }
            });

            $(document).on('click', '.btn-send-ar-email', function (e) {
                e.preventDefault();
                const number = $(this).data('number');
                const customer = $(this).data('customer') || '-';
                const email = $(this).data('email') || '';
                const action = $(this).data('action');

                $('#emailModalInvoiceNumber').val(number);
                $('#emailModalCustomerName').val(customer);
                $('#emailModalRecipient').val(email);
                $('#formSendInvoiceEmail').attr('action', action);

                if (typeof $.fn.modal !== 'undefined') {
                    $('#sendInvoiceEmailModal').modal('show');
                } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    new bootstrap.Modal(document.getElementById('sendInvoiceEmailModal')).show();
                }
            });

            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
            $(document).on('click', '.btn-edit-ar', function (e) {
                e.preventDefault();
                const $btn = $(this);
                const paid = parseFloat($btn.data('paid')) || 0;

                $('#formEditArModal').attr('action', $btn.data('action'));
                $('#edit-ar-number').text($btn.data('number') || '-');
                $('#edit-ar-customer').text($btn.data('customer') || '-');
                $('#edit-ar-invoice-date').val($btn.data('invoice-date') || '');
                $('#edit-ar-due-date').val($btn.data('due-date') || '');
                $('#edit-ar-faktur').val($btn.data('faktur') || '');
                $('#edit-ar-total').val($btn.data('total') || 0).attr('min', paid);
                $('#edit-ar-paid-label').text('Rp ' + new Intl.NumberFormat('id-ID').format(paid));
                $('#edit-ar-notes').val('');

                if (typeof $.fn.modal !== 'undefined') {
                    $('#editArModal').modal('show');
                } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    new bootstrap.Modal(document.getElementById('editArModal')).show();
                }
            });

            $('#formEditArModal').on('submit', function () {
                const $btn = $('#btnSubmitEditAr');
                if ($btn.prop('disabled')) return false;
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
            });
            @endif
        });
    </script>
@endpush
