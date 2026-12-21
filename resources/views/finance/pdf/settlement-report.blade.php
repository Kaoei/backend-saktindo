<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan — Pelunasan Piutang &amp; Hutang</title>
    <style>
        @page { margin: 15mm 14mm; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #0f172a;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .company-name {
            font-size: 14.5px;
            font-weight: bold;
            color: #0f172a;
        }
        .company-sub {
            font-size: 9.5px;
            color: #475569;
            margin-top: 2px;
        }
        .doc-title {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            text-transform: uppercase;
        }
        .doc-meta {
            font-size: 9px;
            color: #475569;
            text-align: right;
            margin-top: 2px;
        }
        .filter-box {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            margin-bottom: 12px;
        }
        .filter-box td {
            padding: 5px 8px;
            font-size: 9px;
            color: #1e293b;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        .filter-label {
            color: #64748b;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8px;
            display: block;
            margin-bottom: 1px;
        }
        .filter-val {
            font-weight: bold;
            color: #0f172a;
            font-size: 9.5px;
        }
        .section-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            background-color: #e2e8f0;
            padding: 5px 8px;
            margin-top: 10px;
            margin-bottom: 6px;
            border-left: 3px solid #0f172a;
            text-transform: uppercase;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .data-table th {
            background-color: #1e293b;
            color: #ffffff;
            text-align: left;
            padding: 6px 7px;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }
        .data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 5.5px 7px;
            font-size: 9.5px;
            vertical-align: top;
        }
        .data-table tfoot td {
            font-weight: bold;
            background-color: #f1f5f9;
            border-top: 1.5px solid #334155;
            border-bottom: 1.5px solid #334155;
            padding: 6px 7px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .text-muted { color: #64748b; }
        .summary-wrap {
            width: 100%;
            margin-top: 10px;
            border-collapse: collapse;
        }
        .summary-box {
            width: 56%;
            margin-left: 44%;
            border-collapse: collapse;
            border: 1.5px solid #0f172a;
            background-color: #f8fafc;
        }
        .summary-box td {
            padding: 7px 10px;
            font-size: 10.5px;
            border-bottom: 1px solid #cbd5e1;
        }
        .summary-box tr:last-child td {
            border-bottom: none;
        }
        .summary-label {
            font-weight: bold;
            color: #0f172a;
        }
        .summary-val {
            text-align: right;
            font-weight: bold;
            font-size: 11px;
        }
        .footer-meta {
            margin-top: 18px;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            font-size: 8.5px;
            color: #64748b;
            text-align: right;
        }
        .watermark-copy {
            position: fixed;
            top: 40%;
            left: 0;
            width: 100%;
            text-align: center;
            font-size: 96px;
            font-weight: bold;
            letter-spacing: 18px;
            color: #94a3b8;
            opacity: 0.20;
            transform: rotate(-35deg);
            z-index: -1000;
        }
    </style>
</head>
<body>
@php
    $activeType = $type ?? $reportType ?? 'all';
    if ($activeType === 'ap') {
        $titleText = 'Laporan Keuangan — Pembayaran Hutang (AP)';
        $typeBadge = 'Hutang (AP)';
    } elseif ($activeType === 'ar') {
        $titleText = 'Laporan Keuangan — Penerimaan Piutang (AR)';
        $typeBadge = 'Piutang (AR)';
    } else {
        $titleText = 'Laporan Keuangan — Penerimaan (AR) & Pembayaran (AP)';
        $typeBadge = 'Semua (AR & AP)';
    }

    $companyHeader = match ($entity ?? '') {
        'js' => 'JAYA SAKTI (JS)',
        'sjb', 'sjb_pajak', 'sjb_non_pajak' => 'PT. SAKTINDO JAYA BERSAMA (SJB)',
        default => 'PT. SAKTINDO JAYA BERSAMA / JAYA SAKTI',
    };

    $displayEntity = $entityLabel ?: 'Semua Entitas';
    $displayPeriod = ($startDate || $endDate)
        ? ($startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : 'Awal') . ' s/d ' . ($endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : 'Sekarang')
        : 'Semua Periode';
    $displayMethod = $paymentGroupLabel ?: 'Semua Metode';
    $displayUser = $userLabel ?: 'Semua User';
    $activeInvoiceNumber = trim((string) ($invoiceNumber ?? ''));

    $totalPenerimaan = (float) ($summary['ar_payments_total'] ?? $arPayments->sum('amount'));
    $countPenerimaan = (int) ($summary['ar_payments_count'] ?? $arPayments->count());
    $totalPembayaranAp = (float) ($summary['ap_payments_total'] ?? $apPayments->sum('amount'));
    $countPembayaranAp = (int) ($summary['ap_payments_count'] ?? $apPayments->count());
    $totalTransaksi = ($activeType === 'ar')
        ? $countPenerimaan
        : (($activeType === 'ap') ? $countPembayaranAp : ($countPenerimaan + $countPembayaranAp));
@endphp

@if($activeType === 'ap')
    <div class="watermark-copy">COPY</div>
@endif

<table class="header-table">
    <tr>
        <td style="width: 52%; vertical-align: top;">
            <div class="company-name">{{ $companyHeader }}</div>
            <div class="company-sub">Divisi Finance &amp; Accounting &bull; Rekapitulasi Transaksi Pelunasan</div>
        </td>
        <td style="width: 48%; vertical-align: top;">
            <div class="doc-title">{{ $titleText }}</div>
            <div class="doc-meta">Dicetak oleh {{ $printedBy }} &bull; {{ $printedAt->format('d/m/Y H:i') }} WIB</div>
        </td>
    </tr>
</table>

<table class="filter-box">
    <tr>
        <td style="width: 16%;">
            <span class="filter-label">AR / AP</span>
            <span class="filter-val">{{ $typeBadge }}</span>
        </td>
        <td style="width: 18%;">
            <span class="filter-label">Entitas</span>
            <span class="filter-val">{{ $displayEntity }}</span>
        </td>
        <td style="width: 24%;">
            <span class="filter-label">Periode</span>
            <span class="filter-val">{{ $displayPeriod }}</span>
        </td>
        <td style="width: 20%;">
            <span class="filter-label">Metode</span>
            <span class="filter-val">{{ $displayMethod }}</span>
        </td>
        <td style="width: 22%;">
            <span class="filter-label">User</span>
            <span class="filter-val">{{ $displayUser }}</span>
        </td>
    </tr>
    @if($activeInvoiceNumber !== '')
        <tr>
            <td colspan="5">
                <span class="filter-label">Filter No. Faktur / Invoice</span>
                <span class="filter-val">{{ $activeInvoiceNumber }}</span>
            </td>
        </tr>
    @endif
</table>

@if($activeType !== 'ap')
    @if($activeType === 'all')
        <div class="section-title">Penerimaan Piutang (AR) — {{ number_format($countPenerimaan, 0, ',', '.') }} Transaksi</div>
    @endif
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 20%;">No. Payment</th>
                <th style="width: 13%;">Tanggal</th>
                <th style="width: 22%;">No. Inv</th>
                <th style="width: 27%;">Customer</th>
                <th class="text-right" style="width: 18%;">Nominal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($arPayments as $pay)
                <tr>
                    <td><strong>{{ $pay->payment_number ?: '-' }}</strong></td>
                    <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                    <td>
                        {{ $pay->invoice?->invoice_number ?? '-' }}
                        @if(!empty($pay->invoice?->faktur_number))
                            <br><span class="text-muted" style="font-size: 8px;">FP: {{ $pay->invoice->faktur_number }}</span>
                        @endif
                    </td>
                    <td>{{ $pay->invoice?->salesOrder?->customer_name ?? '-' }}</td>
                    <td class="text-right text-success">
                        <strong>Rp. {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center text-muted" style="padding: 12px;">
                        Tidak ada data penerimaan piutang (AR) untuk filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if($arPayments->isNotEmpty() && $activeType === 'all')
            <tfoot>
                <tr>
                    <td colspan="4">SUBTOTAL PENERIMAAN (AR) — {{ number_format($countPenerimaan, 0, ',', '.') }} TRANSAKSI</td>
                    <td class="text-right text-success">Rp. {{ number_format($totalPenerimaan, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endif

@if($activeType !== 'ar')
    @if($activeType === 'all')
        <div class="section-title">Pembayaran Hutang (AP) — {{ number_format($countPembayaranAp, 0, ',', '.') }} Transaksi</div>
    @endif
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 20%;">No. Payment</th>
                <th style="width: 13%;">Tanggal</th>
                <th style="width: 22%;">No. Inv</th>
                <th style="width: 27%;">{{ $activeType === 'ap' ? 'Customer / Supplier' : 'Supplier' }}</th>
                <th class="text-right" style="width: 18%;">Nominal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($apPayments as $pay)
                @php
                    $apInvDisplay = $pay->supplierPo?->reference_number ?: ($pay->supplierPo?->po_number ?? '-');
                @endphp
                <tr>
                    <td><strong>{{ $pay->payment_number ?: ('AP-' . $pay->id) }}</strong></td>
                    <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                    <td>
                        {{ $apInvDisplay }}
                        @if(!empty($pay->supplierPo?->po_number) && $pay->supplierPo->po_number !== $apInvDisplay)
                            <br><span class="text-muted" style="font-size: 8px;">PO: {{ $pay->supplierPo->po_number }}</span>
                        @endif
                    </td>
                    <td>{{ $pay->supplierPo?->supplier?->name ?? '-' }}</td>
                    <td class="text-right text-danger">
                        <strong>Rp. {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center text-muted" style="padding: 12px;">
                        Tidak ada data pembayaran hutang (AP) untuk filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if($apPayments->isNotEmpty() && $activeType === 'all')
            <tfoot>
                <tr>
                    <td colspan="4">SUBTOTAL PEMBAYARAN (AP) — {{ number_format($countPembayaranAp, 0, ',', '.') }} TRANSAKSI</td>
                    <td class="text-right text-danger">Rp. {{ number_format($totalPembayaranAp, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endif

<table class="summary-box">
    @if($activeType === 'ar')
        <tr>
            <td class="summary-label">TOTAL Penerimaan</td>
            <td class="summary-val text-success">Rp. {{ number_format($totalPenerimaan, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="summary-label">Total Pembayaran</td>
            <td class="summary-val">{{ number_format($countPenerimaan, 0, ',', '.') }}</td>
        </tr>
    @elseif($activeType === 'ap')
        <tr>
            <td class="summary-label">TOTAL Pembayaran (Nominal)</td>
            <td class="summary-val text-danger">Rp. {{ number_format($totalPembayaranAp, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="summary-label">Total Pembayaran (Transaksi)</td>
            <td class="summary-val">{{ number_format($countPembayaranAp, 0, ',', '.') }}</td>
        </tr>
    @else
        <tr>
            <td class="summary-label">TOTAL Penerimaan (AR)</td>
            <td class="summary-val text-success">Rp. {{ number_format($totalPenerimaan, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="summary-label">TOTAL Pembayaran (AP)</td>
            <td class="summary-val text-danger">Rp. {{ number_format($totalPembayaranAp, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="summary-label">Total Pembayaran (Transaksi)</td>
            <td class="summary-val">{{ number_format($totalTransaksi, 0, ',', '.') }}</td>
        </tr>
    @endif
</table>

<div class="footer-meta">
    Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
</div>
</body>
</html>
