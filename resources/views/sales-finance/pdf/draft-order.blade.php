<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Order Draft {{ ($orders ?? collect([$order]))->count() === 1 ? ($orders ?? collect([$order]))->first()->id : 'Terpilih' }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #0f172a; line-height: 1.4; }
        .draft-page { page-break-after: always; }
        .draft-page:last-child { page-break-after: auto; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: top; }
        .header-right { display: table-cell; text-align: right; vertical-align: top; }
        .title { font-size: 16px; font-weight: bold; letter-spacing: 0.5px; }
        .subtitle { font-size: 10px; color: #475569; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta-table td { padding: 3px 6px; vertical-align: top; font-size: 10.5px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .items-table th, .items-table td { border: 1px solid #cbd5e1; padding: 6px 7px; font-size: 10.5px; }
        .items-table th { background: #f1f5f9; font-weight: bold; text-align: left; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totals-table { width: 42%; margin-left: auto; border-collapse: collapse; }
        .totals-table td { padding: 4px 6px; font-size: 11px; }
        .totals-table tr.grand td { font-weight: bold; border-top: 2px solid #0f172a; font-size: 12px; }
        .footer { margin-top: 20px; font-size: 9.5px; color: #64748b; border-top: 1px dashed #cbd5e1; padding-top: 6px; }
    </style>
</head>
<body>
@php
    $orderList = $orders ?? collect([$order]);
@endphp
@foreach($orderList as $draftOrder)
    <div class="draft-page">
        <div class="header">
            <div class="header-left">
                <div class="title">ORDER DRAFT (SALES ORDER)</div>
                <div class="subtitle">{{ $draftOrder->sales_type === 'js' ? 'JAYA SAKTI' : 'PT. SAKTINDO JAYA BERSAMA' }}</div>
            </div>
            <div class="header-right">
                <div style="font-size: 13px; font-weight: bold;">{{ $draftOrder->id }}</div>
                <div class="subtitle">Status: {{ strtoupper(str_replace('_', ' ', (string) $draftOrder->order_status)) }}</div>
            </div>
        </div>

        <table class="meta-table">
            <tr>
                <td style="width: 18%;"><strong>Customer</strong></td>
                <td style="width: 34%;">: {{ $draftOrder->customer_name ?? '-' }}</td>
                <td style="width: 18%;"><strong>Tanggal Order</strong></td>
                <td style="width: 30%;">: {{ $draftOrder->order_date ? $draftOrder->order_date->format('d/m/Y') : '-' }}</td>
            </tr>
            <tr>
                <td><strong>No. PO Customer</strong></td>
                <td>: {{ $draftOrder->customer_po_number ?: '-' }}</td>
                <td><strong>Tipe Sales</strong></td>
                <td>: {{ strtoupper(str_replace('_', ' ', (string) $draftOrder->sales_type)) }}</td>
            </tr>
            @if(!empty($draftOrder->faktur_number))
            <tr>
                <td><strong>No. Faktur Pajak</strong></td>
                <td colspan="3">: {{ $draftOrder->faktur_number }}</td>
            </tr>
            @endif
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 6%;">No</th>
                    <th style="width: 38%;">Nama Barang</th>
                    <th style="width: 12%;">Rak</th>
                    <th class="text-right" style="width: 12%;">Qty</th>
                    <th class="text-right" style="width: 15%;">Harga</th>
                    <th class="text-right" style="width: 17%;">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($draftOrder->items as $idx => $item)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $item->product_name }}</strong>
                            @if($item->product_code)
                                <div style="font-size: 9px; color: #64748b;">SKU: {{ $item->product_code }}</div>
                            @endif
                        </td>
                        <td>{{ $item->rack_id ?: 'Auto' }}</td>
                        <td class="text-right">{{ number_format((float) $item->quantity, 2, ',', '.') }} {{ $item->unit }}</td>
                        <td class="text-right">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                        <td class="text-right">Rp {{ number_format((float) $item->line_total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals-table">
            <tr>
                <td>Subtotal</td>
                <td class="text-right">Rp {{ number_format((float) $draftOrder->subtotal, 0, ',', '.') }}</td>
            </tr>
            @if((float) $draftOrder->tax_amount > 0)
            <tr>
                <td>PPN (11%)</td>
                <td class="text-right">Rp {{ number_format((float) $draftOrder->tax_amount, 0, ',', '.') }}</td>
            </tr>
            @endif
            <tr class="grand">
                <td>Grand Total</td>
                <td class="text-right">Rp {{ number_format((float) $draftOrder->grand_total, 0, ',', '.') }}</td>
            </tr>
        </table>

        @if(!empty($draftOrder->notes))
            <div style="margin-top: 10px; font-size: 10px;">
                <strong>Catatan:</strong> {{ $draftOrder->notes }}
            </div>
        @endif

        <div class="footer">
            Dicetak oleh {{ $printedBy }} pada {{ $printedAt->format('d/m/Y H:i') }} WIB
        </div>
    </div>
@endforeach
</body>
</html>
