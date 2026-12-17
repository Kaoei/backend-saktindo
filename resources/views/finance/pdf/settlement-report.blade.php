<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pelunasan Piutang &amp; Hutang</title>
    <style>
        @page { margin: 16mm 14mm; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #111827;
            line-height: 1.4;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .company-name {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
        }
        .company-sub {
            font-size: 9.5px;
            color: #475569;
        }
        .doc-title {
            font-size: 13.5px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            text-transform: uppercase;
        }
        .doc-period {
            font-size: 9.5px;
            color: #334155;
            text-align: right;
            margin-top: 2px;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 7px 9px;
            vertical-align: top;
        }
        .kpi-label {
            font-size: 8.5px;
            text-transform: uppercase;
            color: #475569;
            font-weight: bold;
        }
        .kpi-value {
            font-size: 12px;
            font-weight: bold;
            margin-top: 3px;
            color: #0f172a;
        }
        .kpi-sub {
            font-size: 8px;
            color: #475569;
            margin-top: 2px;
        }
        .filter-note {
            border: 1px solid #cbd5e1;
            border-left: 3px solid #1e293b;
            background-color: #f8fafc;
            padding: 5px 8px;
            margin: 6px 0 10px;
            font-size: 8.8px;
            color: #334155;
        }
        .text-success { color: #15803d; }
        .text-danger { color: #b91c1c; }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            background-color: #e2e8f0;
            padding: 5px 8px;
            margin-top: 12px;
            margin-bottom: 6px;
            border-left: 3px solid #1e293b;
            text-transform: uppercase;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .data-table th {
            background-color: #1e293b;
            color: #ffffff;
            text-align: left;
            padding: 5px 6px;
            font-size: 9px;
            text-transform: uppercase;
        }
        .data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 5px 6px;
            font-size: 9.5px;
            vertical-align: top;
        }
        .data-table tfoot td {
            font-weight: bold;
            background-color: #f1f5f9;
            border-top: 1.5px solid #334155;
            border-bottom: 1.5px solid #334155;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .footer-meta {
            margin-top: 16px;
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
            opacity: 0.22;
            transform: rotate(-35deg);
            z-index: -1000;
        }
    </style>
</head>
<body>
@if(($type ?? 'all') === 'ap')
    <div class="watermark-copy">COPY</div>
@endif
@php
    $titleText = match ($type ?? 'all') {
        'ar' => 'Laporan Pelunasan Piutang (AR)',
        'ap' => 'Laporan Pelunasan Hutang (AP)',
        default => 'Laporan Pelunasan Piutang & Hutang',
    };
    $periodText = ($startDate || $endDate)
        ? 'Periode: ' . ($startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : 'Awal') . ' s/d ' . ($endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : 'Sekarang')
        : 'Periode: Semua Tanggal';
    $activeMethodLabel = $paymentGroupLabel ?? null;
    if (!$activeMethodLabel && !empty($paymentGroup)) {
        $activeMethodLabel = match ($paymentGroup) {
            'cash' => 'Cash / Tunai',
            'qris' => 'QRIS',
            'transfer_js' => 'Transfer JS (BCA JS / Mandiri JS)',
            'transfer_sjb' => 'Transfer SJB (BCA SJB / Mandiri SJB)',
            'giro' => 'Cek / Giro',
            default => strtoupper((string) $paymentGroup),
        };
    }
    $filterMethodText = $activeMethodLabel
        ? 'Filter Metode: ' . $activeMethodLabel
        : 'Filter Metode: Semua Metode Pembayaran';
@endphp

<table class="header-table">
    <tr>
        <td style="width: 55%;">
            <div class="company-name">PT. SAKTINDO JAYA BERSAMA</div>
            <div class="company-sub">Divisi Finance &amp; Accounting &bull; Rekapitulasi Pelunasan</div>
        </td>
        <td style="width: 45%;">
            <div class="doc-title">{{ $titleText }}</div>
            <div class="doc-period">{{ $periodText }}</div>
            <div class="doc-period" style="font-weight: bold; color: #0f172a;">{{ $filterMethodText }}</div>
        </td>
    </tr>
</table>

<table class="kpi-table">
    <tr>
        @if(($type ?? 'all') !== 'ap')
            <td class="kpi-card">
                <div class="kpi-label">Total Tagihan Piutang (AR)</div>
                <div class="kpi-value">Rp {{ number_format($summary['ar_billing'] ?? 0, 0, ',', '.') }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Pelunasan Piutang Masuk</div>
                <div class="kpi-value text-success">Rp {{ number_format($summary['ar_collected'] ?? 0, 0, ',', '.') }}</div>
                @if($activeMethodLabel)
                    <div class="kpi-sub">Semua Metode Pembayaran</div>
                @endif
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Sisa Piutang (Outstanding)</div>
                <div class="kpi-value text-danger">Rp {{ number_format($summary['ar_outstanding'] ?? 0, 0, ',', '.') }}</div>
            </td>
        @endif
        @if(($type ?? 'all') !== 'ar')
            <td class="kpi-card">
                <div class="kpi-label">Total Pembelian / Hutang (AP)</div>
                <div class="kpi-value">Rp {{ number_format($summary['ap_purchase'] ?? 0, 0, ',', '.') }}</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Pelunasan Hutang Keluar</div>
                <div class="kpi-value text-success">Rp {{ number_format($summary['ap_paid'] ?? 0, 0, ',', '.') }}</div>
                @if($activeMethodLabel)
                    <div class="kpi-sub">Semua Metode Pembayaran</div>
                @endif
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Sisa Hutang Supplier</div>
                <div class="kpi-value text-danger">Rp {{ number_format($summary['ap_outstanding'] ?? 0, 0, ',', '.') }}</div>
            </td>
        @endif
    </tr>
</table>

@if(($type ?? 'all') !== 'ap')
    <div class="section-title">
        1. Rekap Piutang Bulanan (Accounts Receivable){{ $activeMethodLabel ? ' — Semua Metode Pembayaran' : '' }}
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 22%;">Bulan</th>
                <th class="text-right" style="width: 26%;">Total Tagihan</th>
                <th class="text-right" style="width: 26%;">Total Tertagih (Lunas)</th>
                <th class="text-right" style="width: 26%;">Sisa Outstanding</th>
            </tr>
        </thead>
        <tbody>
            @forelse($arMonthly as $ar)
                <tr>
                    <td><strong>{{ $ar->month }}</strong></td>
                    <td class="text-right">Rp {{ number_format((float) $ar->total_billing, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format((float) $ar->total_collected, 0, ',', '.') }}</td>
                    <td class="text-right text-danger">Rp {{ number_format(max(0, (float) $ar->total_billing - (float) $ar->total_collected), 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center" style="color: #64748b;">Belum ada data piutang pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($arMonthly->isNotEmpty())
            <tfoot>
                <tr>
                    <td>TOTAL</td>
                    <td class="text-right">Rp {{ number_format($summary['ar_billing'] ?? 0, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format($summary['ar_collected'] ?? 0, 0, ',', '.') }}</td>
                    <td class="text-right text-danger">Rp {{ number_format($summary['ar_outstanding'] ?? 0, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="section-title">
        Rekap &amp; Rincian Pelunasan Piutang (AR) per Metode Pembayaran{{ $activeMethodLabel ? ' — Filter: ' . $activeMethodLabel : '' }}
    </div>
    @if($activeMethodLabel)
        <div class="filter-note">
            <strong>Catatan Filter:</strong> Rekap Piutang Bulanan di atas mencakup <strong>Semua Metode Pembayaran</strong> pada periode terpilih, sedangkan rincian di bawah difilter khusus untuk metode <strong>{{ $activeMethodLabel }}</strong>.
        </div>
    @endif
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 50%;">Metode / Rekening Pembayaran</th>
                <th class="text-right" style="width: 20%;">Jumlah Transaksi</th>
                <th class="text-right" style="width: 30%;">Total Nominal</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($arGroupedPayments ?? []) as $grp)
                <tr>
                    <td><strong>{{ $grp['label'] }}</strong></td>
                    <td class="text-right">{{ $grp['count'] }} transaksi</td>
                    <td class="text-right text-success"><strong>Rp {{ number_format($grp['total'], 0, ',', '.') }}</strong></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL PELUNASAN PIUTANG{{ $activeMethodLabel ? ' (' . strtoupper($activeMethodLabel) . ')' : '' }}</td>
                <td class="text-right">{{ $arPayments->count() }} transaksi</td>
                <td class="text-right text-success">Rp {{ number_format($summary['ar_payments_total'] ?? 0, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    @foreach(($arGroupedPayments ?? []) as $grp)
        @if($grp['count'] > 0)
            <div style="font-size: 9.5px; font-weight: bold; color: #1e293b; margin: 10px 0 4px;">
                {{ $grp['label'] }} ({{ $grp['count'] }} Transaksi — Subtotal: Rp {{ number_format($grp['total'], 0, ',', '.') }})
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 16%;">No. Payment</th>
                        <th style="width: 11%;">Tanggal</th>
                        <th style="width: 18%;">No. Invoice</th>
                        <th style="width: 23%;">Customer</th>
                        <th style="width: 18%;">Bank / Ref</th>
                        <th class="text-right" style="width: 14%;">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($grp['items'] as $pay)
                        <tr>
                            <td><strong>{{ $pay->payment_number }}</strong></td>
                            <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                            <td>{{ $pay->invoice->invoice_number ?? '-' }}</td>
                            <td>{{ $pay->invoice?->salesOrder?->customer_name ?? '-' }}</td>
                            <td>{{ $pay->bank_name ?: strtoupper((string) ($pay->receiving_account ?? '-')) }}{{ $pay->reference_number ? ' / ' . $pay->reference_number : '' }}</td>
                            <td class="text-right text-success">
                                <strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong>
                                @if($pay->change_amount !== null && (float) $pay->change_amount > 0)
                                    <br><span style="color:#475569; font-size:8.5px; font-weight:normal;">Tunai: Rp {{ number_format((float) $pay->cash_received, 0, ',', '.') }} | Kembali: Rp {{ number_format((float) $pay->change_amount, 0, ',', '.') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5">SUBTOTAL {{ strtoupper($grp['label']) }}</td>
                        <td class="text-right text-success">Rp {{ number_format($grp['total'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif
    @endforeach

    @if($arPayments->isEmpty())
        <table class="data-table">
            <tbody>
                <tr>
                    <td class="text-center" style="color: #64748b;">Belum ada transaksi pelunasan piutang pada periode ini.</td>
                </tr>
            </tbody>
        </table>
    @endif
@endif

@if(($type ?? 'all') !== 'ar')
    <div class="section-title">
        {{ ($type ?? 'all') === 'ap' ? '1.' : '2.' }} Rekap Hutang Bulanan (Accounts Payable){{ $activeMethodLabel ? ' — Semua Metode Pembayaran' : '' }}
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 22%;">Bulan</th>
                <th class="text-right" style="width: 26%;">Total Pembelian (PO)</th>
                <th class="text-right" style="width: 26%;">Total Dibayar</th>
                <th class="text-right" style="width: 26%;">Sisa Hutang</th>
            </tr>
        </thead>
        <tbody>
            @forelse($apMonthly as $ap)
                @php
                    $apPaid = (float) ($ap->total_paid ?? 0);
                    $apPurchase = (float) ($ap->total_purchase ?? 0);
                @endphp
                <tr>
                    <td><strong>{{ $ap->month }}</strong></td>
                    <td class="text-right">Rp {{ number_format($apPurchase, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format($apPaid, 0, ',', '.') }}</td>
                    <td class="text-right text-danger">Rp {{ number_format(max(0, $apPurchase - $apPaid), 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center" style="color: #64748b;">Belum ada data hutang bulanan pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($apMonthly->isNotEmpty())
            <tfoot>
                <tr>
                    <td>TOTAL</td>
                    <td class="text-right">Rp {{ number_format($summary['ap_purchase'] ?? 0, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format($summary['ap_paid'] ?? 0, 0, ',', '.') }}</td>
                    <td class="text-right text-danger">Rp {{ number_format($summary['ap_outstanding'] ?? 0, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="section-title">
        Rekap &amp; Rincian Pelunasan Hutang (AP) per Metode Pembayaran{{ $activeMethodLabel ? ' — Filter: ' . $activeMethodLabel : '' }}
    </div>
    @if($activeMethodLabel)
        <div class="filter-note">
            <strong>Catatan Filter:</strong> Rekap Hutang Bulanan di atas mencakup <strong>Semua Metode Pembayaran</strong> pada periode terpilih, sedangkan rincian di bawah difilter khusus untuk metode <strong>{{ $activeMethodLabel }}</strong>.
        </div>
    @endif
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 50%;">Metode / Rekening Pembayaran</th>
                <th class="text-right" style="width: 20%;">Jumlah Transaksi</th>
                <th class="text-right" style="width: 30%;">Total Nominal</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($apGroupedPayments ?? []) as $grp)
                <tr>
                    <td><strong>{{ $grp['label'] }}</strong></td>
                    <td class="text-right">{{ $grp['count'] }} transaksi</td>
                    <td class="text-right text-success"><strong>Rp {{ number_format($grp['total'], 0, ',', '.') }}</strong></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL PELUNASAN HUTANG{{ $activeMethodLabel ? ' (' . strtoupper($activeMethodLabel) . ')' : '' }}</td>
                <td class="text-right">{{ $apPayments->count() }} transaksi</td>
                <td class="text-right text-success">Rp {{ number_format($summary['ap_payments_total'] ?? 0, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    @foreach(($apGroupedPayments ?? []) as $grp)
        @if($grp['count'] > 0)
            <div style="font-size: 9.5px; font-weight: bold; color: #1e293b; margin: 10px 0 4px;">
                {{ $grp['label'] }} ({{ $grp['count'] }} Transaksi — Subtotal: Rp {{ number_format($grp['total'], 0, ',', '.') }})
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 16%;">No. Payment</th>
                        <th style="width: 11%;">Tanggal</th>
                        <th style="width: 18%;">No. PO Supplier</th>
                        <th style="width: 23%;">Supplier</th>
                        <th style="width: 18%;">Bank / Ref</th>
                        <th class="text-right" style="width: 14%;">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($grp['items'] as $pay)
                        <tr>
                            <td><strong>{{ $pay->payment_number ?: ('AP-' . $pay->id) }}</strong></td>
                            <td>{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                            <td>{{ $pay->supplierPo->po_number ?? '-' }}</td>
                            <td>{{ $pay->supplierPo?->supplier?->name ?? '-' }}</td>
                            <td>{{ $pay->bank_name ?: '-' }}{{ $pay->reference_number ? ' / ' . $pay->reference_number : '' }}</td>
                            <td class="text-right text-success"><strong>Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5">SUBTOTAL {{ strtoupper($grp['label']) }}</td>
                        <td class="text-right text-success">Rp {{ number_format($grp['total'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif
    @endforeach

    @if($apPayments->isEmpty())
        <table class="data-table">
            <tbody>
                <tr>
                    <td class="text-center" style="color: #64748b;">Belum ada transaksi pelunasan hutang pada periode ini.</td>
                </tr>
            </tbody>
        </table>
    @endif
@endif

<div class="footer-meta">
    Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
</div>
</body>
</html>
