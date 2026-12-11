<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pelunasan Hutang - {{ $supplierPo->po_number }}</title>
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
        .doc-title { font-size: 15px; font-weight: bold; color: #0f172a; text-align: right; text-transform: uppercase; }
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
        .badge-unpaid { background-color: #991b1b; color: #ffffff; }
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
            font-size: 10px;
            text-transform: uppercase;
        }
        .data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 8px;
            font-size: 10.5px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .summary-table { width: 48%; margin-left: 52%; border-collapse: collapse; margin-bottom: 14px; }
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
    $paidAmount = (float) ($supplierPo->paid_amount ?? 0);
    $totalAmount = (float) ($supplierPo->total_amount ?? 0);
    $outstandingAmount = (float) ($supplierPo->effective_outstanding_amount ?? max(0, $totalAmount - $paidAmount));
    $status = $supplierPo->payment_status ?: ($outstandingAmount <= 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid'));
    $terbilangText = function_exists('terbilangRupiah')
        ? terbilangRupiah($paidAmount)
        : ('Rp ' . number_format($paidAmount, 0, ',', '.'));
@endphp

<table class="header-table">
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <div class="company-name">PT. SAKTINDO JAYA BERSAMA</div>
            <div class="company-sub">Divisi Finance &amp; Accounting &bull; Bukti Pembayaran Hutang Supplier (AP)</div>
        </td>
        <td style="width: 45%; vertical-align: top;">
            <div class="doc-title">Bukti Pelunasan Hutang</div>
            <div class="doc-number">No. PO: {{ $supplierPo->po_number }}</div>
            <div style="text-align: right; margin-top: 4px;">
                @if($status === 'paid')
                    <span class="badge badge-paid">LUNAS</span>
                @elseif($status === 'partial')
                    <span class="badge badge-partial">SEBAGIAN (PARTIAL)</span>
                @else
                    <span class="badge badge-unpaid">BELUM BAYAR</span>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="meta-table">
    <tr>
        <td class="meta-label">No. PO</td>
        <td class="meta-val"><strong>{{ $supplierPo->po_number }}</strong></td>
        <td class="meta-label">Supplier</td>
        <td class="meta-val"><strong>{{ $supplierPo->supplier->name ?? '-' }}</strong></td>
    </tr>
    <tr>
        <td class="meta-label">Ref / Inv Supplier</td>
        <td class="meta-val">{{ $supplierPo->reference_number ?: '-' }}</td>
        <td class="meta-label">Tgl Pemesanan</td>
        <td class="meta-val">{{ $supplierPo->order_date ? $supplierPo->order_date->format('d/m/Y') : '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Jatuh Tempo</td>
        <td class="meta-val">{{ $supplierPo->due_date ? $supplierPo->due_date->format('d/m/Y') : '-' }}</td>
        <td class="meta-label">Status Barang</td>
        <td class="meta-val">{{ strtoupper((string) ($supplierPo->status ?? '-')) }}</td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 18%;">No. Payment</th>
            <th style="width: 14%;">Tanggal</th>
            <th style="width: 15%;">Metode</th>
            <th style="width: 23%;">Bank / Referensi</th>
            <th style="width: 12%;">Petugas</th>
            <th class="text-right" style="width: 18%;">Nominal (Rp)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($payments as $pay)
            <tr>
                <td><strong>{{ $pay->payment_number ?: ('AP-' . $pay->id) }}</strong></td>
                <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', (string) ($pay->payment_method ?? '-'))) }}</td>
                <td>
                    {{ $pay->bank_name ? 'Bank: ' . $pay->bank_name : '' }}
                    {{ $pay->reference_number ? ($pay->bank_name ? ' / ' : '') . 'Ref: ' . $pay->reference_number : '' }}
                    @if(!$pay->bank_name && !$pay->reference_number) - @endif
                    @if(!empty($pay->notes))
                        <br><span style="color: #64748b; font-size: 9px;">{{ $pay->notes }}</span>
                    @endif
                </td>
                <td>{{ $pay->user->name ?? 'Finance' }}</td>
                <td class="text-right"><strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="text-center" style="color: #64748b; padding: 14px;">
                    Belum ada catatan pembayaran hutang untuk PO ini.
                </td>
            </tr>
        @endforelse
    </tbody>
</table>

<table class="summary-table">
    <tr>
        <td>Total Tagihan PO Supplier</td>
        <td class="text-right">Rp {{ number_format($totalAmount, 0, ',', '.') }}</td>
    </tr>
    <tr>
        <td>Total Sudah Dibayar</td>
        <td class="text-right">Rp {{ number_format($paidAmount, 0, ',', '.') }}</td>
    </tr>
    <tr class="summary-total">
        <td>Sisa Hutang (Outstanding)</td>
        <td class="text-right">Rp {{ number_format($outstandingAmount, 0, ',', '.') }}</td>
    </tr>
</table>

<div class="terbilang-box">
    <div class="terbilang-label">Terbilang Total Dibayarkan</div>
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
            <div class="sign-line">{{ $supplierPo->supplier->name ?? 'Supplier' }}</div>
        </td>
    </tr>
</table>

<div class="footer-meta">
    Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
</div>
</body>
</html>
