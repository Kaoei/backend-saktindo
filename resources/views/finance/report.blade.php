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
@endphp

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
                                    <td class="text-end fw-bold text-success">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</td>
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
                                    <td class="text-center">
                                        <a href="{{ route('finance.payments.receipt', $pay->id) }}" target="_blank" class="btn btn-sm btn-outline-dark">
                                            <i class="feather icon-printer"></i>
                                        </a>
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
                                    <td class="text-center">
                                        @if($pay->supplier_po_id)
                                            <a href="{{ route('finance.ap.receipt', $pay->supplier_po_id) }}" target="_blank" class="btn btn-sm btn-outline-dark">
                                                <i class="feather icon-printer"></i>
                                            </a>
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
@endsection
