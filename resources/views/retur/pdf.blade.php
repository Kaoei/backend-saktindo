<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Retur Barang - {{ $retur->id }}</title>
    <style>
        @page { margin: 14mm 14mm; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #111827;
            line-height: 1.4;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #111827;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .company-name {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 0.3px;
        }
        .doc-title {
            font-size: 14px;
            font-weight: bold;
            text-align: right;
            text-transform: uppercase;
        }
        .doc-subtitle {
            font-size: 10px;
            text-align: right;
            color: #4b5563;
        }
        .info-table {
            width: 100%;
            margin-bottom: 14px;
            border-collapse: collapse;
        }
        .info-table td {
            padding: 3px 4px;
            vertical-align: top;
        }
        .info-label {
            color: #4b5563;
            width: 18%;
        }
        .info-val {
            font-weight: 600;
            width: 32%;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .items-table th, .items-table td {
            border: 1px solid #374151;
            padding: 6px 7px;
        }
        .items-table th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: bold; }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            font-size: 9px;
            border-radius: 3px;
            border: 1px solid #9ca3af;
        }
        .note-box {
            border: 1px solid #d1d5db;
            background-color: #f9fafb;
            padding: 8px 10px;
            margin-bottom: 20px;
            font-size: 10px;
        }
        .sign-table {
            width: 100%;
            margin-top: 26px;
            border-collapse: collapse;
        }
        .sign-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
        }
        .sign-space {
            height: 56px;
        }
        .sign-line {
            display: inline-block;
            border-top: 1px solid #111827;
            padding-top: 4px;
            min-width: 140px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <div class="company-name">PT. SAKTINDO JAYA BERSAMA / JAYA SAKTI</div>
                <div style="font-size: 10px; color: #4b5563;">Sistem Manajemen Gudang &amp; Distribusi</div>
            </td>
            <td>
                <div class="doc-title">
                    {{ $retur->is_purchase ? 'BUKTI RETUR PEMBELIAN' : 'BUKTI RETUR PENJUALAN' }}
                </div>
                <div class="doc-subtitle">No. Dokumen: <strong>{{ $retur->id }}</strong></div>
            </td>
        </tr>
    </table>

    <table class="info-table">
        <tr>
            <td class="info-label">Jenis Retur</td>
            <td class="info-val">: {{ $retur->type_label }}</td>
            <td class="info-label">Tanggal Retur</td>
            <td class="info-val">: {{ $retur->return_date ? $retur->return_date->format('d/m/Y') : '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">{{ $retur->is_purchase ? 'Supplier' : 'Customer' }}</td>
            <td class="info-val">: {{ $retur->party_display_name }}</td>
            <td class="info-label">Tanggal Selesai</td>
            <td class="info-val">: {{ $retur->received_date ? $retur->received_date->format('d/m/Y') : '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">No. Referensi</td>
            <td class="info-val">: {{ $retur->reference_display }}</td>
            <td class="info-label">Status</td>
            <td class="info-val">: {{ $retur->status === 'received' ? 'SELESAI (RECEIVED)' : strtoupper($retur->status) }}</td>
        </tr>
        <tr>
            <td class="info-label">PIC Gudang</td>
            <td class="info-val">: {{ $retur->pic_display_name }}</td>
            <td class="info-label">Sinkron Stok</td>
            <td class="info-val">: {{ $retur->stock_synced ? 'Ya (Tercatat di Kartu Stok)' : 'Belum / Tidak Ada Mutasi' }}</td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 5%;">No</th>
                <th style="width: 31%;">Nama Barang / SKU</th>
                <th class="text-center" style="width: 10%;">Qty</th>
                <th class="text-center" style="width: 13%;">Kondisi</th>
                <th class="text-center" style="width: 10%;">Rak</th>
                <th class="text-right" style="width: 13%;">Harga Unit</th>
                <th class="text-right" style="width: 18%;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($retur->items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <div class="fw-bold">{{ $item->product_name }}</div>
                        @if($item->product_code)
                            <div style="font-size: 9px; color: #4b5563;">SKU: {{ $item->product_code }}</div>
                        @endif
                        @if($item->reason)
                            <div style="font-size: 9px; color: #374151;">Alasan: {{ $item->reason }}</div>
                        @endif
                    </td>
                    <td class="text-center fw-bold">{{ $item->qty }} {{ $item->unit }}</td>
                    <td class="text-center">
                        <span class="badge">{{ $item->condition === 'damaged' ? 'Rusak / Reject' : 'Baik' }}</span>
                    </td>
                    <td class="text-center">{{ $item->rack_id ?: '-' }}</td>
                    <td class="text-right">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                    <td class="text-right fw-bold">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center" style="padding: 14px; color: #6b7280;">Tidak ada rincian item barang.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6" class="text-right">TOTAL NOMINAL RETUR</th>
                <th class="text-right">Rp {{ number_format((float) ($retur->total_amount ?? 0), 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="note-box">
        <strong>Catatan:</strong> {{ $retur->notes ?: '-' }}<br>
        <span style="color: #4b5563;">Dokumen ini merupakan bukti resmi retur barang gudang dan tidak memotong tagihan Piutang/Hutang secara otomatis.</span>
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Disiapkan Oleh,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $retur->pic_display_name !== '-' ? $retur->pic_display_name : 'Admin / PIC' }}</div>
            </td>
            <td>
                <div>Mengetahui (Gudang),</div>
                <div class="sign-space"></div>
                <div class="sign-line">Kepala Gudang</div>
            </td>
            <td>
                <div>{{ $retur->is_purchase ? 'Penerima (Supplier),' : 'Pengirim (Customer),' }}</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $retur->party_display_name }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
