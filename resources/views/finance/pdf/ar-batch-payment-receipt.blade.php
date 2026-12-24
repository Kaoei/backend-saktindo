<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pelunasan Piutang Gabungan - {{ $batchCode }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #111827;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; }
        .company-sub { font-size: 10px; color: #475569; margin-top: 2px; }
        .doc-title { font-size: 14px; font-weight: bold; color: #0f172a; text-align: right; text-transform: uppercase; }
        .doc-number { font-size: 11px; color: #334155; text-align: right; margin-top: 3px; }
        .badge {
            display: inline-block;
            padding: 2px 7px;
            font-size: 9px;
            font-weight: bold;
            border-radius: 3px;
            text-transform: uppercase;
        }
        .badge-paid { background-color: #166534; color: #ffffff; }
        .badge-outstanding { background-color: #b45309; color: #ffffff; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { padding: 4px 6px; vertical-align: top; }
        .meta-label { width: 20%; color: #475569; font-weight: bold; }
        .meta-val { width: 30%; color: #0f172a; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .data-table th {
            background-color: #1e293b;
            color: #ffffff;
            text-align: left;
            padding: 7px 8px;
            font-size: 9.5px;
            text-transform: uppercase;
        }
        .data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 8px;
            font-size: 10px;
            vertical-align: top;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .summary-table { width: 52%; margin-left: 48%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-table td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
        .summary-total td {
            font-weight: bold;
            font-size: 12px;
            border-top: 2px solid #0f172a;
            border-bottom: 2px solid #0f172a;
            background-color: #f8fafc;
        }
        .terbilang-box {
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            margin-bottom: 22px;
            font-size: 10.5px;
        }
        .terbilang-label { font-weight: bold; color: #475569; text-transform: uppercase; font-size: 9px; margin-bottom: 2px; }
        .terbilang-text { font-style: italic; font-weight: bold; color: #0f172a; }
        .sign-table { width: 100%; margin-top: 24px; text-align: center; }
        .sign-table td { width: 33.33%; vertical-align: top; padding: 0 10px; }
        .sign-space { height: 54px; }
        .sign-line { border-top: 1px solid #475569; padding-top: 4px; font-size: 10px; color: #334155; }
        .footer-meta {
            margin-top: 24px;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            font-size: 9px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
@php
    $firstPay = $payments->first();
    $uniqueInvoices = $payments->map(fn ($p) => $p->invoice)->filter()->unique('id');
    $customerNames = $uniqueInvoices->map(fn ($inv) => $inv->salesOrder?->customer_name)->filter()->unique()->values();
    $customerDisplay = $customerNames->count() === 1
        ? $customerNames->first()
        : ($customerNames->isNotEmpty() ? $customerNames->implode(', ') : '-');

    $isSjbAll = $uniqueInvoices->isNotEmpty() && $uniqueInvoices->every(fn ($inv) => str_starts_with((string) ($inv->tax_type ?? ''), 'sjb'));
    $entityTitle = $isSjbAll ? 'PT. SAKTINDO JAYA BERSAMA (SJB)' : 'PT. SAKTINDO JAYA BERSAMA / JAYA SAKTI';

    $totalPaidBatch = (float) $payments->sum('amount');
    $totalBilling = (float) $uniqueInvoices->sum('grand_total');
    $totalOutstanding = (float) $uniqueInvoices->sum('outstanding_amount');
    $allPaid = $uniqueInvoices->isNotEmpty() && $uniqueInvoices->every(fn ($inv) => $inv->status === 'paid' || (float) $inv->outstanding_amount <= 0);

    $terbilangText = function_exists('terbilangRupiah')
        ? terbilangRupiah($totalPaidBatch)
        : ('Rp ' . number_format($totalPaidBatch, 0, ',', '.'));
@endphp

<table class="header-table">
    <tr>
        <td style="width: 52%; vertical-align: top;">
            <div class="company-name">{{ $entityTitle }}</div>
            <div class="company-sub">Divisi Finance &amp; Accounting &bull; Bukti Pelunasan Piutang Gabungan</div>
        </td>
        <td style="width: 48%; vertical-align: top;">
            <div class="doc-title">Bukti Pelunasan Gabungan</div>
            <div class="doc-number">No. Batch: <strong>{{ $batchCode }}</strong> ({{ $uniqueInvoices->count() }} Invoice)</div>
            <div style="text-align: right; margin-top: 4px;">
                @if($allPaid)
                    <span class="badge badge-paid">LUNAS</span>
                @else
                    <span class="badge badge-outstanding">BELUM LUNAS</span>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="meta-table">
    <tr>
        <td class="meta-label">Customer</td>
        <td class="meta-val"><strong>{{ $customerDisplay }}</strong></td>
        <td class="meta-label">Tanggal Pembayaran</td>
        <td class="meta-val">{{ $firstPay?->payment_date ? \Carbon\Carbon::parse($firstPay->payment_date)->format('d/m/Y') : '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Metode / Rekening</td>
        <td class="meta-val">{{ $firstPay ? ucfirst(str_replace('_', ' ', (string) $firstPay->method)) : '-' }} ({{ strtoupper((string) ($firstPay?->receiving_account ?? '-')) }})</td>
        <td class="meta-label">Referensi / Giro</td>
        <td class="meta-val">{{ $firstPay?->reference_number ?: ($firstPay?->giro_number ?: '-') }}</td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th class="text-center" style="width: 5%;">No</th>
            <th style="width: 19%;">No. Payment</th>
            <th style="width: 18%;">No. Invoice</th>
            <th style="width: 22%;">Customer</th>
            <th class="text-right" style="width: 13%;">Tagihan</th>
            <th class="text-right" style="width: 13%;">Dibayar</th>
            <th class="text-right" style="width: 10%;">Sisa</th>
        </tr>
    </thead>
    <tbody>
        @foreach($payments as $idx => $pay)
            @php $inv = $pay->invoice; @endphp
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td><strong>{{ $pay->payment_number }}</strong></td>
                <td><strong>{{ $inv?->invoice_number ?? '-' }}</strong></td>
                <td>{{ $inv?->salesOrder?->customer_name ?? '-' }}</td>
                <td class="text-right">Rp {{ number_format((float) ($inv?->grand_total ?? 0), 0, ',', '.') }}</td>
                <td class="text-right"><strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong></td>
                <td class="text-right">Rp {{ number_format((float) ($inv?->outstanding_amount ?? 0), 0, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="summary-table">
    <tr>
        <td>Total Tagihan Invoice Terpilih ({{ $uniqueInvoices->count() }} Invoice)</td>
        <td class="text-right">Rp {{ number_format($totalBilling, 0, ',', '.') }}</td>
    </tr>
    <tr class="summary-total">
        <td>Total Nominal Pelunasan (Batch)</td>
        <td class="text-right">Rp {{ number_format($totalPaidBatch, 0, ',', '.') }}</td>
    </tr>
    @php
        $batchCashReceivedSum = (float) $payments->sum(fn ($p) => (float) ($p->cash_received ?? 0));
        $batchChangeSum = (float) $payments->sum(fn ($p) => (float) ($p->change_amount ?? 0));
    @endphp
    @if($batchChangeSum > 0)
        <tr>
            <td>Uang Tunai Diterima</td>
            <td class="text-right">Rp {{ number_format($batchCashReceivedSum, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td><strong>Kembalian</strong></td>
            <td class="text-right"><strong>Rp {{ number_format($batchChangeSum, 0, ',', '.') }}</strong></td>
        </tr>
    @endif
    <tr>
        <td>Sisa Tagihan Gabungan (Outstanding)</td>
        <td class="text-right">Rp {{ number_format($totalOutstanding, 0, ',', '.') }}</td>
    </tr>
</table>

<div class="terbilang-box">
    <div class="terbilang-label">Terbilang Total Nominal Pelunasan</div>
    <div class="terbilang-text"># {{ $terbilangText }} #</div>
</div>

<table class="sign-table">
    <tr>
        <td>
            <div>Penyetor / Customer</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $customerNames->count() === 1 ? $customerNames->first() : 'Customer' }}</div>
        </td>
        <td>
            <div>Diterima Oleh (Finance)</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $printedBy }}</div>
        </td>
        <td>
            <div>Disetujui Oleh</div>
            <div class="sign-space"></div>
            <div class="sign-line">Manager Finance / Direktur</div>
        </td>
    </tr>
</table>

<div class="footer-meta">
    Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
</div>
</body>
</html>
