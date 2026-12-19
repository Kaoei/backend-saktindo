<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Daftar Piutang Customer (AR)</title>
    <style>
        @page { margin: 12mm 12mm; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10px;
            color: #111827;
            line-height: 1.35;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #111827;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .company-name {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.3px;
        }
        .report-title {
            font-size: 13px;
            font-weight: bold;
            text-align: right;
            text-transform: uppercase;
        }
        .report-sub {
            font-size: 9px;
            color: #4b5563;
            text-align: right;
        }
        .filter-box {
            border: 1px solid #d1d5db;
            background-color: #f9fafb;
            padding: 6px 8px;
            margin-bottom: 10px;
            font-size: 9.5px;
        }
        .filter-box span.item {
            display: inline-block;
            margin-right: 14px;
        }
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .kpi-table td {
            width: 25%;
            border: 1px solid #d1d5db;
            padding: 6px 8px;
            background-color: #ffffff;
        }
        .kpi-label {
            font-size: 8.5px;
            color: #4b5563;
            text-transform: uppercase;
            font-weight: bold;
        }
        .kpi-value {
            font-size: 12px;
            font-weight: bold;
            margin-top: 2px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5px;
        }
        .data-table th, .data-table td {
            border: 1px solid #9ca3af;
            padding: 4px 6px;
            vertical-align: middle;
        }
        .data-table th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8.5px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: bold; }
        .text-danger { color: #b91c1c; }
        .text-success { color: #15803d; }
        .text-primary { color: #1d4ed8; }
        .text-muted { color: #6b7280; }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            font-size: 8px;
            border-radius: 3px;
            border: 1px solid #9ca3af;
            font-weight: bold;
        }
        .tfoot-row td, .tfoot-row th {
            background-color: #f3f4f6;
            font-weight: bold;
            font-size: 10px;
        }
        .sign-table {
            width: 100%;
            margin-top: 22px;
            border-collapse: collapse;
        }
        .sign-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            font-size: 10px;
        }
        .sign-space { height: 48px; }
        .sign-line {
            display: inline-block;
            border-top: 1px solid #111827;
            padding-top: 3px;
            min-width: 140px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    @php
        $f = $filters ?? [];
        $startLabel = !empty($f['start_date']) ? \Carbon\Carbon::parse($f['start_date'])->format('d/m/Y') : null;
        $endLabel = !empty($f['end_date']) ? \Carbon\Carbon::parse($f['end_date'])->format('d/m/Y') : null;
        $periodeText = ($startLabel && $endLabel)
            ? "{$startLabel} s/d {$endLabel}"
            : ($startLabel ? "Mulai {$startLabel}" : ($endLabel ? "Sampai {$endLabel}" : 'Semua Periode'));

        $ppnText = match ($f['ppn_type'] ?? '') {
            'ppn' => 'PPN',
            'non_ppn' => 'Non-PPN',
            default => 'PPN & Non-PPN',
        };
        $entityText = match ($f['tax_type'] ?? '') {
            'js' => 'JS',
            'sjb' => 'Semua SJB',
            'sjb_pajak' => 'SJB Pajak',
            'sjb_non_pajak' => 'SJB Non Pajak',
            default => 'Semua Entitas',
        };
        $statusText = match ($f['status'] ?? '') {
            'outstanding' => 'Outstanding',
            'partial' => 'Sebagian (Partial)',
            'paid' => 'Lunas',
            'cancelled' => 'Dibatalkan / Dialihkan',
            default => 'Aktif (Belum & Lunas)',
        };
    @endphp

    <table class="header-table">
        <tr>
            <td>
                <div class="company-name">PT. SAKTINDO JAYA BERSAMA / JAYA SAKTI</div>
                <div style="font-size: 9px; color: #4b5563;">Divisi Keuangan &amp; Piutang Usaha (Accounts Receivable)</div>
            </td>
            <td>
                <div class="report-title">LAPORAN DAFTAR PIUTANG CUSTOMER (AR)</div>
                <div class="report-sub">Dicetak: {{ $printedAt->format('d/m/Y H:i') }} oleh {{ $printedBy }}</div>
            </td>
        </tr>
    </table>

    <div class="filter-box">
        <span class="item"><strong>Periode Invoice:</strong> {{ $periodeText }}</span>
        <span class="item"><strong>Pajak:</strong> {{ $ppnText }}</span>
        <span class="item"><strong>Entitas:</strong> {{ $entityText }}</span>
        <span class="item"><strong>Status:</strong> {{ $statusText }}</span>
        @if(!empty($f['search']))
            <span class="item"><strong>Cari:</strong> "{{ $f['search'] }}"</span>
        @endif
        @if(!empty($f['revised_only']))
            <span class="item"><strong>Revisi:</strong> Hanya Sudah Diubah</span>
        @endif
    </div>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Jumlah Invoice</div>
                <div class="kpi-value">{{ number_format($invoices->count(), 0, ',', '.') }} Dokumen</div>
            </td>
            <td>
                <div class="kpi-label">Total Tagihan</div>
                <div class="kpi-value text-primary">Rp {{ number_format((float) $totalTagihan, 0, ',', '.') }}</div>
            </td>
            <td>
                <div class="kpi-label">Total Sudah Dibayar</div>
                <div class="kpi-value text-success">Rp {{ number_format((float) $totalDibayar, 0, ',', '.') }}</div>
            </td>
            <td>
                <div class="kpi-label">Total Sisa Piutang (Outstanding)</div>
                <div class="kpi-value text-danger">Rp {{ number_format((float) $totalOutstanding, 0, ',', '.') }}</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">No</th>
                <th style="width: 13%;">No. Invoice</th>
                <th class="text-center" style="width: 9%;">Entitas</th>
                <th style="width: 13%;">No. Faktur Pajak</th>
                <th style="width: 17%;">Customer</th>
                <th class="text-center" style="width: 8%;">Tgl Invoice</th>
                <th class="text-center" style="width: 8%;">Jatuh Tempo</th>
                <th class="text-right" style="width: 10%;">Total Tagihan</th>
                <th class="text-right" style="width: 9%;">Dibayar</th>
                <th class="text-right" style="width: 10%;">Outstanding</th>
                <th class="text-center" style="width: 9%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $idx => $inv)
                @php
                    $isNearbyOrder = ($inv->salesOrder?->sales_type === 'nearby_store');
                    $entityLabel = $isNearbyOrder
                        ? ($inv->tax_type === 'sjb_pajak' ? 'NEARBY PAJAK' : 'NEARBY NON PAJAK')
                        : strtoupper(str_replace('_', ' ', (string) $inv->tax_type));
                    $stLabel = match ($inv->status) {
                        'paid' => 'LUNAS',
                        'partial' => 'SEBAGIAN',
                        'cancelled' => 'BATAL',
                        default => 'OUTSTANDING',
                    };
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="fw-bold">{{ $inv->invoice_number }}</td>
                    <td class="text-center"><span class="badge">{{ $entityLabel }}</span></td>
                    <td>{{ $inv->faktur_number ?: '-' }}</td>
                    <td>{{ $inv->salesOrder->customer_name ?? '-' }}</td>
                    <td class="text-center">{{ $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date)->format('d/m/Y') : '-' }}</td>
                    <td class="text-center">{{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d/m/Y') : '-' }}</td>
                    <td class="text-right">Rp {{ number_format((float) $inv->grand_total, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format((float) $inv->paid_amount, 0, ',', '.') }}</td>
                    <td class="text-right fw-bold {{ (float) $inv->outstanding_amount > 0 ? 'text-danger' : 'text-muted' }}">
                        Rp {{ number_format((float) $inv->outstanding_amount, 0, ',', '.') }}
                    </td>
                    <td class="text-center"><span class="badge">{{ $stLabel }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center text-muted" style="padding: 16px;">
                        Tidak ada data piutang yang sesuai dengan filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if($invoices->isNotEmpty())
            <tfoot>
                <tr class="tfoot-row">
                    <td colspan="7" class="text-right">TOTAL KESELURUHAN ({{ $invoices->count() }} INVOICE)</td>
                    <td class="text-right text-primary">Rp {{ number_format((float) $totalTagihan, 0, ',', '.') }}</td>
                    <td class="text-right text-success">Rp {{ number_format((float) $totalDibayar, 0, ',', '.') }}</td>
                    <td class="text-right text-danger">Rp {{ number_format((float) $totalOutstanding, 0, ',', '.') }}</td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div>Dibuat Oleh,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $printedBy }}</div>
            </td>
            <td>
                <div>Diperiksa Oleh (Finance),</div>
                <div class="sign-space"></div>
                <div class="sign-line">Staff Finance</div>
            </td>
            <td>
                <div>Mengetahui,</div>
                <div class="sign-space"></div>
                <div class="sign-line">Direktur</div>
            </td>
        </tr>
    </table>
</body>
</html>
