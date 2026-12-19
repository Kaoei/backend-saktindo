<!DOCTYPE html>
<html>
<head>
    <title>Task Checklist - {{ $warehouseTask->id }}</title>
    <style>
        @page {
            margin: 10mm;
        }
        * {
            box-sizing: border-box;
            text-shadow: none !important;
        }
        body {
            font-family: 'Tahoma', 'Arial', sans-serif;
            font-size: 12px;
            font-weight: 600;
            padding: 12px;
            color: #000;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        h2 {
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 4px 0;
            letter-spacing: 0.4px;
        }
        .text-center {
            text-align: center;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        .info-table td {
            border: none;
            padding: 4px 2px;
            font-weight: 600;
        }
        .detail-table th,
        .detail-table td {
            border: 1.5px solid #000;
            padding: 7px 8px;
            color: #000;
        }
        .detail-table th {
            font-weight: 800;
            background-color: #f2f2f2;
        }
        .signature-table td {
            border: none;
            text-align: center;
            padding-top: 44px;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <h2 class="text-center">CHECKLIST PEKERJAAN GUDANG</h2>
    <p class="text-center">Task Checklist - WMS</p>
    <hr>
    
    <table class="info-table">
        <tr>
            <td width="20%"><strong>No. Tugas</strong></td>
            <td width="30%">: {{ $warehouseTask->id }}</td>
            <td width="20%"><strong>Sales Order</strong></td>
            <td width="30%">: {{ $warehouseTask->sales_order_id }}</td>
        </tr>
        <tr>
            <td><strong>Ditugaskan Ke</strong></td>
            <td>: {{ $warehouseTask->assigned_to ?: '-' }}</td>
            <td><strong>Invoice Ref</strong></td>
            <td>: {{ $warehouseTask->invoice?->invoice_number ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Status</strong></td>
            <td>: {{ strtoupper($warehouseTask->status) }}</td>
            <td><strong>Pembuat SO</strong></td>
            <td>: {{ $warehouseTask->so_creator_name ?: '-' }}</td>
        </tr>
        <tr>
            <td><strong>Tipe Toko</strong></td>
            <td>: {{ strtoupper($warehouseTask->toko ?: 'JS') }}</td>
            <td><strong>Catatan</strong></td>
            <td>: {{ $warehouseTask->note ?: '-' }}</td>
        </tr>
    </table>

    <table class="detail-table">
        <thead>
            <tr>
                <th width="6%" class="text-center">[✓]</th>
                <th>Nama Produk</th>
                <th width="18%" class="text-center">Kode Rak</th>
                <th class="text-center" width="18%">Qty Diminta</th>
                <th class="text-center" width="18%">Selesai Qty</th>
            </tr>
        </thead>
        <tbody>
            @php
                $printItems = $warehouseTask->ordered_items;
                $availableRacksByItem = $availableRacksByItem ?? [];
            @endphp
            @if($printItems && $printItems->isNotEmpty())
                @foreach($printItems as $item)
                    @php
                        $availRacks = $availableRacksByItem[$item->id] ?? [];
                        $availText = collect($availRacks)
                            ->map(fn ($ar) => $ar['rack_id'] . ' (' . $ar['qty'] . ')')
                            ->implode(', ');
                    @endphp
                    <tr>
                        <td class="text-center">[ ]</td>
                        <td>{{ $item->product_name }}</td>
                        <td class="text-center">
                            @if(!empty($item->rack_id))
                                {{ $item->rack_id }}
                                @if($availText !== '' && count($availRacks) > 1)
                                    <div style="font-size: 9px; font-weight: 400; margin-top: 2px;">Rak: {{ $availText }}</div>
                                @endif
                            @elseif($availText !== '')
                                {{ $availText }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-center">{{ number_format((float) $item->quantity, 2, ',', '.') }} {{ $item->unit ?: 'pcs' }}</td>
                        <td class="text-center">___________</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td colspan="5" class="text-center">Tidak ada item barang dalam SO ini.</td>
                </tr>
            @endif
        </tbody>
    </table>

    <br><br>
    <table class="signature-table">
        <tr>
            <td>
                Pembuat SO
                <br><br><br>
                ( {{ $warehouseTask->so_creator_name ?: '____________________' }} )
            </td>
            <td>
                Disiapkan Oleh
                <br><br><br>
                ( {{ $warehouseTask->assigned_to ?: '____________________' }} )
            </td>
            <td>
                Dicek Oleh Supervisor
                <br><br><br>
                ( ____________________ )
            </td>
        </tr>
    </table>
</body>
</html>
