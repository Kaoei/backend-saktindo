<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 4px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6.8px; line-height: 1.12; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .doc { border: 1px solid #111827; padding: 4px; }
        .header { border-bottom: 1.5px solid #111827; padding-bottom: 3px; margin-bottom: 3px; }
        .brand { font-size: 6.8px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; color: #374151; }
        h1 { font-size: 12px; margin: 0; letter-spacing: .4px; color: #111827; }
        .doc-number { text-align: right; font-size: 6.8px; }
        .doc-number strong { display: block; font-size: 8.4px; color: #111827; }
        .pill { display: inline-block; border: 1px solid #111827; padding: 1px 3px; font-size: 6px; text-transform: uppercase; }
        .section-title { margin: 4px 0 2px; font-size: 6.5px; font-weight: 700; color: #4b5563; text-transform: uppercase; }
        .meta td { border: 0; padding: .8px 0; vertical-align: top; }
        .meta .label { width: 31px; color: #6b7280; }
        .customer { border: 1px solid #000000; background: #ffffff; padding: 3px; margin-top: 3px; }
        .customer-name { font-size: 7.8px; font-weight: 700; color: #000000; }
        .items { margin-top: 4px; border: 1px solid #000000; }
        .items th { background: #ffffff; color: #000000; border-bottom: 1.5px solid #000000; padding: 2.5px 2px; font-size: 6.5px; font-weight: 700; text-transform: uppercase; }
        .items td { border-top: 1px solid #9ca3af; padding: 2.5px 2px; vertical-align: top; }
        .items tbody tr:nth-child(even) td { background: #ffffff; }
        .product-name { font-weight: 700; color: #000000; }
        .right { text-align: right; }
        .center { text-align: center; }
        .muted { color: #374151; }
        .note { border-left: 2px solid #000000; background: #ffffff; padding: 2px 3px; margin-top: 4px; }
        .summary { margin-top: 3px; }
        .summary td { border: 0; padding: .5px 0; }
        .signatures { margin-top: 5px; table-layout: fixed; }
        .signatures td { border: 0; text-align: center; padding: 0 1px; }
        .sign-box { height: 19px; border: 1px solid #d1d5db; border-bottom: 1px solid #111827; margin: 2px 0 1px; }
    </style>
</head>
<body>
    <?php
        $invoice = $deliveryNote->invoice;
        $customer = $invoice?->salesOrders?->first() ?? ($order ?? null);
        $noteItems = $deliveryNote->items;
        $hasNoteItems = $noteItems && $noteItems->isNotEmpty();
        $fallbackItems = ($order?->items ?? null) ?: ($invoice?->salesOrders?->flatMap->items ?? collect());
        $totalQty = $hasNoteItems ? $noteItems->sum(fn ($item) => (float) $item->qty_sent) : $fallbackItems->sum(fn ($item) => (float) $item->quantity);
        $itemsCount = $hasNoteItems ? $noteItems->count() : $fallbackItems->count();
    ?>

    <div class="doc">
        <table class="header">
            <tr>
                <td>
                    <div class="brand">Warehouse Delivery</div>
                    <h1>SURAT JALAN</h1>
                </td>
                <td class="doc-number">
                    <span class="pill">{{ ucfirst($deliveryNote->status) }}</span>
                    <strong>{{ $deliveryNote->delivery_note_number }}</strong>
                    {{ optional($deliveryNote->delivery_date)->format('d/m/Y') }}
                </td>
            </tr>
        </table>

        <table class="meta">
            <tr>
                <td class="label">Invoice</td>
                <td>: {{ $invoice?->invoice_number ?: '-' }}</td>
                <td class="label">Tanggal</td>
                <td>: {{ optional($deliveryNote->delivery_date)->format('d/m/Y') }}</td>
            </tr>
            <tr>
                <td class="label">Tipe</td>
                <td>: {{ ucfirst($invoice?->invoice_type ?: '-') }}</td>
                <td class="label">No. PO</td>
                <td>: {{ $customer?->customer_po_number ?: (($order ?? null)?->customer_po_number ?: ($invoice?->salesOrder?->customer_po_number ?: '-')) }}</td>
            </tr>
        </table>

        <div class="customer">
            <div class="muted">Dikirim kepada</div>
            <div class="customer-name">{{ $customer?->customer_name ?: '-' }}</div>
            <div class="muted">SO: {{ $invoice?->salesOrders?->pluck('id')->join(', ') ?: '-' }}</div>
        </div>

        <div class="section-title">Detail Barang</div>
        <?php
            $consolidatedDeliveryItems = collect();
            $rawDeliveryItems = $hasNoteItems ? $noteItems : $fallbackItems;
            foreach ($rawDeliveryItems as $it) {
                $pName = $hasNoteItems ? ($it->salesOrderItem?->product_name ?? '-') : ($it->product_name ?? '-');
                $pCode = $hasNoteItems ? ($it->salesOrderItem?->product_code ?? '') : ($it->product_code ?? '');
                $pUnit = $hasNoteItems ? ($it->salesOrderItem?->unit ?? 'pcs') : ($it->unit ?? 'pcs');
                $pQty = (float) ($hasNoteItems ? $it->qty_sent : $it->quantity);

                $key = trim(strtolower($pName)) . '|' . trim(strtolower($pCode)) . '|' . strtoupper(trim($pUnit));
                if ($consolidatedDeliveryItems->has($key)) {
                    $existing = $consolidatedDeliveryItems->get($key);
                    $existing['qty'] += $pQty;
                    $consolidatedDeliveryItems->put($key, $existing);
                } else {
                    $consolidatedDeliveryItems->put($key, [
                        'product_name' => $pName,
                        'product_code' => $pCode,
                        'unit' => $pUnit,
                        'qty' => $pQty,
                    ]);
                }
            }
        ?>
        <table class="items">
            <thead>
                <tr><th style="width: 10%;" class="center">No</th><th>Barang</th><th style="width: 18%;" class="right">Qty</th><th style="width: 14%;">Unit</th></tr>
            </thead>
            <tbody>
                @foreach($consolidatedDeliveryItems as $item)
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td>
                            <div class="product-name">{{ $item['product_name'] }}</div>
                            @if(!empty($item['product_code']))
                                <div class="muted">{{ $item['product_code'] }}</div>
                            @endif
                        </td>
                        <td class="right">{{ number_format((float) $item['qty'], 2, ',', '.') }}</td>
                        <td>{{ $item['unit'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="summary">
            <tr><td class="muted">Total item</td><td class="right">{{ $consolidatedDeliveryItems->count() }} baris</td></tr>
            <tr><td class="muted">Total qty</td><td class="right">{{ number_format($totalQty, 2, ',', '.') }}</td></tr>
        </table>

        @if($deliveryNote->notes)
            <div class="note"><strong>Catatan:</strong> {{ $deliveryNote->notes }}</div>
        @endif

        <table class="signatures">
            <tr><td>Hormat Kami</td><td>Checker</td><td>Penerima</td></tr>
            <tr><td><div class="sign-box"></div></td><td><div class="sign-box"></div></td><td><div class="sign-box"></div></td></tr>
            <tr><td>{{ $deliveryNote->pic_sales ?: '-' }}</td><td>{{ $deliveryNote->pic_gudang ?: '-' }}</td><td></td></tr>
        </table>
    </div>
</body>
</html>
