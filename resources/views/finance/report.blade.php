@extends('layouts.dashboard', [
    'title' => 'Finance Report',
    'pageTitle' => 'Finance Report — Pelunasan Piutang & Hutang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.index').'">Finance</a></li><li class="breadcrumb-item">Report</li>',
])

@section('content')
@php
    $queryParams = array_filter([
        'start_date' => $startDate ?? null,
        'end_date' => $endDate ?? null,
        'payment_group' => $paymentGroup ?? null,
    ]);
    $isSuperAdmin = auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN;
@endphp

@if(session('status'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('status') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3 d-flex flex-wrap justify-content-between align-items-end gap-3">
        <form method="GET" action="{{ route('finance.report') }}" class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label for="report-start-date" class="form-label small fw-semibold mb-1">Tanggal Awal</label>
                <input type="date" id="report-start-date" name="start_date" value="{{ $startDate ?? '' }}" class="form-control form-control-sm">
            </div>
            <div>
                <label for="report-end-date" class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                <input type="date" id="report-end-date" name="end_date" value="{{ $endDate ?? '' }}" class="form-control form-control-sm">
            </div>
            <div>
                <label for="report-payment-group" class="form-label small fw-semibold mb-1">Metode Pembayaran</label>
                <select id="report-payment-group" name="payment_group" class="form-select form-select-sm">
                    <option value="">Semua Metode (Dikelompokkan)</option>
                    <option value="cash" @selected(($paymentGroup ?? '') === 'cash')>Cash / Tunai</option>
                    <option value="qris" @selected(($paymentGroup ?? '') === 'qris')>QRIS</option>
                    <option value="transfer_js" @selected(($paymentGroup ?? '') === 'transfer_js')>Transfer JS</option>
                    <option value="transfer_sjb" @selected(($paymentGroup ?? '') === 'transfer_sjb')>Transfer SJB</option>
                    <option value="giro" @selected(($paymentGroup ?? '') === 'giro')>Cek / Giro</option>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            @if(!empty($startDate) || !empty($endDate) || !empty($paymentGroup))
                <a href="{{ route('finance.report') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            @endif
        </form>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('finance.report.print', array_merge(['type' => 'ar'], $queryParams)) }}" target="_blank" class="btn btn-sm btn-outline-success fw-semibold">
                <i class="feather icon-printer me-1"></i> Print Laporan Piutang (AR)
            </a>
            <a href="{{ route('finance.report.print', array_merge(['type' => 'ap'], $queryParams)) }}" target="_blank" class="btn btn-sm btn-outline-danger fw-semibold">
                <i class="feather icon-printer me-1"></i> Print Laporan Hutang (AP)
            </a>
            <a href="{{ route('finance.report.print', array_merge(['type' => 'all'], $queryParams)) }}" target="_blank" class="btn btn-sm btn-dark fw-semibold">
                <i class="feather icon-printer me-1"></i> Print Laporan AR &amp; AP (PDF)
            </a>
        </div>
    </div>
</div>

