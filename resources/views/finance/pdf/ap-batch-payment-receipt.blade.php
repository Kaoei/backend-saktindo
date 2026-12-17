<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pelunasan Hutang Gabungan - {{ $batchCode }}</title>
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
        .badge-partial { background-color: #b45309; color: #ffffff; }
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
            opacity: 0.22;
            transform: rotate(-35deg);
            z-index: -1000;
        }
    </style>
</head>
<body>
<div class="watermark-copy">COPY</div>
@php
    $firstPay = $payments->first();
    $supplierNames = $payments->map(fn ($p) => $p->supplierPo?->supplier?->name)->filter()->unique()->values();
    $supplierDisplay = $supplierNames->count() === 1
        ? $supplierNames->first()
        : ($supplierNames->isNotEmpty() ? $supplierNames->implode(', ') : '-');

    $totalTransfer = (float) $payments->sum('amount');
    $uniquePos = $payments->map(fn ($p) => $p->supplierPo)->filter()->unique('id');
    $totalTagihanPo = (float) $uniquePos->sum('total_amount');
    $totalOutstandingPo = (float) $uniquePos->sum(fn ($po) => (float) ($po->effective_outstanding_amount ?? 0));
    $allPaid = $uniquePos->isNotEmpty() && $uniquePos->every(fn ($po) => $po->payment_status === 'paid' || (float) ($po->effective_outstanding_amount ?? 0) <= 0);
    $methodLabel = $firstPay ? ucfirst(str_replace('_', ' ', (string) $firstPay->payment_method)) : '-';

    $terbilangText = function_exists('terbilangRupiah')
        ? terbilangRupiah($totalTransfer)
        : ('Rp ' . number_format($totalTransfer, 0, ',', '.'));
@endphp

<table class="header-table">
    <tr>
        <td style="width: 52%; vertical-align: top;">
            <div class="company-name">PT. SAKTINDO JAYA BERSAMA</div>
            <div class="company-sub">Divisi Finance &amp; Accounting &bull; Bukti Pembayaran Hutang Gabungan (1x Transfer)</div>
        </td>
        <td style="width: 48%; vertical-align: top;">
            <div class="doc-title">Bukti Pelunasan Hutang Gabungan</div>
            <div class="doc-number">No. Batch: <strong>{{ $batchCode }}</strong> ({{ $uniquePos->count() }} Tagihan PO)</div>
            <div style="text-align: right; margin-top: 4px;">
                @if($allPaid)
                    <span class="badge badge-paid">LUNAS</span>
                @else
                    <span class="badge badge-partial">SEBAGIAN (PARTIAL)</span>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="meta-table">
    <tr>
        <td class="meta-label">Supplier</td>
        <td class="meta-val"><strong>{{ $supplierDisplay }}</strong></td>
        <td class="meta-label">Tanggal Pembayaran</td>
        <td class="meta-val">{{ $firstPay?->payment_date ? \Carbon\Carbon::parse($firstPay->payment_date)->format('d/m/Y') : '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Metode Bayar</td>
        <td class="meta-val">{{ $methodLabel }}</td>
        <td class="meta-label">Bank / Referensi TF</td>
        <td class="meta-val">
            {{ $firstPay?->bank_name ?: '-' }}
            @if($firstPay?->reference_number)
                &bull; Ref: <strong>{{ $firstPay->reference_number }}</strong>
            @endif
        </td>
    </tr>
    <tr>
        <td class="meta-label">Jumlah Tagihan</td>
        <td class="meta-val">{{ $uniquePos->count() }} PO Supplier</td>
        <td class="meta-label">Dicatat Oleh</td>
        <td class="meta-val">{{ $firstPay?->user?->name ?? 'Finance' }}</td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th class="text-center" style="width: 5%;">No</th>
            <th style="width: 18%;">No. Payment</th>
            <th style="width: 16%;">No. PO / Inv Supplier</th>
            <th style="width: 19%;">Supplier</th>
            <th class="text-right" style="width: 15%;">Total Tagihan</th>
            <th class="text-right" style="width: 15%;">Dibayar (TF)</th>
            <th class="text-right" style="width: 12%;">Sisa</th>
        </tr>
    </thead>
    <tbody>
        @foreach($payments as $idx => $pay)
            @php
                $po = $pay->supplierPo;
                $poTotal = (float) ($po?->total_amount ?? 0);
                $poOut = (float) ($po?->effective_outstanding_amount ?? 0);
            @endphp
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td><strong>{{ $pay->payment_number ?: ('AP-' . $pay->id) }}</strong></td>
                <td>
                    <strong>{{ $po?->po_number ?? '-' }}</strong>
                    @if(!empty($po?->reference_number) && $po->reference_number !== $po->po_number)
                        <br><span style="color: #64748b; font-size: 9px;">Ref: {{ $po->reference_number }}</span>
                    @endif
                </td>
                <td>{{ $po?->supplier?->name ?? '-' }}</td>
                <td class="text-right">Rp {{ number_format($poTotal, 0, ',', '.') }}</td>
                <td class="text-right">
                    <strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong>
                    @if(!empty($pay->notes) && str_contains($pay->notes, 'Penghapusan Selisih'))
                        <br><span style="color: #64748b; font-size: 8.5px;">{{ $pay->notes }}</span>
                    @endif
                </td>
                <td class="text-right">Rp {{ number_format($poOut, 0, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="summary-table">
    <tr>
        <td>Total Tagihan PO Terpilih ({{ $uniquePos->count() }} PO)</td>
        <td class="text-right">Rp {{ number_format($totalTagihanPo, 0, ',', '.') }}</td>
    </tr>
    <tr class="summary-total">
        <td>Total Nominal Pembayaran / Transfer</td>
        <td class="text-right">Rp {{ number_format($totalTransfer, 0, ',', '.') }}</td>
    </tr>
    <tr>
        <td>Sisa Hutang Gabungan (Outstanding)</td>
        <td class="text-right">Rp {{ number_format($totalOutstandingPo, 0, ',', '.') }}</td>
    </tr>
</table>

<div class="terbilang-box">
    <div class="terbilang-label">Terbilang Total Nominal Transfer / Dibayarkan</div>
    <div class="terbilang-text"># {{ $terbilangText }} #</div>
</div>

<table class="sign-table">
    <tr>
        <td>
            <div>Dibayarkan Oleh (Finance)</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $printedBy }}</div>
        </td>
        <td>
            <div>Disetujui Oleh</div>
            <div class="sign-space"></div>
            <div class="sign-line">Manager Finance / Direktur</div>
        </td>
        <td>
            <div>Penerima / Supplier</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $supplierNames->count() === 1 ? $supplierNames->first() : 'Supplier' }}</div>
        </td>
    </tr>
</table>

<div class="footer-meta">
    Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
</div>
</body>
</html>
