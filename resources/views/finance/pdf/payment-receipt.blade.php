<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pelunasan - {{ $payment ? $payment->payment_number : $invoice->invoice_number }}</title>
    <style>
        @page {
            margin: 18mm 16mm;
        }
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
        .company-name {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.3px;
        }
        .company-sub {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .doc-title {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        .doc-number {
            font-size: 11px;
            color: #334155;
            text-align: right;
            margin-top: 3px;
        }
        .badge {
            display: inline-block;
            padding: 2px 7px;
            font-size: 9px;
            font-weight: bold;
            border-radius: 3px;
            text-transform: uppercase;
        }
        .badge-paid {
            background-color: #166534;
            color: #ffffff;
        }
        .badge-outstanding {
            background-color: #b45309;
            color: #ffffff;
        }
        .badge-entity {
            background-color: #1e3a8a;
            color: #ffffff;
        }
        .badge-revised {
            background-color: #92400e;
            color: #ffffff;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-table td {
            padding: 4px 6px;
            vertical-align: top;
        }
        .meta-label {
            width: 18%;
            color: #475569;
            font-weight: bold;
        }
        .meta-val {
            width: 32%;
            color: #0f172a;
        }
        .notice-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 3px solid #1e3a8a;
            padding: 7px 10px;
            margin-bottom: 12px;
            font-size: 10px;
            color: #334155;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .data-table th {
            background-color: #1e293b;
            color: #ffffff;
            text-align: left;
            padding: 7px 8px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 8px;
            font-size: 10.5px;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .summary-wrap {
            width: 100%;
            margin-bottom: 14px;
        }
        .summary-table {
            width: 48%;
            margin-left: 52%;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 5px 8px;
            border-bottom: 1px solid #e2e8f0;
        }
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
        .terbilang-label {
            font-weight: bold;
            color: #475569;
            text-transform: uppercase;
            font-size: 9px;
            margin-bottom: 2px;
        }
        .terbilang-text {
            font-style: italic;
            font-weight: bold;
            color: #0f172a;
        }
        .sign-table {
            width: 100%;
            margin-top: 24px;
            text-align: center;
        }
        .sign-table td {
            width: 33.33%;
            vertical-align: top;
            padding: 0 10px;
        }
        .sign-space {
            height: 54px;
        }
        .sign-line {
            border-top: 1px solid #475569;
            padding-top: 4px;
            font-size: 10px;
            color: #334155;
        }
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
    $isSjb = str_starts_with((string) ($invoice->tax_type ?? ''), 'sjb');
    $entityTitle = $isSjb ? 'PT. SAKTINDO JAYA BERSAMA (SJB)' : 'JAYA SAKTI (JS)';
    $taxLabel = match ($invoice->tax_type) {
        'sjb_pajak' => 'SJB PAJAK (PPN 11%)',
        'sjb_non_pajak' => 'SJB NON PAJAK',
        'js' => 'JS',
        default => strtoupper((string) $invoice->tax_type),
    };
    $displayAmount = $payment ? (float) $payment->amount : (float) $invoice->paid_amount;
    $terbilangText = function_exists('terbilangRupiah')
        ? terbilangRupiah($displayAmount)
        : ('Rp ' . number_format($displayAmount, 0, ',', '.'));
    $sourceJsNumbers = $invoice->transferred_from_display;
@endphp

<table class="header-table">
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <div class="company-name">{{ $entityTitle }}</div>
            <div class="company-sub">
                Divisi Finance &amp; Accounting &bull; Dokumen Resmi Pelunasan Piutang
            </div>
        </td>
        <td style="width: 45%; vertical-align: top;">
            <div class="doc-title">
                {{ $payment ? 'Kwitansi Pembayaran' : 'Bukti Pelunasan Invoice' }}
            </div>
            <div class="doc-number">
                {{ $payment ? 'No. Payment: ' . $payment->payment_number : 'No. Invoice: ' . $invoice->invoice_number }}
            </div>
            <div style="text-align: right; margin-top: 4px;">
                <span class="badge badge-entity">{{ $taxLabel }}</span>
                @if($invoice->status === 'paid' || (float) $invoice->outstanding_amount <= 0)
                    <span class="badge badge-paid">LUNAS</span>
                @else
                    <span class="badge badge-outstanding">BELUM LUNAS</span>
                @endif
                @if($invoice->is_revised)
                    <span class="badge badge-revised">REVISI {{ $invoice->revision_count > 1 ? '(' . $invoice->revision_count . 'x)' : '' }}</span>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="meta-table">
    <tr>
        <td class="meta-label">No. Invoice</td>
        <td class="meta-val"><strong>{{ $invoice->invoice_number }}</strong></td>
        <td class="meta-label">Customer</td>
        <td class="meta-val"><strong>{{ $invoice->salesOrder->customer_name ?? '-' }}</strong></td>
    </tr>
    <tr>
        <td class="meta-label">Tgl Invoice</td>
        <td class="meta-val">{{ $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->format('d/m/Y') : '-' }}</td>
        <td class="meta-label">Jatuh Tempo</td>
        <td class="meta-val">{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') : '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Jenis Invoice</td>
        <td class="meta-val">{{ ucfirst($invoice->invoice_type ?? 'normal') }} ({{ $taxLabel }})</td>
        <td class="meta-label">No. Faktur Pajak</td>
        <td class="meta-val">{{ $invoice->faktur_number ?: '-' }}</td>
    </tr>
</table>

@if(!empty($sourceJsNumbers))
    <div class="notice-box">
        <strong>Referensi Pemindahan / Penggabungan dari Invoice JS:</strong> {{ $sourceJsNumbers }}
        @if(!empty($invoice->transfer_reason))
            <br><span>Catatan: {{ $invoice->transfer_reason }}</span>
        @endif
    </div>
@endif

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 18%;">No. Payment</th>
            <th style="width: 14%;">Tanggal</th>
            <th style="width: 15%;">Metode</th>
            <th style="width: 14%;">Rekening</th>
            <th style="width: 21%;">Referensi / Giro</th>
            <th class="text-right" style="width: 18%;">Nominal (Rp)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($payments as $pay)
            <tr>
                <td><strong>{{ $pay->payment_number }}</strong></td>
                <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', (string) $pay->method)) }}</td>
                <td>{{ strtoupper((string) ($pay->receiving_account ?? '-')) }}</td>
                <td>
                    @if($pay->method === 'giro')
                        Bank: {{ $pay->bank_name ?: '-' }}<br>
                        No. Giro: {{ $pay->giro_number ?: ($pay->reference_number ?: '-') }}<br>
                        Status: {{ strtoupper((string) ($pay->giro_status ?? 'pending')) }}
                    @else
                        {{ $pay->reference_number ?: '-' }}
                    @endif
                    @if(!empty($pay->notes))
                        <br><span style="color:#64748b; font-size:9px;">{{ $pay->notes }}</span>
                    @endif
                </td>
                <td class="text-right">
                    <strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong>
                    @if($pay->change_amount !== null && (float) $pay->change_amount > 0)
                        <br><span style="color:#475569; font-size:9px;">Tunai: Rp {{ number_format((float) $pay->cash_received, 0, ',', '.') }}</span>
                        <br><span style="color:#166534; font-size:9px;">Kembalian: Rp {{ number_format((float) $pay->change_amount, 0, ',', '.') }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="text-center" style="color: #64748b; padding: 14px;">
                    Belum ada catatan pembayaran untuk invoice ini.
                </td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="summary-wrap">
    <table class="summary-table">
        <tr>
            <td>Total Tagihan Invoice</td>
            <td class="text-right">Rp {{ number_format((float) $invoice->grand_total, 0, ',', '.') }}</td>
        </tr>
        @if($payment)
            <tr>
                <td>Nominal Pembayaran Ini</td>
                <td class="text-right"><strong>Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</strong></td>
            </tr>
            @if($payment->change_amount !== null && (float) $payment->change_amount > 0)
                <tr>
                    <td>Uang Tunai Diterima</td>
                    <td class="text-right">Rp {{ number_format((float) $payment->cash_received, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td>Kembalian</td>
                    <td class="text-right"><strong>Rp {{ number_format((float) $payment->change_amount, 0, ',', '.') }}</strong></td>
                </tr>
            @endif
        @endif
        <tr>
            <td>Total Sudah Dibayar</td>
            <td class="text-right">Rp {{ number_format((float) $invoice->paid_amount, 0, ',', '.') }}</td>
        </tr>
        <tr class="summary-total">
            <td>Sisa Tagihan (Outstanding)</td>
            <td class="text-right">Rp {{ number_format((float) $invoice->outstanding_amount, 0, ',', '.') }}</td>
        </tr>
    </table>
</div>

<div class="terbilang-box">
    <div class="terbilang-label">{{ $payment ? 'Terbilang Nominal Pembayaran' : 'Terbilang Total Terbayar' }}</div>
    <div class="terbilang-text"># {{ $terbilangText }} #</div>
</div>

<table class="sign-table">
    <tr>
        <td>
            <div>Penyetor / Customer</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $invoice->salesOrder->customer_name ?? 'Customer' }}</div>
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