<div class="row">
    <!-- AR Monthly Report -->
    <div class="col-md-6 mb-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title mb-0 fw-semibold">Laporan Piutang Bulanan (AR)</h5>
                    @if(!empty($paymentGroupLabel))
                        <small class="text-muted">Mencakup semua metode pembayaran</small>
                    @endif
                </div>
                <a href="{{ route('finance.report.print', array_merge(['type' => 'ar'], $queryParams)) }}" target="_blank" class="btn btn-sm btn-outline-dark">
                    <i class="feather icon-printer me-1"></i> Print
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Bulan</th>
                                <th class="text-end">Total Penjualan</th>
                                <th class="text-end">Total Tertagih</th>
                                <th class="text-end">Outstanding</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($arMonthly as $ar)
                                <tr>
                                    <td class="fw-semibold">{{ $ar->month }}</td>
                                    <td class="text-end">Rp {{ number_format((float) $ar->total_billing, 0, ',', '.') }}</td>
                                    <td class="text-end text-success">Rp {{ number_format((float) $ar->total_collected, 0, ',', '.') }}</td>
                                    <td class="text-end text-danger fw-bold">Rp {{ number_format(max(0, (float) $ar->total_billing - (float) $ar->total_collected), 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Belum ada data piutang bulanan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- AP Monthly Report -->
    <div class="col-md-6 mb-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title mb-0 fw-semibold">Laporan Hutang Bulanan (AP)</h5>
                    @if(!empty($paymentGroupLabel))
                        <small class="text-muted">Mencakup semua metode pembayaran</small>
                    @endif
                </div>
                <a href="{{ route('finance.report.print', array_merge(['type' => 'ap'], $queryParams)) }}" target="_blank" class="btn btn-sm btn-outline-dark">
                    <i class="feather icon-printer me-1"></i> Print
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Bulan</th>
                                <th class="text-end">Total Pembelian</th>
                                <th class="text-end">Total Dibayar</th>
                                <th class="text-end">Sisa Hutang</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($apMonthly as $ap)
                                @php
                                    $apTotal = (float) ($ap->total_purchase ?? 0);
                                    $apPaid = (float) ($ap->total_paid ?? 0);
                                @endphp
                                <tr>
                                    <td class="fw-semibold">{{ $ap->month }}</td>
                                    <td class="text-end">Rp {{ number_format($apTotal, 0, ',', '.') }}</td>
                                    <td class="text-end text-success">Rp {{ number_format($apPaid, 0, ',', '.') }}</td>
                                    <td class="text-end text-danger fw-bold">Rp {{ number_format(max(0, $apTotal - $apPaid), 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Belum ada data hutang bulanan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Rincian Pelunasan Piutang -->
    <div class="col-12 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0 fw-semibold">Riwayat Pelunasan Piutang (AR)</h5>
                <span class="badge bg-success">Total: Rp {{ number_format($summary['ar_payments_total'] ?? 0, 0, ',', '.') }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>No. Payment</th>
                                <th>No. Invoice</th>
                                <th>Customer</th>
                                <th>Metode</th>
                                <th>Rekening</th>
                                <th class="text-end">Nominal</th>
                                <th class="text-center">Periksa</th>
                                <th class="text-center">Kwitansi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($arPayments ?? [] as $pay)
                                <tr>
                                    <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                                    <td class="fw-semibold">{{ $pay->payment_number }}</td>
                                    <td>{{ $pay->invoice?->invoice_number ?? '-' }}</td>
                                    <td>{{ $pay->invoice?->salesOrder?->customer_name ?? '-' }}</td>
                                    <td>{{ ucfirst(str_replace('_', ' ', (string) $pay->method)) }}</td>
                                    <td>
                                        <span class="fw-semibold text-dark">
                                            {{ $pay->bank_name ?: strtoupper((string) ($pay->receiving_account ?? '-')) }}
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold text-success">
                                        Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}
                                        @if($pay->change_amount !== null && (float) $pay->change_amount > 0)
                                            <div class="text-muted fw-normal" style="font-size: 11px;">
                                                Tunai: Rp {{ number_format((float) $pay->cash_received, 0, ',', '.') }} &bull; Kembalian: Rp {{ number_format((float) $pay->change_amount, 0, ',', '.') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN) || auth()->user()?->hasRole(\App\Models\User::ROLE_FINANCE))
                                            <form action="{{ route('finance.payments.toggle-check', $pay->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-sm {{ $pay->is_checked ? 'btn-success text-white' : 'btn-outline-secondary' }}"
                                                        title="{{ $pay->is_checked ? 'Sudah diperiksa oleh ' . ($pay->checked_by ?? 'Admin') . ($pay->checked_at ? ' (' . $pay->checked_at->format('d/m/Y H:i') . ')' : '') : 'Tandai sudah diperiksa' }}">
                                                    <i class="feather icon-check"></i>
                                                </button>
                                            </form>
                                        @elseif($pay->is_checked)
                                            <span class="badge bg-success" title="Diperiksa oleh {{ $pay->checked_by ?? 'Admin' }}"><i class="feather icon-check"></i></span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center text-nowrap">
                                        @if(!empty($pay->batch_code) && (($arBatchCounts[$pay->batch_code] ?? 0) > 1))
                                            <a href="{{ route('finance.ar.batch-receipt', $pay->batch_code) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Cetak Bukti Pelunasan Gabungan ({{ $pay->batch_code }})">
                                                <i class="feather icon-printer"></i> Gabungan
                                            </a>
                                        @else
                                            <a href="{{ route('finance.payments.receipt', $pay->id) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Cetak Kwitansi">
                                                <i class="feather icon-printer"></i>
                                            </a>
                                        @endif
                                        @if($isSuperAdmin && $pay->invoice_id)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-warning ms-1"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editReportArPayment-{{ $pay->id }}"
                                                    title="Edit Pelunasan Piutang (Super Admin)">
                                                <i class="feather icon-edit-2"></i>
                                            </button>
                                            <form action="{{ route('finance.ar.payments.destroy', [$pay->invoice_id, $pay->id]) }}"
                                                  method="POST"
                                                  class="d-inline"
                                                  onsubmit="if (!confirm('Hapus pelunasan piutang {{ $pay->payment_number }} (Rp {{ number_format((float) $pay->amount, 0, ',', '.') }})? Sisa piutang invoice akan dihitung ulang.')) { return false; } this.querySelector('button[type=submit]').disabled = true;">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-danger ms-1"
                                                        title="Hapus Pelunasan Piutang (Super Admin)"
                                                        aria-label="Hapus Pelunasan Piutang {{ $pay->payment_number }}">
                                                    <i class="feather icon-trash-2"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data pelunasan piutang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Rincian Pelunasan Hutang -->
    <div class="col-12 mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0 fw-semibold">Riwayat Pelunasan Hutang Supplier (AP)</h5>
                <span class="badge bg-danger">Total: Rp {{ number_format($summary['ap_payments_total'] ?? 0, 0, ',', '.') }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>No. Payment</th>
                                <th>No. PO Supplier</th>
                                <th>Supplier</th>
                                <th>Metode</th>
                                <th>Referensi</th>
                                <th class="text-end">Nominal</th>
                                <th class="text-center">Bukti</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($apPayments ?? [] as $pay)
                                <tr>
                                    <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                                    <td class="fw-semibold">{{ $pay->payment_number ?? '-' }}</td>
                                    <td>{{ $pay->supplierPo?->po_number ?? '-' }}</td>
                                    <td>{{ $pay->supplierPo?->supplier?->name ?? '-' }}</td>
                                    <td>{{ ucfirst(str_replace('_', ' ', (string) ($pay->payment_method ?? '-'))) }}</td>
                                    <td>{{ $pay->reference_number ?: '-' }}</td>
                                    <td class="text-end fw-bold text-danger">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</td>
                                    <td class="text-center text-nowrap">
                                        @if($pay->supplier_po_id)
                                            @if(!empty($pay->batch_code) && (($apBatchCounts[$pay->batch_code] ?? 0) > 1))
                                                <a href="{{ route('finance.ap.batch-receipt', $pay->batch_code) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Cetak Bukti Pelunasan Gabungan ({{ $pay->batch_code }})">
                                                    <i class="feather icon-printer"></i> Gabungan
                                                </a>
                                            @else
                                                <a href="{{ route('finance.ap.receipt', $pay->supplier_po_id) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Cetak Bukti">
                                                    <i class="feather icon-printer"></i>
                                                </a>
                                            @endif
                                            @if($isSuperAdmin)
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning ms-1"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editReportApPayment-{{ $pay->id }}"
                                                        title="Edit Pelunasan Hutang (Super Admin)">
                                                    <i class="feather icon-edit-2"></i>
                                                </button>
                                                <form action="{{ route('finance.ap.payments.destroy', [$pay->supplier_po_id, $pay->id]) }}"
                                                      method="POST"
                                                      class="d-inline"
                                                      onsubmit="if (!confirm('Hapus pelunasan hutang {{ $pay->payment_number ?? '#' . $pay->id }} (Rp {{ number_format((float) $pay->amount, 0, ',', '.') }})? Sisa hutang akan dihitung ulang.')) { return false; } this.querySelector('button[type=submit]').disabled = true;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger ms-1"
                                                            title="Hapus Pelunasan Hutang (Super Admin)"
                                                            aria-label="Hapus Pelunasan Hutang {{ $pay->payment_number ?? '#' . $pay->id }}">
                                                        <i class="feather icon-trash-2"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada data pelunasan hutang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($isSuperAdmin)
    @foreach($arPayments ?? [] as $pay)
        @if($pay->invoice_id)
            <div class="modal fade" id="editReportArPayment-{{ $pay->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form action="{{ route('finance.ar.payments.update', [$pay->invoice_id, $pay->id]) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h6 class="modal-title fw-bold">Edit Pelunasan Piutang {{ $pay->payment_number ?: '#' . $pay->id }}</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Tanggal Bayar</label>
                                <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('Y-m-d') : date('Y-m-d') }}" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Nominal (Rp)</label>
                                <input type="number" name="amount" step="any" min="0.01" class="form-control form-control-sm" value="{{ (float) $pay->amount }}" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Metode</label>
                                <select name="method" class="form-select form-select-sm" required>
                                    <option value="cash" @selected($pay->method === 'cash')>Cash</option>
                                    <option value="transfer" @selected(in_array($pay->method, ['transfer', 'transfer_bank', 'bank_transfer'], true))>Transfer Bank</option>
                                    <option value="qris" @selected($pay->method === 'qris')>QRIS</option>
                                    <option value="giro" @selected(in_array($pay->method, ['giro', 'cheque'], true))>Giro / Cek</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Kas / Rekening Penerimaan</label>
                                <select name="receiving_account" class="form-select form-select-sm" required>
                                    <option value="js" @selected($pay->receiving_account === 'js')>Kas / Tunai JS</option>
                                    <option value="sjb" @selected($pay->receiving_account === 'sjb')>Kas / Tunai SJB</option>
                                    <option value="bca_sjb" @selected($pay->receiving_account === 'bca_sjb')>BCA SJB</option>
                                    <option value="mandiri_sjb" @selected($pay->receiving_account === 'mandiri_sjb')>Mandiri SJB</option>
                                    <option value="bca_js" @selected($pay->receiving_account === 'bca_js')>BCA JS</option>
                                    <option value="mandiri_js" @selected($pay->receiving_account === 'mandiri_js')>Mandiri JS</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">No. Referensi</label>
                                <input type="text" name="reference_number" class="form-control form-control-sm" value="{{ $pay->reference_number }}">
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-semibold">Catatan</label>
                                <textarea name="notes" rows="2" class="form-control form-control-sm">{{ $pay->notes }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-warning fw-semibold">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach

    @foreach($apPayments ?? [] as $pay)
        @if($pay->supplier_po_id)
            <div class="modal fade" id="editReportApPayment-{{ $pay->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form action="{{ route('finance.ap.payments.update', [$pay->supplier_po_id, $pay->id]) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h6 class="modal-title fw-bold">Edit Pelunasan Hutang {{ $pay->payment_number ?: '#' . $pay->id }}</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Tanggal Bayar</label>
                                <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('Y-m-d') : date('Y-m-d') }}" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Nominal (Rp)</label>
                                <input type="number" name="amount" step="any" min="0.01" class="form-control form-control-sm" value="{{ (float) $pay->amount }}" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Metode</label>
                                <select name="payment_method" class="form-select form-select-sm" required>
                                    <option value="cash" @selected($pay->payment_method === 'cash')>Cash</option>
                                    <option value="transfer" @selected(in_array($pay->payment_method, ['transfer', 'transfer_bank', 'bank_transfer'], true))>Transfer Bank</option>
                                    <option value="qris" @selected($pay->payment_method === 'qris')>QRIS</option>
                                    <option value="cheque" @selected(in_array($pay->payment_method, ['giro', 'cheque'], true))>Giro / Cek</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Bank / Rekening Pengirim</label>
                                <input type="text" name="bank_name" class="form-control form-control-sm" value="{{ $pay->bank_name }}">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">No. Referensi</label>
                                <input type="text" name="reference_number" class="form-control form-control-sm" value="{{ $pay->reference_number }}">
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-semibold">Catatan</label>
                                <textarea name="notes" rows="2" class="form-control form-control-sm">{{ $pay->notes }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-warning fw-semibold">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach
@endif
@endsection
