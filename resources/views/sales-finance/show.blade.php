@extends('layouts.dashboard', [
    'title' => 'Detail Sales',
    'pageTitle' => 'Detail Sales',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('sales-finance.index').'">Sales & Finance</a></li><li class="breadcrumb-item">'.$order->id.'</li>',
])

@push('styles')
<style>
/* Responsive layout fixes for mobile & tablet */
@media (max-width: 991.98px) {
    .card-header {
        flex-direction: column !important;
        align-items: flex-start !important;
        gap: 0.75rem !important;
    }
    .card-header > div:last-child {
        width: 100% !important;
    }
    .card-header .btn {
        flex: 1 1 auto;
        text-align: center;
        justify-content: center;
    }
}

@media (max-width: 575.98px) {
    .card-header .btn {
        width: 100% !important;
        display: flex !important;
        align-items: center;
        justify-content: center;
    }
}

.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

@media print {
    /* Hide dashboard layout and modals so browser print never prints the web page interface */
    .pc-sidebar, .pc-header, .pc-footer, .breadcrumb, .breadcrumb-item, 
    .modal-backdrop, .modal, .card, .btn, .alert, nav, header, aside, .row {
        display: none !important;
    }
    body::before {
        content: "Gunakan tombol 'Cetak Faktur (LX-310)' untuk mencetak faktur dalam format Continuous Form Epson LX-310.";
        display: block !important;
        font-size: 14pt;
        text-align: center;
        padding: 40px;
        color: #000;
    }
}
</style>
@endpush

@section('content')
@php
    $fmtRp = static function ($value): string {
        $num = round((float) $value, 2);
        $decimals = abs($num - round($num)) > 0.0001 ? 2 : 0;
        return 'Rp ' . number_format($num, $decimals, ',', '.');
    };
@endphp
@php
    $invoice = $order->invoice
        ?? \App\Models\Invoice::where('sales_order_id', $order->id)->latest('id')->first()
        ?? $order->invoices?->first();

    $deliveryNotes = $invoice?->deliveryNotes ?? collect();

    $invoiceItems = $invoice
        ? $invoice->salesOrder?->items ?? collect()
        : $order->items;

    $warehouseTask = $invoice?->warehouseTask;

    $warehouseTaskReference =
        $warehouseTask?->id
        ?? $order->warehouse_task_reference
        ?? '-';
@endphp

@if (session('status'))
    <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
        {{ session('status') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="row mt-3">
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="mb-0">{{ $order->id }}</h5>
                    <small class="text-muted">{{ $order->customer_name }} - PI/PO {{ $order->customer_po_number }}</small>
                </div>
                @php
                    $isInvoicedOrCompleted = in_array($order->order_status, ['invoiced', 'completed'], true) || !empty($order->invoice_id);
                    $isSuperAdmin = (bool) auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN);
                    $canEditSo = $isInvoicedOrCompleted
                        ? $isSuperAdmin
                        : (bool) auth()->user()?->hasPermission('sales_finance.edit');
                    $canCancelSo = $order->order_status !== 'cancelled' && (
                        $isInvoicedOrCompleted
                            ? $isSuperAdmin
                            : (bool) auth()->user()?->hasPermission('sales_finance.delete')
                    );
                @endphp
                <div class="d-flex flex-wrap gap-2">
                    @if($order->order_status !== 'cancelled')
                        <a href="{{ route('returs.create', ['type' => 'sales', 'sales_order_id' => $order->id]) }}" class="btn btn-outline-warning btn-sm">
                            <i class="feather icon-rotate-ccw me-1"></i> Buat Retur
                        </a>
                    @endif
                    @if($canEditSo)
                        <a href="{{ route('sales-finance.edit', $order) }}" class="btn btn-outline-primary btn-sm">
                            <i class="feather icon-edit me-1"></i> Edit SO
                        </a>
                    @endif
                    @if($canCancelSo)
                        <form method="POST" action="{{ route('sales-finance.destroy', $order) }}" onsubmit="return confirm('Cancel Sales Order ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">Cancel SO</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="card-body">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3"><div class="text-muted small">Status Order</div><span class="badge bg-light-primary">{{ str_replace('_', ' ', ucfirst($order->order_status)) }}</span></div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Status Stok</div>
                        <span class="badge {{ $order->stock_status === 'available' ? 'bg-light-success text-success' : 'bg-light-warning text-dark' }}">{{ ucfirst($order->stock_status) }}</span>
                        @if($order->sales_type === 'nearby_store')
                            <div class="mt-1"><span class="badge bg-info text-white" title="Pemenuhan pesanan dari toko/cabang fisik terdekat"><i class="feather icon-map-pin me-1"></i>Nearby Store</span></div>
                        @endif
                    </div>
                    <div class="col-6 col-md-3"><div class="text-muted small">Tanggal Order</div>{{ optional($order->order_date)->format('d M Y') }}</div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Task Gudang</div>
                        {{ $warehouseTaskReference }}
                        @if($warehouseTask)
                            <div><span class="badge bg-light-secondary">{{ ucfirst($warehouseTask->status) }}</span></div>
                        @endif
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Terkirim</th>
                                <th class="text-end">Sisa</th>
                                <th class="text-end">Stok</th>
                                <th>Status</th>
                                <th class="text-end">Harga Unit</th>
                                <th class="text-center">Diskon (D1+D2+D3+D4)</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $item)
                                @php
                                    $discParts = array_filter([
                                        $item->discount_1 ? floatval($item->discount_1).'%' : null,
                                        $item->discount_2 ? floatval($item->discount_2).'%' : null,
                                        $item->discount_3 ? floatval($item->discount_3).'%' : null,
                                        $item->discount_4 ? floatval($item->discount_4).'%' : null,
                                    ]);
                                    $discText = !empty($discParts) ? implode(' + ', $discParts) : '-';
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $item->product_name }}</div>
                                        <div class="small text-muted">
                                            SKU: <code>{{ $item->product_code ?: '-' }}</code>
                                            @if($item->rack_id)
                                                <span class="badge bg-light-primary text-primary ms-1 border" title="Rak Dipilih pada SO">
                                                    <i class="feather icon-box me-1"></i>Rak Dipilih: {{ $item->rack_id }}
                                                </span>
                                            @endif
                                            @php
                                                $gpLocs = \App\Models\GudangProduct::with('rack')
                                                    ->where('supplier_product_id', $item->product_code)
                                                    ->where('qty', '>', 0)
                                                    ->get()
                                                    ->map(function ($gp) {
                                                        $rakKode = trim((string) ($gp->rack->rak_kode ?? $gp->rack_id ?? ''));
                                                        if ($rakKode === '' || $rakKode === '-') {
                                                            return null;
                                                        }
                                                        $gudang = strtoupper(trim((string) ($gp->gudang_type ?: 'GUDANG')));
                                                        return "{$gudang}: {$rakKode}";
                                                    })
                                                    ->filter()
                                                    ->unique()
                                                    ->values();
                                            @endphp
                                            @if($gpLocs->count() > 0)
                                                <span class="badge bg-light-info text-info ms-1" title="Lokasi Stok Tersedia di Gudang">
                                                    <i class="feather icon-map-pin me-1"></i>Stok di {{ $gpLocs->implode(', ') }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-end">{{ number_format((float) $item->quantity, 2, ',', '.') }} {{ $item->unit }}</td>
                                    <td class="text-end">{{ number_format((float) $item->delivered_qty, 2, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format(max(0, (float) $item->quantity - (float) $item->delivered_qty), 2, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item->available_stock, 2, ',', '.') }}</td>
                                    <td><span class="badge {{ $item->stock_status === 'pending' ? 'bg-light-warning' : ($item->stock_status === 'available' ? 'bg-light-success' : 'bg-light-secondary') }}">{{ ucfirst($item->stock_status) }}</span></td>
                                    <td class="text-end">{{ $fmtRp($item->unit_price) }}</td>
                                    <td class="text-center"><span class="badge bg-light-primary text-primary">{{ $discText }}</span></td>
                                    <td class="text-end">{{ $fmtRp($item->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th colspan="8" class="text-end">Subtotal</th><th class="text-end">{{ $fmtRp($order->subtotal) }}</th></tr>
                            @if((float)($order->discount_amount ?? 0) > 0)
                                <tr><th colspan="8" class="text-end text-danger">Diskon Tambahan</th><th class="text-end text-danger">- {{ $fmtRp($order->discount_amount) }}</th></tr>
                            @endif
                            <tr><th colspan="8" class="text-end">Pajak (PPN)@if($order->is_tax_inclusive) <span class="badge bg-light text-primary border ms-1 fw-normal">Include PPN 11%</span>@endif</th><th class="text-end">{{ $fmtRp($order->tax_amount) }}</th></tr>
                            <tr><th colspan="8" class="text-end fw-bold fs-6">Grand Total</th><th class="text-end fw-bold text-primary fs-6">{{ $fmtRp($order->grand_total) }}</th></tr>
                            @if((float)($order->dp_amount ?? 0) > 0 || (float)($order->dp_paid ?? 0) > 0)
                                @php $dpVal = (float)($order->dp_amount ?: $order->dp_paid); @endphp
                                <tr><th colspan="8" class="text-end text-muted">Uang Muka (DP)</th><th class="text-end text-muted">{{ $fmtRp($dpVal) }}</th></tr>
                                <tr><th colspan="8" class="text-end text-danger fw-bold">Sisa Tagihan</th><th class="text-end text-danger fw-bold">{{ $fmtRp(max(0, (float)$order->grand_total - $dpVal)) }}</th></tr>
                            @endif
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        @if($order->is_pre_order || $order->order_status === 'pending_stock')
            <div class="card border-primary mb-3">
                <div class="card-header bg-light-primary d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center">
                        <i class="feather icon-clock text-primary fs-4 me-2"></i>
                        <div>
                            <h6 class="mb-0 fw-bold text-primary">Informasi Pre-Order (Indent)</h6>
                            <small class="text-muted">Pesanan ini dalam status indent / pre-order pengadaan barang.</small>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if($order->proformaInvoice)
                            <a href="{{ route('sales-finance.proforma.print', $order) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                <i class="feather icon-printer me-1"></i> Cetak Proforma (PI)
                            </a>
                        @else
                            <form method="POST" action="{{ route('sales-finance.proforma.generate', $order) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="feather icon-file-text me-1"></i> Buat Proforma Invoice
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-2 align-items-center">
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Estimasi Tiba (ETA)</div>
                            <div class="fw-bold fs-6 {{ $order->pre_order_eta ? 'text-primary' : 'text-muted' }}">
                                {{ $order->pre_order_eta ? optional($order->pre_order_eta)->format('d M Y') : '-' }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Target DP</div>
                            <div class="fw-bold text-dark fs-6">
                                Rp {{ number_format((float) ($order->dp_amount > 0 ? $order->dp_amount : $order->grand_total), 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">DP Terbayar</div>
                            <div class="fw-bold text-success fs-6">
                                Rp {{ number_format((float) $order->dp_paid, 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Status DP</div>
                            <div>
                                @if($order->dp_status === 'paid')
                                    <span class="badge bg-success">Lunas</span>
                                @elseif($order->dp_status === 'partial')
                                    <span class="badge bg-info">Sebagian</span>
                                @else
                                    <span class="badge bg-warning text-dark">Belum Bayar DP</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($order->pre_order_notes)
                        <div class="mt-3 p-2 bg-light rounded small text-muted">
                            <strong>Catatan Pre-Order:</strong> {{ $order->pre_order_notes }}
                        </div>
                    @endif

                    <!-- Form Catat Pembayaran DP -->
                    @if($order->dp_status !== 'paid')
                        <hr class="my-3">
                        <form method="POST" action="{{ route('sales-finance.dp-payment.store', $order) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Nominal Bayar DP (Rp)</label>
                                @php
                                    $remainingDp = max(0, ((float)($order->dp_amount > 0 ? $order->dp_amount : $order->grand_total)) - (float)$order->dp_paid);
                                @endphp
                                <input type="number" step="0.01" min="1" name="dp_paid_amount" class="form-control form-control-sm" value="{{ $remainingDp }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Tanggal Bayar</label>
                                <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Catatan / Bukti Bayar</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Transfer BCA">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-success btn-sm w-100">
                                    <i class="feather icon-check me-1"></i> Simpan DP
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        @if($invoice)
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <h5 class="mb-0">Invoice Management</h5>
                            @if($invoice->is_revised)
                                <span class="badge bg-warning text-dark" title="Diubah {{ $invoice->revised_at ? $invoice->revised_at->format('d/m/Y H:i') : '' }} oleh {{ $invoice->revised_by ?? 'Admin' }}">
                                    Sudah Diubah{{ ($invoice->revision_count ?? 0) > 1 ? ' (' . $invoice->revision_count . 'x)' : '' }}
                                </span>
                            @endif
                        </div>
                        <small class="text-muted">{{ $invoice->invoice_number }} - {{ ucfirst($invoice->invoice_type) }}
                            @if($invoice->tax_type === 'sjb_pajak' && $invoice->faktur_number)
                                - Faktur {{ $invoice->faktur_number }}
                                @if($invoice->faktur_checked)
                                    <span class="badge bg-success ms-1">✓ Dicek</span>
                                @endif
                            @endif
                        </small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="{{ route('finance.showPiutang', $invoice) }}" class="btn btn-outline-success btn-sm fw-semibold" title="Buka halaman Pelunasan &amp; Cetak di Finance">
                            <i class="feather icon-credit-card me-1"></i> Pelunasan Finance
                        </a>
                        @if(auth()->user()?->hasPermission('sales_finance.edit'))
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#createDeliveryNoteModal" data-toggle="modal" data-target="#createDeliveryNoteModal" title="Buat Surat Jalan Pengiriman">
                                <i class="feather icon-truck me-1"></i> Buat Surat Jalan
                            </button>
                        @endif
                        @if($deliveryNotes->isNotEmpty())
                            <a href="{{ route('sales-finance.delivery-notes.print', $deliveryNotes->first()) }}" class="btn btn-outline-dark btn-sm fw-semibold shadow-sm" target="_blank" title="Cetak Surat Jalan">
                                <i class="feather icon-printer me-1"></i> Cetak Surat Jalan
                            </a>
                        @endif
                        @if($invoice->status !== 'paid' && $invoice->outstanding_amount > 0)
                            <button type="button" class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#sendInvoiceEmailModal" data-toggle="modal" data-target="#sendInvoiceEmailModal">
                                <i class="feather icon-mail me-1"></i> Kirim Tagihan Email
                            </button>
                        @endif
                        @if(auth()->user()?->hasPermission('sales_finance.edit'))
                            <button type="button" class="btn btn-warning btn-sm text-dark fw-semibold" data-bs-toggle="modal" data-bs-target="#transferTransactionModal" data-toggle="modal" data-target="#transferTransactionModal" title="Pindahkan transaksi antara JS dan SJB">
                                <i class="feather icon-repeat me-1"></i> Pindahkan Transaksi (JS ⇄ SJB)
                            </button>
                        @endif
                        <a href="{{ route('sales-finance.invoices.pdf', $invoice) }}?action=print_html" class="btn btn-success btn-sm shadow-sm fw-semibold" target="_blank" title="Langsung cetak bentuk faktur ke printer Epson LX-310 / Dot Matrix">
                            <i class="feather icon-printer me-1"></i> Cetak Faktur (LX-310)
                        </a>
                        <a href="{{ route('sales-finance.invoices.pdf', $invoice) }}?action=stream" class="btn btn-primary btn-sm shadow-sm" target="_blank" title="Preview faktur PDF dengan ukuran continuous form">
                            <i class="feather icon-eye me-1"></i> Preview PDF
                        </a>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#editFakturModal" data-toggle="modal" data-target="#editFakturModal" title="Ubah keterangan, nama barang, harga, diskon, atau tanda tangan sebelum dicetak">
                            <i class="feather icon-sliders me-1"></i> Sesuaikan Faktur
                        </button>
                    </div>
                </div>

                {{-- Faktur Checklist Bar (Khusus SJB Pajak) --}}
                @if($invoice->tax_type === 'sjb_pajak' && $invoice->faktur_number)
                <div class="px-3 py-2 border-bottom {{ $invoice->faktur_checked ? 'bg-success-subtle' : 'bg-warning-subtle' }}">
                    @if($invoice->faktur_checked)
                        <div class="d-flex align-items-center gap-2 text-success">
                            <i class="feather icon-check-circle"></i>
                            <small class="fw-semibold">Faktur sudah dicek pada {{ optional($invoice->faktur_checked_at)->format('d M Y H:i') }}</small>
                        </div>
                    @else
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <small class="text-warning-emphasis fw-semibold"><i class="feather icon-alert-circle me-1"></i>Faktur belum dicek</small>
                            <form method="POST" action="{{ route('invoices.check-faktur', $invoice) }}" class="d-inline">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Tandai faktur ini sudah dicek? Tindakan ini tidak dapat dibatalkan.')">
                                    <i class="feather icon-check me-1"></i>Tandai Sudah Dicek
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
                @endif
                <div class="card-body">
                    {{-- Alert Status Revisi Invoice --}}
                    @if($invoice->is_revised)
                        <div class="alert alert-light border border-warning py-2 px-3 mb-3 d-flex align-items-start gap-2">
                            <i class="feather icon-edit-3 fs-5 text-warning mt-1 shrink-0"></i>
                            <div class="small">
                                <strong>Invoice Pernah Diubah{{ ($invoice->revision_count ?? 0) > 1 ? ' (' . $invoice->revision_count . 'x)' : '' }}:</strong>
                                Terakhir diperbarui pada <strong>{{ optional($invoice->revised_at)->format('d M Y H:i') ?: '-' }}</strong>
                                oleh <em>{{ $invoice->revised_by ?: 'Admin' }}</em>.
                                @if(!empty($invoice->revision_note))
                                    <div class="text-muted mt-1">{{ $invoice->revision_note }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    {{-- Alert Pemindahan Transaksi (JS ⇄ SJB) --}}
                    @if(!empty($invoice->transferred_from_display))
                        <div class="alert alert-warning border border-warning-subtle shadow-sm py-2 px-3 mb-3 d-flex align-items-center gap-2">
                            <i class="feather icon-repeat fs-4 text-warning"></i>
                            <div class="small">
                                <strong>Transaksi Hasil Pemindahan:</strong> Faktur ini diterbitkan dari pemindahan
                                <strong>Invoice {{ $invoice->transferred_from_display }}</strong>
                                ({{ strtoupper(str_replace('_', ' ', $invoice->transferredFromInvoice?->tax_type ?? 'JS')) }})
                                pada <strong>{{ optional($invoice->transferred_at)->format('d M Y H:i:s') }}</strong> oleh <em>{{ $invoice->transferred_by ?: 'User' }}</em>.
                                @if(!empty($invoice->transfer_reason))
                                    <div class="text-dark mt-1"><strong>Alasan:</strong> {{ $invoice->transfer_reason }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if(!empty($invoice->transferred_to_invoice_number))
                        <div class="alert alert-secondary border shadow-sm py-2 px-3 mb-3 d-flex align-items-center gap-2">
                            <i class="feather icon-arrow-right-circle fs-4 text-secondary"></i>
                            <div class="small">
                                <strong>Invoice Ini Telah Dipindahkan:</strong> Seluruh transaksi pada invoice ini telah dialihkan ke
                                <strong>Invoice {{ $invoice->transferred_to_invoice_number }}</strong>
                                pada <strong>{{ optional($invoice->transferred_at)->format('d M Y H:i:s') }}</strong> oleh <em>{{ $invoice->transferred_by ?: 'User' }}</em>.
                                @if(!empty($invoice->transfer_reason))
                                    <div class="text-dark mt-1"><strong>Alasan:</strong> {{ $invoice->transfer_reason }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="row g-2 mb-3">
                        <div class="col-6 col-sm-4 col-md-2">
                            <div class="text-muted small">Status</div>
                            <span class="badge bg-light-info">{{ ucfirst($invoice->status) }}</span>
                            <div class="mt-1">
                                <span class="badge {{ str_starts_with($invoice->tax_type, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}">
                                    {{ strtoupper(str_replace('_', ' ', $invoice->tax_type)) }}
                                </span>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-md-2"><div class="text-muted small">Tanggal</div>{{ optional($invoice->invoice_date)->format('d M Y') }}</div>
                        <div class="col-6 col-sm-4 col-md-2"><div class="text-muted small">Terbayar</div>{{ $fmtRp($invoice->paid_amount) }}</div>
                        <div class="col-6 col-sm-4 col-md-2"><div class="text-muted small">Outstanding</div>{{ $fmtRp($invoice->outstanding_amount) }}</div>
                        @if($invoice->tax_type === 'sjb_pajak')
                        <div class="col-12 col-sm-8 col-md-4">
                            <div class="text-muted small">No. Faktur Pajak</div>
                            <div class="d-flex align-items-center gap-2">
                                <strong class="text-dark">{{ $invoice->faktur_number ?: '-' }}</strong>
                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#editFakturPajakModal" data-toggle="modal" data-target="#editFakturPajakModal" title="Ubah / Revisi No Faktur Pajak">
                                    <i class="feather icon-edit-2"></i> Revisi
                                </button>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- Riwayat Pemindahan Transaksi (Audit Trail) --}}
                    @if(!empty($transferHistories) && $transferHistories->isNotEmpty())
                        <div class="alert alert-light border py-2 px-3 mb-3 small">
                            <div class="fw-bold text-warning-emphasis mb-1 d-flex align-items-center gap-1">
                                <i class="feather icon-repeat"></i> Riwayat Pemindahan Transaksi (JS ⇄ SJB)
                            </div>
                            <ul class="mb-0 ps-3">
                                @foreach($transferHistories as $tHist)
                                    @php $tProp = $tHist->properties ?? []; @endphp
                                    <li class="mb-1">
                                        <strong>{{ optional($tHist->created_at)->format('d M Y H:i:s') }}</strong> oleh <em>{{ $tProp['user'] ?? 'User' }}</em>:
                                        {{ $tProp['action_label'] ?? 'Pemindahan transaksi' }}
                                        @if(!empty($tProp['from_invoice_number']) && !empty($tProp['to_invoice_number']))
                                            dari Invoice <code class="text-muted">{{ $tProp['from_invoice_number'] }}</code> ({{ strtoupper(str_replace('_', ' ', $tProp['from_tax_type'] ?? '')) }})
                                            ke Invoice <code class="text-success">{{ $tProp['to_invoice_number'] }}</code> ({{ strtoupper(str_replace('_', ' ', $tProp['to_tax_type'] ?? '')) }})
                                        @elseif(!empty($tProp['from_sales_type']) && !empty($tProp['to_sales_type']))
                                            dari tipe <code class="text-muted">{{ strtoupper($tProp['from_sales_type']) }}</code>
                                            menjadi <code class="text-success">{{ strtoupper($tProp['to_sales_type']) }}</code>
                                        @endif
                                        @if(!empty($tProp['reason'])) &bull; <em>Alasan: {{ $tProp['reason'] }}</em> @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(!empty($fakturHistories) && $fakturHistories->isNotEmpty())
                        <div class="alert alert-light border py-2 px-3 mb-3 small">
                            <div class="fw-bold text-primary mb-1 d-flex align-items-center gap-1">
                                <i class="feather icon-clock"></i> Riwayat Perubahan Faktur Pajak (Audit Trail)
                            </div>
                            <ul class="mb-0 ps-3">
                                @foreach($fakturHistories as $fHist)
                                    @php $prop = $fHist->properties ?? []; @endphp
                                    <li>
                                        <strong>{{ optional($fHist->created_at)->format('d M Y H:i:s') }}</strong> oleh <em>{{ $prop['user'] ?? 'User' }}</em>:
                                        Nomor diubah dari <code class="text-muted">{{ $prop['old_faktur_number'] ?? '-' }}</code> menjadi <code class="text-success">{{ $prop['new_faktur_number'] ?? '-' }}</code>
                                        @if(!empty($prop['revision_reason'])) &bull; Alasan: {{ $prop['revision_reason'] }} @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @php $isSuperAdminPayment = auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN) ?? false; @endphp
                    <h6>Riwayat Pembayaran</h6>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Tanggal</th>
                                    <th>Metode</th>
                                    <th>Detail Pembayaran / Giro</th>
                                    <th>Rekening</th>
                                    <th class="text-end">Nominal</th>
                                    @if($isSuperAdminPayment)
                                        <th class="text-center">Aksi</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($invoice->payments as $payment)
                                    <tr>
                                        <td>{{ $payment->payment_number }}</td>
                                        <td>{{ optional($payment->payment_date)->format('d M Y') }}</td>
                                        <td><span class="badge bg-light-primary text-primary">{{ str_replace('_', ' ', strtoupper($payment->method)) }}</span></td>
                                        <td>
                                            @if($payment->method === 'giro')
                                                <div><strong>Bank:</strong> {{ $payment->bank_name ?? '-' }}</div>
                                                <div><small class="text-muted">No. Giro:</small> {{ $payment->giro_number ?? $payment->reference_number ?? '-' }}</div>
                                                <div><small class="text-muted">Jatuh Tempo:</small> {{ $payment->giro_due_date ? optional($payment->giro_due_date)->format('d M Y') : '-' }}</div>
                                                <div class="mt-1">
                                                    @if($payment->giro_status === 'cleared')
                                                        <span class="badge bg-success">Cair</span>
                                                    @elseif($payment->giro_status === 'rejected')
                                                        <span class="badge bg-danger">Ditolak</span>
                                                    @else
                                                        <span class="badge bg-warning text-dark">Pending</span>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="text-muted">{{ $payment->reference_number ?: '-' }}</span>
                                            @endif
                                        </td>
                                        <td>{{ strtoupper($payment->receiving_account) }}</td>
                                        <td class="text-end fw-bold text-success">
                                            Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                            @if($payment->change_amount !== null && (float) $payment->change_amount > 0)
                                                <div class="text-muted fw-normal" style="font-size: 11px;">
                                                    Tunai: Rp {{ number_format((float) $payment->cash_received, 0, ',', '.') }} &bull; Kembalian: Rp {{ number_format((float) $payment->change_amount, 0, ',', '.') }}
                                                </div>
                                            @endif
                                        </td>
                                        @if($isSuperAdminPayment)
                                            <td class="text-center text-nowrap">
                                                <form action="{{ route('finance.ar.payments.destroy', [$invoice->id, $payment->id]) }}"
                                                      method="POST"
                                                      class="d-inline"
                                                      onsubmit="if (!confirm('Hapus pelunasan {{ $payment->payment_number }} (Rp {{ number_format((float) $payment->amount, 0, ',', '.') }})? Sisa piutang invoice akan dihitung ulang.')) { return false; } this.querySelector('button[type=submit]').disabled = true;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger"
                                                            title="Hapus Pelunasan (Khusus Super Admin)"
                                                            aria-label="Hapus Pelunasan {{ $payment->payment_number }}">
                                                        <i class="feather icon-trash-2"></i> Hapus
                                                    </button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ $isSuperAdminPayment ? 7 : 6 }}" class="text-center text-muted">Belum ada pembayaran.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="feather icon-truck me-1 text-primary"></i> Surat Jalan Pengiriman</h6>
                            <span class="badge bg-light-primary text-primary">{{ $deliveryNotes->count() }} Surat Jalan</span>
                        </div>
                        @if(auth()->user()?->hasPermission('sales_finance.edit'))
                            <button type="button" class="btn btn-primary btn-sm shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#createDeliveryNoteModal" data-toggle="modal" data-target="#createDeliveryNoteModal">
                                <i class="feather icon-plus me-1"></i> Buat Surat Jalan Baru
                            </button>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle">
                            <thead class="table-light small">
                                <tr>
                                    <th>No. Surat Jalan</th>
                                    <th>Tanggal Kirim</th>
                                    <th>Status</th>
                                    <th>Pencetakan</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($deliveryNotes as $note)
                                    <tr>
                                        <td class="fw-bold">{{ $note->delivery_note_number }}</td>
                                        <td>{{ optional($note->delivery_date)->format('d M Y') }}</td>
                                        <td><span class="badge bg-light-primary">{{ ucfirst($note->status) }}</span></td>
                                        <td><span class="badge bg-secondary">{{ $note->print_count }}x dicetak</span></td>
                                        <td class="text-end">
                                            <a href="{{ route('sales-finance.delivery-notes.print', $note) }}" class="btn btn-sm btn-outline-primary" target="_blank" title="Cetak Surat Jalan ini">
                                                <i class="feather icon-printer me-1"></i> Cetak
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">
                                            <div class="mb-2"><i class="feather icon-truck fs-3 text-muted"></i></div>
                                            <div class="fw-semibold">Belum ada Surat Jalan untuk invoice ini.</div>
                                            <div class="small text-muted mb-3">Surat jalan dapat diterbitkan untuk pengiriman barang kepada customer.</div>
                                            @if(auth()->user()?->hasPermission('sales_finance.edit'))
                                                <button type="button" class="btn btn-primary btn-sm shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#createDeliveryNoteModal" data-toggle="modal" data-target="#createDeliveryNoteModal">
                                                    <i class="feather icon-plus me-1"></i> Buat Surat Jalan Sekarang
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="col-12 col-lg-4 mt-4 mt-lg-0">
        @if(auth()->user()?->hasPermission('sales_finance.edit') && !in_array($order->order_status, ['invoiced', 'partial_delivery', 'delivered', 'completed']) && !$invoice)
            <div class="card shadow-sm border mb-3">
                <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                    <h5 class="mb-0 text-primary fs-6"><i class="feather icon-package me-1"></i> Pengecekan Stok</h5>
                    <span class="badge {{ $order->stock_status === 'available' ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $order->stock_status === 'available' ? 'Stok Ready' : 'Pending' }}
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-end">Order</th>
                                    <th class="text-end">Stok Gudang</th>
                                    <th class="text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->items as $item)
                                    @php $isItemOk = (float) $item->available_stock >= (float) $item->quantity; @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold small">{{ $item->product_name }}</div>
                                            <small class="text-muted">{{ $item->product_code }}</small>
                                        </td>
                                        <td class="text-end small">{{ number_format((float) $item->quantity, 2, ',', '.') }}</td>
                                        <td class="text-end small {{ $isItemOk ? 'text-success fw-bold' : 'text-danger fw-bold' }}">
                                            {{ number_format((float) $item->available_stock, 2, ',', '.') }}
                                        </td>
                                        <td class="text-center">
                                            @if($isItemOk)
                                                <span class="badge bg-light-success text-success"><i class="feather icon-check"></i> Ready</span>
                                            @else
                                                <span class="badge bg-light-danger text-danger"><i class="feather icon-alert-circle"></i> Kurang</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <form method="POST" action="{{ route('sales-finance.stock-check', $order) }}" class="mb-2">
                        @csrf
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="feather icon-refresh-cw me-1"></i> Cek Stok dari Gudang
                        </button>
                    </form>

                    <form method="POST" action="{{ route('sales-finance.stock-approve', $order) }}" onsubmit="return confirm('Konfirmasi bahwa stok fisik barang telah tersedia secara riil di toko/gudang? Tindakan ini akan mengaktifkan tombol Generate Invoice.');">
                        @csrf
                        <button type="submit" class="btn btn-outline-success btn-sm w-100" title="Bypass jika barang nyata sudah tersedia di toko/gudang">
                            <i class="feather icon-check-circle me-1"></i> Konfirmasi Manual Stok Tersedia
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if(!$invoice && auth()->user()?->hasPermission('sales_finance.create'))
            <form method="POST" action="{{ route('sales-finance.invoice.generate', $order) }}" class="card shadow-sm border">
                @csrf
                <input type="hidden" name="invoice_type" value="normal">

                <div class="card-header bg-white py-2">
                    <h5 class="mb-0 text-success fs-6"><i class="feather icon-file-plus me-1"></i> Generate Invoice</h5>
                    <small class="text-muted">Invoice akan menjadi bagian dari pengumpulan periode 1 bulan sebelum digabung melalui proses SJS.</small>
                </div>
                <div class="card-body p-3">
                    @php
                        $defaultGenerateTaxType = old('tax_type');
                        if (!$defaultGenerateTaxType) {
                            if ($order->sales_type === 'nearby_store') {
                                $defaultGenerateTaxType = ((float) ($order->tax_amount ?? 0) > 0) ? 'nearby_pajak' : 'nearby_non_pajak';
                            } elseif ((float) ($order->tax_amount ?? 0) > 0) {
                                $defaultGenerateTaxType = 'sjb_pajak';
                            } elseif ($order->sales_type === 'sjb') {
                                $defaultGenerateTaxType = 'sjb_non_pajak';
                            } else {
                                $defaultGenerateTaxType = 'js';
                            }
                        }
                    @endphp
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jenis Faktur</label>
                        <select name="tax_type" class="form-select form-select-sm" required>
                            <option value="js" @selected($defaultGenerateTaxType === 'js')>JS</option>
                            <option value="sjb_non_pajak" @selected($defaultGenerateTaxType === 'sjb_non_pajak')>SJB Non Pajak</option>
                            <option value="sjb_pajak" @selected($defaultGenerateTaxType === 'sjb_pajak')>SJB Pajak</option>
                            <option value="nearby_non_pajak" @selected($defaultGenerateTaxType === 'nearby_non_pajak')>Nearby Non Pajak (TT Nearby)</option>
                            <option value="nearby_pajak" @selected($defaultGenerateTaxType === 'nearby_pajak')>Nearby Pajak (TT Nearby - PPN 11%)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tanggal Invoice</label>
                        <input type="date" name="invoice_date" class="form-control form-control-sm" value="{{ $order->order_date ? $order->order_date->format('Y-m-d') : now()->toDateString() }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">No. Seri Faktur Pajak (Opsional, khusus SJB Pajak / Nearby Pajak)</label>
                        <input type="text" name="faktur_number" class="form-control form-control-sm" value="{{ old('faktur_number', $order->faktur_number ?? '') }}" placeholder="Contoh: 04.0026.00.48098.8182">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jatuh Tempo</label>
                        <input type="date" name="due_date" class="form-control form-control-sm">
                    </div>
                    @php $canGenerate = ($order->stock_status === 'available' || (auth()->user()?->hasRole('super_admin'))); @endphp
                    <button type="submit" class="btn btn-success w-100" @disabled(!$canGenerate)>
                        <i class="feather icon-check-circle me-1"></i> Generate Invoice Sales
                    </button>
                    @if($order->stock_status !== 'available')
                        <div class="alert alert-warning py-1 px-2 mt-2 mb-0 small">
                            <i class="feather icon-info me-1"></i>Stok belum tercatat available. Tekan <strong>"Cek Stok dari Gudang"</strong> atau gunakan <strong>"Konfirmasi Manual Stok Tersedia"</strong> di atas.
                        </div>
                    @endif
                </div>
            </form>
        @endif

        @if($invoice)
            <form method="POST" action="{{ route('invoices.delivery-note.store', $invoice) }}" class="card shadow-sm border mb-3" id="card-surat-jalan">
                @csrf
                <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">

                <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                    <h5 class="mb-0 text-primary fs-6"><i class="feather icon-truck me-1"></i> Form Surat Jalan</h5>
                    @if($deliveryNotes->isNotEmpty())
                        <span class="badge bg-success small"><i class="feather icon-check me-1"></i>Tersimpan ({{ $deliveryNotes->first()->delivery_note_number }})</span>
                    @else
                        <span class="badge bg-warning text-dark small">Baru</span>
                    @endif
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tanggal Kirim</label>
                            <input type="date" name="delivery_date" class="form-control" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="draft">Draft</option>
                                <option value="process" selected>Process</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">PIC Sales</label><input type="text" name="pic_sales" class="form-control" value="{{ auth()->user()?->name }}"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">PIC Gudang</label><input type="text" name="pic_gudang" class="form-control"></div>
                    </div>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm">
                            <thead><tr><th>Item Pesanan</th><th class="text-end">Sisa Qty Kirim</th><th class="text-end">Qty Dikirim Ini</th></tr></thead>
                            <tbody>
                                @foreach($invoiceItems as $index => $item)
                                    @php
                                        $remainingQty = max(0, (float) $item->quantity - (float) $item->delivered_qty);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $item->product_name }}</div>
                                            <div class="small text-muted">
                                                {{ $item->salesOrder?->id }}
                                                @if($item->rack_id)
                                                    <span class="badge bg-light-primary text-primary border ms-1" title="Alokasi Rak Gudang"><i class="feather icon-box me-1"></i>Rak: {{ $item->rack_id }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-end">{{ number_format($remainingQty, 2, ',', '.') }} {{ $item->unit }}</td>
                                        <td class="text-end" style="width: 130px;">
                                            <input type="hidden" name="items[{{ $index }}][sales_order_item_id]" value="{{ $item->id }}">
                                            <input type="number" step="0.01" min="0" max="{{ $remainingQty > 0 ? $remainingQty : (float)$item->quantity }}" name="items[{{ $index }}][qty_sent]" class="form-control text-end" value="{{ $remainingQty > 0 ? $remainingQty : (float)$item->quantity }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan (Notes)</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="feather icon-check me-1"></i> Simpan Surat Jalan
                    </button>
                </div>
            </form>

            @foreach($deliveryNotes as $note)
                <form method="POST" action="{{ route('sales-finance.delivery-notes.returns.store', $note) }}" class="card">
                    @csrf
                    <div class="card-header">
                        <h5 class="mb-0">Retur Barang</h5>
                        <small class="text-muted">{{ $note->delivery_note_number }}</small>
                    </div>  
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3"><label class="form-label">Tanggal Retur</label><input type="date" name="return_date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                            <div class="col-md-6 mb-3"><label class="form-label">Tanggal Barang Kembali</label><input type="date" name="received_date" class="form-control"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status Retur</label>
                            <select name="status" class="form-select">
                                <option value="requested">Requested</option>
                                <option value="approved">Approved</option>
                                <option value="received">Received</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm">
                                <thead><tr><th>Produk</th><th class="text-end">Terkirim</th><th class="text-end">Qty Retur</th></tr></thead>
                                <tbody>
                                    @foreach($note->items as $index => $noteItem)
                                        <tr>
                                            <td>{{ $noteItem->salesOrderItem?->product_name }}</td>
                                            <td class="text-end">{{ number_format((float) $noteItem->qty_sent, 2, ',', '.') }}</td>
                                            <td style="width: 150px;">
                                                <input type="hidden" name="items[{{ $index }}][sales_order_item_id]" value="{{ $noteItem->sales_order_item_id }}">
                                                <input type="number" step="0.01" min="0" max="{{ $noteItem->qty_sent }}" name="items[{{ $index }}][qty_returned]" class="form-control text-end" value="0">
                                                <input type="text" name="items[{{ $index }}][reason]" class="form-control mt-1" placeholder="Alasan">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="mb-3"><label class="form-label">Catatan Retur</label><textarea name="notes" rows="2" class="form-control"></textarea></div>
                        <button type="submit" class="btn btn-warning w-100">Simpan Retur</button>
                    </div>
                </form>
            @endforeach
            @if($isHistoricalInvoice && $activeMergeInvoice)

                <div class="card border-info">
                    <div class="card-header">
                        <h5 class="mb-0">Pembayaran</h5>
                    </div>

                    <div class="card-body">

                        <div class="alert alert-info mb-3">
                            Invoice
                            <strong>{{ $invoice->invoice_number }}</strong>
                            sudah digabung/diteruskan ke invoice combination
                            <strong>{{ $activeMergeInvoice->invoice_number }}</strong>.

                            <div class="mt-1">
                                Pembayaran hanya dapat dilakukan pada invoice combination tersebut.
                            </div>
                        </div>

                        <a
                            href="{{ route('sales-finance.show', $activeMergeInvoice->salesOrder) }}"
                            class="btn btn-info w-100"
                        >
                            <i class="feather icon-arrow-right-circle me-1"></i>
                            Buka Invoice Combination
                            {{ $activeMergeInvoice->invoice_number }}
                        </a>

                    </div>
                </div>

            @elseif(!$warehouseReady)

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Pembayaran</h5>
                    </div>

                    <div class="card-body">

                        <div class="alert alert-warning mb-0">

                            @if($invoice->invoice_type === 'gabungan')

                                Pembayaran combination aktif setelah semua Warehouse Task
                                dari Sales Order sumber berstatus completed.

                            @else

                                Pembayaran aktif setelah Warehouse Task completed.

                            @endif

                        </div>

                        @if($invoice->invoice_type === 'gabungan' && $sourceSalesOrders->isNotEmpty())

                            <ul class="small text-muted mt-2 mb-0 ps-3">

                                @foreach($sourceSalesOrders as $sourceSalesOrder)

                                    @php
                                        $sourceTask = $sourceWarehouseTasks->get($sourceSalesOrder->id);
                                    @endphp

                                    <li>
                                        {{ $sourceSalesOrder->id }} —

                                        @if($sourceTask)

                                            {{ $sourceTask->id }}

                                            (
                                            <span class="{{ $sourceTask->status === 'completed' ? 'text-success' : 'text-warning' }}">
                                                {{ ucfirst($sourceTask->status) }}
                                            </span>
                                            )

                                        @else

                                            Belum ada Warehouse Task

                                        @endif

                                    </li>

                                @endforeach

                            </ul>

                        @endif

                    </div>
                </div>

            @elseif((float) $invoice->outstanding_amount > 0)

                @if(auth()->user()?->canConfirmPayment())
                <form
                    id="so-payment-form"
                    method="POST"
                    action="{{ route('invoices.payments.store', $invoice) }}"
                    class="card"
                >

                    @csrf

                    <div class="card-header">
                        <h5 class="mb-0">Konfirmasi Pelunasan Invoice (Finance)</h5>
                    </div>

                    <div class="card-body">

                        <div class="mb-3">
                            <label for="so-payment-date" class="form-label">Tanggal Bayar</label>

                            <input
                                type="date"
                                name="payment_date"
                                id="so-payment-date"
                                class="form-control"
                                value="{{ now()->toDateString() }}"
                                required
                            >
                        </div>

                        <div class="mb-3">

                            <label for="so-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>

                            <select
                                name="method"
                                id="so-payment-method"
                                class="form-select"
                                required
                            >
                                <option value="">-- Pilih Metode Pembayaran --</option>
                                <option value="cash" @selected(old('method') === 'cash')>Tunai / Cash</option>
                                <option value="transfer_bank" @selected(old('method') === 'transfer_bank')>Transfer Bank</option>
                                <option value="qris" @selected(old('method') === 'qris')>QRIS</option>
                                <option value="giro" @selected(old('method') === 'giro')>Giro</option>
                            </select>

                        </div>

                        <div
                            id="so-giro-fields"
                            class="card bg-light border p-3 mb-3"
                            style="display:none;"
                        >

                            <div class="d-flex align-items-center mb-2">
                                <i class="feather icon-credit-card text-primary me-2"></i>
                                <h6 class="mb-0 fw-bold text-primary">
                                    Detail Warkat Giro
                                </h6>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold">
                                    Nama Bank <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="bank_name"
                                    id="so-giro-bank"
                                    class="form-control form-control-sm"
                                    placeholder="Contoh: BCA / Mandiri / BRI"
                                >
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold">
                                    No. Bilyet Giro <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="giro_number"
                                    id="so-giro-number"
                                    class="form-control form-control-sm"
                                    placeholder="Nomor Bilyet Giro"
                                >
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold">
                                    Tgl Jatuh Tempo Giro <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="date"
                                    name="giro_due_date"
                                    id="so-giro-due-date"
                                    class="form-control form-control-sm"
                                    value="{{ date('Y-m-d', strtotime('+30 days')) }}"
                                >
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold">
                                    Status Giro <span class="text-danger">*</span>
                                </label>

                                <select
                                    name="giro_status"
                                    id="so-giro-status"
                                    class="form-select form-select-sm"
                                >
                                    <option value="pending">
                                        Pending (Menunggu Jatuh Tempo)
                                    </option>

                                    <option value="cleared">
                                        Cleared (Langsung Cair)
                                    </option>

                                    <option value="rejected">
                                        Rejected (Ditolak)
                                    </option>
                                </select>
                            </div>

                        </div>

                        <div class="mb-3">

                            <label for="so-receiving-account" class="form-label fw-semibold">
                                Kas / Rekening Penerimaan <span class="text-danger">*</span>
                            </label>

                            <select
                                name="receiving_account"
                                id="so-receiving-account"
                                class="form-select"
                                required
                            >
                                <option value="">-- Pilih Kas / Rekening Penerimaan --</option>
                                <optgroup label="Kas / Tunai">
                                    <option value="js">Kas / Tunai JS</option>
                                    <option value="sjb">Kas / Tunai SJB</option>
                                </optgroup>
                                <optgroup label="Rekening Bank">
                                    <option value="bca_sjb">BCA SJB</option>
                                    <option value="mandiri_sjb">Mandiri SJB</option>
                                    <option value="bca_js">BCA JS</option>
                                    <option value="mandiri_js">Mandiri JS</option>
                                </optgroup>
                            </select>

                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                <label for="so-payment-amount" class="form-label mb-0" id="so-payment-amount-label">Nominal</label>
                                <button type="button" id="btn-so-exact-cash" class="btn btn-xs btn-outline-secondary" style="display: none;">Uang Pas</button>
                            </div>

                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                max="{{ $invoice->outstanding_amount }}"
                                name="amount"
                                id="so-payment-amount"
                                class="form-control"
                                value="{{ old('amount', $invoice->outstanding_amount) }}"
                                required
                            >
                            <small class="form-text text-muted mt-1" id="so-cash-hint" style="display: none;">
                                Masukkan uang tunai yang diterima dari customer (contoh: tagihan 30.000, bayar 50.000 &rarr; kembalian 20.000).
                            </small>
                        </div>

                        <div id="so-cash-change-box" class="border rounded p-2 mb-3 bg-light" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span class="text-muted">Sisa Tagihan</span>
                                <span class="fw-semibold text-dark" id="so-cash-net-due">Rp 0</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span class="text-muted">Uang Tunai Diterima</span>
                                <span class="fw-semibold text-dark" id="so-cash-received">Rp 0</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span class="text-muted">Nominal Dibukukan (Pelunasan)</span>
                                <span class="fw-semibold text-primary" id="so-cash-booked">Rp 0</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                                <span class="fw-bold text-dark" id="so-cash-change-label">Kembalian</span>
                                <span class="fw-bold fs-6 text-success" id="so-cash-change-amount">Rp 0</span>
                            </div>
                        </div>

                        <div class="mb-3">

                            <label class="form-label">Referensi</label>

                            <input
                                type="text"
                                name="reference_number"
                                class="form-control"
                                placeholder="Contoh: No. transfer / bukti setor"
                            >

                        </div>

                        <button
                            type="submit"
                            id="btn-submit-so-payment"
                            class="btn btn-success w-100 fw-semibold"
                        >
                            Konfirmasi &amp; Simpan Pembayaran
                        </button>

                    </div>

                </form>
                @else
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Konfirmasi Pembayaran</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning mb-0 small">
                            <i class="feather icon-clock me-1"></i>
                            Invoice ini berstatus <strong>Outstanding</strong> dan menunggu konfirmasi metode pembayaran oleh tim <strong>Finance</strong>.
                        </div>
                    </div>
                </div>
                @endif

            @endif
            @endif
                </div>
            </div>


@if($invoice)
<!-- Modal Kirim Email Tagihan -->
<div class="modal fade" id="sendInvoiceEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('finance.invoices.send-email', $invoice->id) }}">
                @csrf
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title text-white fw-bold"><i class="feather icon-mail me-1"></i> Kirim Tagihan by Email</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">No. Invoice</label>
                        <input type="text" class="form-control" value="{{ $invoice->invoice_number }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Customer</label>
                        <input type="text" class="form-control" value="{{ $order->customer_name ?? '-' }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Tujuan <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" value="{{ $order->customer?->email ?? '' }}" placeholder="contoh: finance@perusahaan.com" required>
                        <small class="text-muted">Rincian invoice dan rekening pembayaran akan dikirim ke email ini.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pesan Tambahan (Opsional)</label>
                        <textarea name="message" class="form-control" rows="3" placeholder="Pesan khusus untuk client"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="feather icon-send me-1"></i> Kirim Tagihan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Buat Surat Jalan Baru -->
<div class="modal fade" id="createDeliveryNoteModal" tabindex="-1" aria-labelledby="createDeliveryNoteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="{{ route('invoices.delivery-note.store', $invoice) }}">
                @csrf
                <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title text-white fw-bold mb-0" id="createDeliveryNoteModalLabel">
                        <i class="feather icon-truck me-2"></i> Buat Surat Jalan Pengiriman
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">No. Invoice</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $invoice->invoice_number }}" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Customer</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $order->customer_name ?? '-' }}" readonly>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Tanggal Kirim <span class="text-danger">*</span></label>
                            <input type="date" name="delivery_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Status Pengiriman <span class="text-danger">*</span></label>
                            <select name="status" class="form-select form-select-sm" required>
                                <option value="draft">Draft (Draf)</option>
                                <option value="process" selected>Process (Sedang Dikirim)</option>
                                <option value="delivered">Delivered (Telah Diterima)</option>
                                <option value="cancelled">Cancelled (Dibatalkan)</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">PIC Sales</label>
                            <input type="text" name="pic_sales" class="form-control form-control-sm" value="{{ auth()->user()?->name }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">PIC Gudang / Ekspedisi</label>
                            <input type="text" name="pic_gudang" class="form-control form-control-sm" placeholder="Nama staf gudang / kurir pengirim">
                        </div>
                    </div>

                    <div class="card border mb-3">
                        <div class="card-header bg-light py-2">
                            <span class="fw-semibold small"><i class="feather icon-box me-1"></i> Rincian Barang yang Dikirim</span>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light small">
                                        <tr>
                                            <th>Item Pesanan</th>
                                            <th class="text-end">Sisa Qty Kirim</th>
                                            <th class="text-end" style="width: 140px;">Qty Dikirim Ini</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($invoiceItems as $index => $item)
                                            @php
                                                $remainingQty = max(0, (float) $item->quantity - (float) $item->delivered_qty);
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold">{{ $item->product_name }}</div>
                                                    <div class="small text-muted">
                                                        {{ $item->product_code }} {{ $item->salesOrder?->id ? '('.$item->salesOrder->id.')' : '' }}
                                                        @if($item->rack_id)
                                                            <span class="badge bg-light-primary text-primary border ms-1" title="Alokasi Rak Gudang"><i class="feather icon-box me-1"></i>Rak: {{ $item->rack_id }}</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="text-end">
                                                    <span class="badge bg-light text-dark border">{{ number_format($remainingQty, 2, ',', '.') }} {{ $item->unit }}</span>
                                                </td>
                                                <td class="text-end">
                                                    <input type="hidden" name="items[{{ $index }}][sales_order_item_id]" value="{{ $item->id }}">
                                                    <input type="number" step="0.01" min="0" max="{{ $remainingQty > 0 ? $remainingQty : (float)$item->quantity }}" name="items[{{ $index }}][qty_sent]" class="form-control form-control-sm text-end" value="{{ $remainingQty > 0 ? $remainingQty : (float)$item->quantity }}">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Catatan Pengiriman (Notes)</label>
                        <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Catatan untuk bagian pengiriman, nomor kendaraan, atau instruksi serah terima...">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold shadow-sm">
                        <i class="feather icon-check me-1"></i> Simpan & Terbitkan Surat Jalan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Cetak / Sesuaikan Faktur Penjualan -->
@php
    $rawModalItems = $invoiceItems;
    if ($rawModalItems->isEmpty() && isset($invoice->salesOrders) && $invoice->salesOrders->isNotEmpty()) {
        $rawModalItems = $invoice->salesOrders->flatMap(fn($so) => $so->items ?? collect());
    }
    $consolidatedModal = collect();
    foreach ($rawModalItems as $it) {
        $pName = $it->item_name ?? $it->product_name ?? '';
        $pCode = $it->product_code ?? '';
        $pUnit = $it->unit ?? 'PCS';
        $pQty = (float) ($it->quantity ?? $it->qty ?? 0);
        $pPrice = (float) ($it->unit_price ?? $it->price ?? 0);
        $d1 = (float) ($it->discount_1 ?? $it->discount1 ?? $it->discount ?? 0);
        $d2 = (float) ($it->discount_2 ?? $it->discount2 ?? 0);
        $subtotal = (float) ($it->line_total ?? $it->subtotal ?? ($pPrice * (1 - $d1/100) * (1 - $d2/100) * $pQty));

        $key = trim(strtolower($pName)) . '|' . round($pPrice, 2) . '|' . round($d1, 2) . '|' . round($d2, 2) . '|' . strtoupper(trim($pUnit));
        if ($consolidatedModal->has($key)) {
            $existing = $consolidatedModal->get($key);
            $existing->quantity += $pQty;
            $existing->subtotal += $subtotal;
            $consolidatedModal->put($key, $existing);
        } else {
            $consolidatedModal->put($key, (object)[
                'item_name' => $pName,
                'product_name' => $pName,
                'product_code' => $pCode,
                'unit' => $pUnit,
                'quantity' => $pQty,
                'unit_price' => $pPrice,
                'discount1' => $d1,
                'discount2' => $d2,
                'subtotal' => $subtotal,
            ]);
        }
    }
    $modalItems = $consolidatedModal->values();
    $modalCustomerName = $order->customer_name ?? $order->customer?->nama_customer ?? ($invoice->salesOrders?->first()?->customer_name ?? '');
    $modalCustomerAddress = $order->customer?->alamat 
        ? $order->customer->alamat . (!empty($order->customer->kota) ? ', ' . $order->customer->kota : '')
        : ($order->shipping_address ?? '');
    // Persyaratan: No Faktur dan No Reff harus sama
    $modalPoNumber = $invoice->invoice_number;
@endphp
<div class="modal fade" id="editFakturModal" tabindex="-1" aria-labelledby="editFakturModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="formEditFaktur" method="POST" action="{{ route('sales-finance.invoices.pdf', $invoice) }}" target="_blank">
                @csrf
                <input type="hidden" name="action" id="faktur-action" value="print_html">
                <div class="modal-header bg-dark text-white d-flex align-items-center justify-content-between">
                    <div>
                        <h5 class="modal-title text-white fw-bold mb-0" id="editFakturModalLabel">
                            <i class="feather icon-printer me-2"></i> Sesuaikan & Cetak Faktur Penjualan
                        </h5>
                        <small class="text-white-50">Atur kertas, item, dan keterangan sebelum mencetak</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-success btn-sm fw-bold shadow-sm" onclick="$('#faktur-action').val('print_html');" title="Buka jendela print browser langsung ke printer LX-310">
                            <i class="feather icon-printer me-1"></i> Cetak Langsung (LX-310)
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm shadow-sm" onclick="$('#faktur-action').val('stream');" title="Preview faktur PDF dengan ukuran continuous form">
                            <i class="feather icon-eye me-1"></i> Preview PDF
                        </button>
                        <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-4 bg-light">
                    <div class="alert alert-success py-2 px-3 small d-flex align-items-center justify-content-between mb-3 shadow-sm border-0">
                        <div class="d-flex align-items-center">
                            <i class="feather icon-check-circle me-2 fs-5 text-success"></i>
                            <div>
                                <strong>Siap Cetak Faktur?</strong> Klik tombol hijau <strong>"Cetak Langsung (LX-310)"</strong> di atas atau bawah untuk langsung mencetak faktur ke printer. Anda juga dapat mengubah item/keterangan di bawah ini bila diperlukan.
                            </div>
                        </div>
                    </div>

                    <!-- Konfigurasi Printer & Kertas (Epson LX-310) -->
                    <div class="card shadow-sm border mb-3">
                        <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                            <span class="fw-bold text-primary small">
                                <i class="feather icon-printer me-1"></i> Pengaturan Cetak & Kertas (Epson LX-310 / Dot Matrix)
                            </span>
                            <span class="badge bg-success small"><i class="feather icon-check me-1"></i>Anti Terpotong</span>
                        </div>
                        <div class="card-body p-3 bg-white">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold text-dark">Ukuran Kertas</label>
                                    <select name="paper_size" id="fakturPaperSize" class="form-select form-select-sm">
                                        <option value="b5_landscape" selected>Kertas B5 Landscape (250mm x 176mm — Rekomendasi Faktur)</option>
                                        <option value="b5_portrait">Kertas B5 Portrait (176mm x 250mm)</option>
                                        <option value="continuous_half">Continuous Form Bagi 2 (9.5" x 5.5" / Wartel - Epson LX-310)</option>
                                        <option value="continuous_full">Continuous Form 1 Lembar Penuh (9.5" x 11" - Epson LX-310)</option>
                                        <option value="a4_landscape">Kertas A4 Landscape (Laserjet / Inkjet)</option>
                                        <option value="a4_portrait">Kertas A4 Portrait (Laserjet / Inkjet)</option>
                                    </select>
                                    <div class="form-text text-muted" style="font-size: 11px;">
                                        Untuk kertas continuous form rangkap di printer LX-310, gunakan <strong>Continuous Form Bagi 2</strong> agar tidak melompat halaman.
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold text-dark">Format Font / Ketajaman</label>
                                    <select name="font_mode" id="fakturFontMode" class="form-select form-select-sm">
                                        <option value="standard" selected>Mode Standar Grafis (Tahoma - Tulisan Tebal, Padat & Jelas)</option>
                                        <option value="dotmatrix">Mode Monospace (Consolas / Courier New)</option>
                                    </select>
                                    <div class="form-text text-muted" style="font-size: 11px;">
                                        Rekomendasi Epson LX-310: Gunakan <strong>Mode Standar Grafis (Tahoma)</strong> agar ketukan jarum pita padat, tebal, dan tidak putus-putus.
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold text-dark">Opsi Cetak Logo</label>
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" name="show_logo" id="fakturShowLogo" value="1">
                                        <label class="form-check-label small" for="fakturShowLogo">Sertakan Logo Perusahaan</label>
                                    </div>
                                    <div class="form-text text-muted" style="font-size: 11px;">
                                        Nonaktifkan jika ingin proses cetak lebih instan tanpa gambar bitmap.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Dokumen & Pelanggan Info -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="card h-100 shadow-sm border-0">
                                <div class="card-header bg-white py-2 fw-bold text-primary">
                                    <i class="feather icon-file-text me-1"></i> Informasi Faktur
                                </div>
                                <div class="card-body p-3">
                                    <div class="row g-2 mb-2">
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">No. Faktur</label>
                                            <input type="text" name="invoice_number" id="fakturInvoiceNumberInput" class="form-control form-control-sm" value="{{ $invoice->invoice_number }}">
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">No. Reff</label>
                                            <input type="text" name="po_number" id="fakturPoNumberInput" class="form-control form-control-sm" value="{{ $invoice->invoice_number }}">
                                            <div class="form-text text-muted" style="font-size: 11px;">Otomatis disamakan dengan No. Faktur.</div>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">Tanggal Faktur</label>
                                            <input type="date" name="invoice_date" class="form-control form-control-sm" value="{{ $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->format('Y-m-d') : date('Y-m-d') }}">
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">Jatuh Tempo</label>
                                            <input type="date" name="due_date" class="form-control form-control-sm" value="{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d') : '' }}">
                                        </div>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">Keterangan (misal: Tk. 238)</label>
                                            <input type="text" name="notes" class="form-control form-control-sm" value="{{ $order->notes ?? '' }}" placeholder="Contoh: Tk. 238">
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="form-label small fw-semibold">No. Seri Faktur Pajak</label>
                                            @if($invoice->tax_type === 'sjb_pajak')
                                                <input type="text" name="faktur_pajak" class="form-control form-control-sm" value="{{ $invoice->faktur_number ?? '' }}" placeholder="Contoh: 010.000-26.00000001">
                                                <div class="form-text text-muted" style="font-size: 11px;">Khusus transaksi SJB Pajak (PPN 11%).</div>
                                            @else
                                                <input type="text" name="faktur_pajak" class="form-control form-control-sm bg-light text-muted" value="" placeholder="Tidak diperlukan (Bukan SJB Pajak)" readonly>
                                                <div class="form-text text-muted" style="font-size: 11px;">Tidak diperlukan untuk transaksi non-pajak ({{ strtoupper(str_replace('_', ' ', $invoice->tax_type)) }}).</div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card h-100 shadow-sm border-0">
                                <div class="card-header bg-white py-2 fw-bold text-primary">
                                    <i class="feather icon-user me-1"></i> Kepada Yth (Pelanggan)
                                </div>
                                <div class="card-body p-3">
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Nama Customer</label>
                                        <input type="text" name="customer_name" class="form-control form-control-sm" value="{{ $modalCustomerName }}" required>
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">Alamat Customer</label>
                                        <textarea name="customer_address" class="form-control form-control-sm" rows="3" placeholder="Alamat lengkap...">{{ $modalCustomerAddress }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabel Item Barang -->
                    <div class="card shadow-sm border-0 mb-3">
                        <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                            <span class="fw-bold text-primary"><i class="feather icon-box me-1"></i> Rincian Barang</span>
                            <button type="button" class="btn btn-sm btn-outline-success" id="btnAddFakturRow">
                                <i class="feather icon-plus me-1"></i> Tambah Baris Barang
                            </button>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle mb-0" id="fakturItemsTable">
                                    <thead class="table-light text-center small">
                                        <tr>
                                            <th style="width: 40px;">No</th>
                                            <th>Nama Barang</th>
                                            <th style="width: 90px;">Qty</th>
                                            <th style="width: 90px;">Satuan</th>
                                            <th style="width: 140px;">Harga (Rp)</th>
                                            <th style="width: 75px;">Disc 1%</th>
                                            <th style="width: 75px;">Disc 2%</th>
                                            <th style="width: 150px;">Jumlah (Rp)</th>
                                            <th style="width: 45px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="fakturItemsBody">
                                        @forelse($modalItems as $idx => $it)
                                        <tr class="faktur-item-row">
                                            <td class="text-center row-num">{{ $loop->iteration }}</td>
                                            <td>
                                                <input type="text" name="items[{{ $idx }}][item_name]" class="form-control form-control-sm item-name" value="{{ $it->item_name ?? $it->product_name }}" required>
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" name="items[{{ $idx }}][qty]" class="form-control form-control-sm text-end item-qty" value="{{ $it->quantity }}" required>
                                            </td>
                                            <td>
                                                <input type="text" name="items[{{ $idx }}][unit]" class="form-control form-control-sm text-center item-unit" value="{{ $it->unit ?? 'PCS' }}">
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" name="items[{{ $idx }}][unit_price]" class="form-control form-control-sm text-end item-price" value="{{ $it->unit_price }}" required>
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" max="100" name="items[{{ $idx }}][discount1]" class="form-control form-control-sm text-end item-d1" value="{{ $it->discount1 ?? $it->discount_1 ?? 0 }}">
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" max="100" name="items[{{ $idx }}][discount2]" class="form-control form-control-sm text-end item-d2" value="{{ $it->discount2 ?? $it->discount_2 ?? 0 }}">
                                            </td>
                                            <td>
                                                <input type="number" step="any" name="items[{{ $idx }}][subtotal]" class="form-control form-control-sm text-end item-subtotal" value="{{ $it->subtotal ?? $it->line_total ?? ($it->quantity * $it->unit_price) }}">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-danger p-1 btn-del-row" title="Hapus"><i class="feather icon-trash-2"></i></button>
                                            </td>
                                        </tr>
                                        @empty
                                        <tr class="faktur-item-row">
                                            <td class="text-center row-num">1</td>
                                            <td>
                                                <input type="text" name="items[0][item_name]" class="form-control form-control-sm item-name" value="FLEX. STEEL 1/2&quot; @ 50M" required>
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" name="items[0][qty]" class="form-control form-control-sm text-end item-qty" value="1" required>
                                            </td>
                                            <td>
                                                <input type="text" name="items[0][unit]" class="form-control form-control-sm text-center item-unit" value="ROL">
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" name="items[0][unit_price]" class="form-control form-control-sm text-end item-price" value="370000" required>
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" max="100" name="items[0][discount1]" class="form-control form-control-sm text-end item-d1" value="0">
                                            </td>
                                            <td>
                                                <input type="number" step="any" min="0" max="100" name="items[0][discount2]" class="form-control form-control-sm text-end item-d2" value="0">
                                            </td>
                                            <td>
                                                <input type="number" step="any" name="items[0][subtotal]" class="form-control form-control-sm text-end item-subtotal" value="370000">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-danger p-1 btn-del-row" title="Hapus"><i class="feather icon-trash-2"></i></button>
                                            </td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Perhitungan & Terbilang -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <div class="card h-100 shadow-sm border-0">
                                <div class="card-header bg-white py-2 fw-bold text-primary">
                                    <i class="feather icon-info me-1"></i> Klausul Perhatian (Notes Cetak)
                                </div>
                                <div class="card-body p-3 small text-secondary">
                                    <ol class="mb-0 ps-3">
                                        <li class="mb-1">Barang-barang yang telah dibeli tidak dapat dikembalikan.</li>
                                        <li class="mb-1">Pembayaran dengan cek/giro belum berarti lunas sebelum diuangkan.</li>
                                        <li>CEK/GIRO atas nama : <strong>PT. SAKTINDO JAYA BERSAMA</strong>. BCA KENARI . REK NO. 068.3055678</li>
                                    </ol>
                                    <hr class="my-2">
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold text-dark">Terbilang</label>
                                        <input type="text" name="terbilang" id="fakturTerbilangInput" class="form-control form-control-sm" value="{{ function_exists('terbilangRupiah') ? terbilangRupiah($invoice->grand_total > 0 ? $invoice->grand_total : ($invoice->subtotal ?? 0)) : '' }}" placeholder="Otomatis terisi...">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <div class="card h-100 shadow-sm border-0">
                                <div class="card-header bg-white py-2 fw-bold text-primary">
                                    <i class="feather icon-dollar-sign me-1"></i> Ringkasan Nilai
                                </div>
                                <div class="card-body p-3">
                                    <div class="mb-2 row align-items-center">
                                        <label class="col-sm-5 col-form-label col-form-label-sm small fw-semibold">Subtotal (Rp)</label>
                                        <div class="col-sm-7">
                                            <input type="number" step="any" name="subtotal" id="fakturSubtotalInput" class="form-control form-control-sm text-end" value="{{ $invoice->subtotal ?? 0 }}">
                                        </div>
                                    </div>
                                    <div class="mb-2 row align-items-center">
                                        <label class="col-sm-5 col-form-label col-form-label-sm small fw-semibold">PPN / Tax (Rp)</label>
                                        <div class="col-sm-7">
                                            <input type="number" step="any" name="tax_amount" id="fakturTaxInput" class="form-control form-control-sm text-end" value="{{ $invoice->tax_amount ?? 0 }}">
                                        </div>
                                    </div>
                                    <div class="row align-items-center">
                                        <label class="col-sm-5 col-form-label col-form-label-sm small fw-bold text-primary">Total Rp</label>
                                        <div class="col-sm-7">
                                            <input type="number" step="any" name="grand_total" id="fakturGrandTotalInput" class="form-control form-control-sm text-end fw-bold text-primary" value="{{ $invoice->grand_total ?? 0 }}">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Penandatangan & Footer Cetak -->
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white py-2 fw-bold text-primary">
                            <i class="feather icon-check-square me-1"></i> Info Tanda Tangan & Komputer
                        </div>
                        <div class="card-body p-3">
                            <div class="row g-2">
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold">Nama Penandatangan</label>
                                    <input type="text" name="signer_name" class="form-control form-control-sm" value="FENIKI">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold">Jabatan</label>
                                    <input type="text" name="signer_title" class="form-control form-control-sm" value="DIREKTUR">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold">User Operator</label>
                                    <input type="text" name="user_name" class="form-control form-control-sm" value="{{ auth()->user()?->name ?? 'SALSA' }}">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold">Nama Komputer</label>
                                    <input type="text" name="computer_name" class="form-control form-control-sm" value="JAYA">
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer bg-white d-flex justify-content-between">
                    <div>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Tutup</button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-success btn-sm" onclick="$('#faktur-action').val('print_html');" title="Buka jendela print browser langsung ke printer LX-310">
                            <i class="feather icon-printer me-1"></i> Cetak Langsung (Browser Print)
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm" onclick="$('#faktur-action').val('stream');" title="Preview faktur PDF dengan ukuran continuous form">
                            <i class="feather icon-eye me-1"></i> Preview / Cetak PDF
                        </button>
                        <button type="submit" class="btn btn-outline-secondary btn-sm" onclick="$('#faktur-action').val('download');">
                            <i class="feather icon-download me-1"></i> Download PDF
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($invoice)
<div class="modal fade" id="editFakturPajakModal" tabindex="-1" aria-labelledby="editFakturPajakModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('sales-finance.invoices.update-faktur', $invoice) }}">
                @csrf
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title text-white fw-bold" id="editFakturPajakModalLabel">
                        <i class="feather icon-file-text me-2"></i> Revisi Nomor Faktur Pajak
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <i class="feather icon-info me-1"></i> Perubahan nomor faktur pajak akan tercatat secara transparan di dalam audit trail sistem (mencatat user, waktu revisi, nomor lama & baru, serta alasan perubahan).
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nomor Faktur Pajak Baru <span class="text-danger">*</span></label>
                        <input type="text" name="faktur_number" class="form-control" value="{{ $invoice->faktur_number }}" placeholder="Contoh: 010.000-26.00000001" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alasan / Keterangan Revisi <span class="text-muted">(Opsional)</span></label>
                        <input type="text" name="revision_reason" class="form-control" placeholder="Contoh: Pembetulan nomor seri dari DJP / Salah input awal">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="feather icon-save me-1"></i> Simpan Revisi Faktur Pajak
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<!-- Modal Pemindahan Transaksi (JS ⇄ SJB) -->
<div class="modal fade" id="transferTransactionModal" tabindex="-1" aria-labelledby="transferTransactionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="{{ route('sales-finance.transfer-transaction', $order) }}">
                @csrf
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title text-white fw-bold" id="transferTransactionModalLabel">
                        <i class="feather icon-repeat me-2 text-warning"></i> Pemindahan Transaksi (JS ⇄ SJB)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-warning py-2 px-3 small mb-3">
                        <i class="feather icon-info me-1"></i>
                        Fitur ini memindahkan entitas transaksi antara <strong>JS (Jaya Sakti)</strong> dan <strong>SJB (Saktindo Jaya Bersama)</strong>.
                        Nomor invoice asal dan histori perpindahan akan otomatis tercatat dan tersimpan dalam audit trail sistem.
                    </div>

                    @php
                        $curTax = $invoice ? $invoice->tax_type : ($order->sales_type ?? 'js');
                        $curSubtotal = (float) ($invoice ? $invoice->subtotal : $order->subtotal);
                    @endphp

                    <div class="card bg-light border mb-3">
                        <div class="card-body p-3 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Status Entitas Saat Ini:</span>
                                <span class="badge {{ str_starts_with($curTax, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}">
                                    {{ strtoupper(str_replace('_', ' ', $curTax)) }}
                                </span>
                            </div>
                            @if($invoice)
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">No. Invoice Asal:</span>
                                    <strong>{{ $invoice->invoice_number }}</strong>
                                </div>
                            @endif
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Subtotal Transaksi:</span>
                                <strong>Rp {{ number_format($curSubtotal, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pindahkan ke Entitas Tujuan <span class="text-danger">*</span></label>
                        <select name="target_type" id="transferTargetTypeSelect" class="form-select form-select-sm" required>
                            <option value="" disabled selected>-- Pilih Entitas Tujuan --</option>
                            @if($curTax !== 'js')
                                <option value="js">JS (Jaya Sakti - Non PPN)</option>
                            @endif
                            @if($curTax !== 'sjb_pajak')
                                <option value="sjb_pajak">SJB Pajak (PT Saktindo Jaya Bersama - PPN 11%)</option>
                            @endif
                            @if($curTax !== 'sjb_non_pajak')
                                <option value="sjb_non_pajak">SJB Non Pajak (PT Saktindo Jaya Bersama - Non PPN)</option>
                            @endif
                        </select>
                        <div id="transferTaxNotice" class="form-text small mt-1 text-primary"></div>
                    </div>

                    <div class="mb-3" id="transferFakturNumberGroup" style="display: none;">
                        <label class="form-label small fw-semibold">Nomor Faktur Pajak Baru (Opsional)</label>
                        <input type="text" name="faktur_number" class="form-control form-control-sm" placeholder="Kosongkan jika ingin digenerate otomatis...">
                        <div class="form-text small text-muted">Jika dikosongkan, sistem akan otomatis mengalokasikan nomor faktur pajak baru.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tanggal Invoice Baru</label>
                        <input type="date" name="invoice_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alasan Pemindahan Transaksi <span class="text-danger">*</span></label>
                        <textarea name="reason" class="form-control form-control-sm" rows="3" placeholder="Contoh: Permintaan pembeli membutuhkan faktur pajak resmi PT SJB / Salah pemilihan entitas saat input SO" required minlength="5"></textarea>
                        <div class="form-text small text-muted">Wajib diisi sebagai catatan audit trail resmi sistem.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning btn-sm text-dark fw-bold" onclick="return confirm('Konfirmasi pemindahan transaksi ini? Invoice baru akan diterbitkan dan nomor invoice lama akan tercatat pada histori.')">
                        <i class="feather icon-check-circle me-1"></i> Proses Pemindahan Transaksi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    const soInvoiceOutstanding = {{ round((float) ($invoice?->outstanding_amount ?? 0), 2) }};

    function formatIdrSo(value) {
        const num = Number(value) || 0;
        const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: hasDecimals ? 2 : 0,
            maximumFractionDigits: hasDecimals ? 2 : 0
        }).format(num);
    }

    function updateSoCashChange() {
        const method = $('#so-payment-method').val();
        const inputVal = Math.max(0, parseFloat($('#so-payment-amount').val()) || 0);

        if (method === 'cash') {
            $('#so-payment-amount-label').text('Uang Tunai Diterima (Rp)');
            $('#so-cash-hint').show();
            $('#btn-so-exact-cash').show();
            $('#so-cash-change-box').show();
            $('#so-payment-amount').removeAttr('max');

            const netDue = Math.round(soInvoiceOutstanding * 100) / 100;
            const booked = Math.min(inputVal, netDue);
            const change = Math.max(0, Math.round((inputVal - netDue) * 100) / 100);
            const remaining = Math.max(0, Math.round((netDue - inputVal) * 100) / 100);

            $('#so-cash-net-due').text(formatIdrSo(netDue));
            $('#so-cash-received').text(formatIdrSo(inputVal));
            $('#so-cash-booked').text(formatIdrSo(booked));

            if (change > 0) {
                $('#so-cash-change-label').text('Kembalian');
                $('#so-cash-change-amount').removeClass('text-warning').addClass('text-success').text(formatIdrSo(change));
            } else if (remaining > 0) {
                $('#so-cash-change-label').text('Sisa Belum Terbayar (Sebagian)');
                $('#so-cash-change-amount').removeClass('text-success').addClass('text-warning').text(formatIdrSo(remaining));
            } else {
                $('#so-cash-change-label').text('Kembalian');
                $('#so-cash-change-amount').removeClass('text-warning').addClass('text-success').text('Rp 0 (Uang Pas)');
            }
        } else {
            $('#so-payment-amount-label').text('Nominal');
            $('#so-cash-hint').hide();
            $('#btn-so-exact-cash').hide();
            $('#so-cash-change-box').hide();
            if (soInvoiceOutstanding > 0) {
                $('#so-payment-amount').attr('max', soInvoiceOutstanding);
            }
        }
    }

    $('#so-payment-method').on('change', function() {
        const method = $(this).val();
        if (method === 'giro') {
            $('#so-giro-fields').slideDown(200);
            $('#so-giro-bank, #so-giro-number, #so-giro-due-date').prop('required', true);
        } else {
            $('#so-giro-fields').slideUp(200);
            $('#so-giro-bank, #so-giro-number, #so-giro-due-date').prop('required', false);
        }

        if (method === 'cash' && !$('#so-receiving-account').val()) {
            $('#so-receiving-account').val('{{ ($invoice?->tax_type ?? '') === 'js' ? 'js' : 'sjb' }}').trigger('change');
        }

        updateSoCashChange();
    });

    $('#so-payment-amount').on('input change', updateSoCashChange);
    $('#btn-so-exact-cash').on('click', function() {
        $('#so-payment-amount').val(soInvoiceOutstanding).trigger('input');
    });
    updateSoCashChange();

    $('#so-payment-form').on('submit', function() {
        $('#btn-submit-so-payment').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
    });

    // Helper terbilang JS
    function angkaTerbilang(angka) {
        angka = Math.floor(Math.abs(Number(angka))) || 0;
        var huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        if (angka < 12) return huruf[angka];
        if (angka < 20) return (angkaTerbilang(angka - 10) + ' Belas').trim();
        if (angka < 100) return (angkaTerbilang(Math.floor(angka / 10)) + ' Puluh ' + huruf[angka % 10]).trim();
        if (angka < 200) return ('Seratus ' + angkaTerbilang(angka - 100)).trim();
        if (angka < 1000) return (angkaTerbilang(Math.floor(angka / 100)) + ' Ratus ' + angkaTerbilang(angka % 100)).trim();
        if (angka < 2000) return ('Seribu ' + angkaTerbilang(angka - 1000)).trim();
        if (angka < 1000000) return (angkaTerbilang(Math.floor(angka / 1000)) + ' Ribu ' + angkaTerbilang(angka % 1000)).trim();
        if (angka < 1000000000) return (angkaTerbilang(Math.floor(angka / 1000000)) + ' Juta ' + angkaTerbilang(angka % 1000000)).trim();
        if (angka < 1000000000000) return (angkaTerbilang(Math.floor(angka / 1000000000)) + ' Milyar ' + angkaTerbilang(angka % 1000000000)).trim();
        return '';
    }

    function formatTerbilangRupiahJS(angka) {
        var val = Math.round((Number(angka) || 0) * 100) / 100;
        if (val === 0) return 'Nol Rupiah';
        var isNeg = val < 0;
        var fixed = Math.abs(val).toFixed(2);
        var parts = fixed.split('.');
        var intPart = parseInt(parts[0], 10);
        var decStr = parts[1];
        var decPart = parseInt(decStr, 10);

        var kata = intPart === 0 ? 'Nol' : angkaTerbilang(intPart).replace(/\s+/g, ' ').trim();
        if (decPart > 0) {
            var decKata = decStr[0] === '0'
                ? 'Nol ' + angkaTerbilang(parseInt(decStr[1], 10)).replace(/\s+/g, ' ').trim()
                : angkaTerbilang(decPart).replace(/\s+/g, ' ').trim();
            kata += ' Koma ' + decKata;
        }
        if (isNeg) kata = 'Minus ' + kata;
        return kata ? kata + ' Rupiah' : 'Nol Rupiah';
    }

    function recalculateFakturTotals() {
        var subtotal = 0;
        $('#fakturItemsBody .faktur-item-row').each(function(i, row) {
            $(row).find('.row-num').text(i + 1);
            var qty = parseFloat($(row).find('.item-qty').val()) || 0;
            var price = parseFloat($(row).find('.item-price').val()) || 0;
            var d1 = parseFloat($(row).find('.item-d1').val()) || 0;
            var d2 = parseFloat($(row).find('.item-d2').val()) || 0;
            
            var rowTotal = qty * price;
            if (d1 > 0) rowTotal = rowTotal * (1 - (d1 / 100));
            if (d2 > 0) rowTotal = rowTotal * (1 - (d2 / 100));
            rowTotal = Math.round(rowTotal * 100) / 100;
            
            $(row).find('.item-subtotal').val(rowTotal);
            subtotal += rowTotal;
        });

        subtotal = Math.round(subtotal * 100) / 100;
        $('#fakturSubtotalInput').val(subtotal);
        var tax = parseFloat($('#fakturTaxInput').val()) || 0;
        var grandTotal = Math.round((subtotal + tax) * 100) / 100;
        $('#fakturGrandTotalInput').val(grandTotal);

        $('#fakturTerbilangInput').val(formatTerbilangRupiahJS(grandTotal));
    }

    $(document).on('input', '.item-qty, .item-price, .item-d1, .item-d2', function() {
        recalculateFakturTotals();
    });

    $('#fakturTaxInput').on('input', function() {
        var subtotal = parseFloat($('#fakturSubtotalInput').val()) || 0;
        var tax = parseFloat($(this).val()) || 0;
        var grandTotal = Math.round((subtotal + tax) * 100) / 100;
        $('#fakturGrandTotalInput').val(grandTotal);
        $('#fakturTerbilangInput').val(formatTerbilangRupiahJS(grandTotal));
    });

    $('#fakturSubtotalInput').on('input', function() {
        var subtotal = parseFloat($(this).val()) || 0;
        var tax = parseFloat($('#fakturTaxInput').val()) || 0;
        var grandTotal = Math.round((subtotal + tax) * 100) / 100;
        $('#fakturGrandTotalInput').val(grandTotal);
        $('#fakturTerbilangInput').val(formatTerbilangRupiahJS(grandTotal));
    });

    $('#fakturGrandTotalInput').on('input', function() {
        var grandTotal = parseFloat($(this).val()) || 0;
        $('#fakturTerbilangInput').val(formatTerbilangRupiahJS(grandTotal));
    });

    // Tambah baris barang
    $('#btnAddFakturRow').on('click', function() {
        var index = $('#fakturItemsBody .faktur-item-row').length;
        var rowHtml = `
            <tr class="faktur-item-row">
                <td class="text-center row-num">${index + 1}</td>
                <td>
                    <input type="text" name="items[${index}][item_name]" class="form-control form-control-sm item-name" placeholder="Nama barang..." required>
                </td>
                <td>
                    <input type="number" step="any" min="0" name="items[${index}][qty]" class="form-control form-control-sm text-end item-qty" value="1" required>
                </td>
                <td>
                    <input type="text" name="items[${index}][unit]" class="form-control form-control-sm text-center item-unit" value="ROL">
                </td>
                <td>
                    <input type="number" step="any" min="0" name="items[${index}][unit_price]" class="form-control form-control-sm text-end item-price" value="0" required>
                </td>
                <td>
                    <input type="number" step="any" min="0" max="100" name="items[${index}][discount1]" class="form-control form-control-sm text-end item-d1" value="0">
                </td>
                <td>
                    <input type="number" step="any" min="0" max="100" name="items[${index}][discount2]" class="form-control form-control-sm text-end item-d2" value="0">
                </td>
                <td>
                    <input type="number" step="any" name="items[${index}][subtotal]" class="form-control form-control-sm text-end item-subtotal" value="0">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger p-1 btn-del-row" title="Hapus"><i class="feather icon-trash-2"></i></button>
                </td>
            </tr>
        `;
        $('#fakturItemsBody').append(rowHtml);
        recalculateFakturTotals();
    });

    // Hapus baris barang
    $(document).on('click', '.btn-del-row', function() {
        if ($('#fakturItemsBody .faktur-item-row').length > 1) {
            $(this).closest('tr').remove();
            recalculateFakturTotals();
        } else {
            alert('Minimal satu baris barang harus ada.');
        }
    });

    // Handler pilihan target type pada Modal Pemindahan Transaksi (JS ⇄ SJB)
    $(document).on('change', '#transferTargetTypeSelect', function() {
        var val = $(this).val();
        if (val === 'sjb_pajak') {
            $('#transferFakturNumberGroup').slideDown(150);
            $('#transferTaxNotice').html('<i class="feather icon-info me-1"></i> Transaksi akan dikenakan <strong>PPN 11%</strong> dan dialokasikan nomor Faktur Pajak resmi.');
        } else if (val === 'sjb_non_pajak') {
            $('#transferFakturNumberGroup').slideUp(150);
            $('#transferTaxNotice').html('<i class="feather icon-info me-1"></i> Transaksi akan dipindahkan ke <strong>SJB Non Pajak</strong> (tanpa PPN).');
        } else if (val === 'js') {
            $('#transferFakturNumberGroup').slideUp(150);
            $('#transferTaxNotice').html('<i class="feather icon-info me-1"></i> Transaksi akan dipindahkan ke <strong>JS (Jaya Sakti)</strong> (tanpa PPN).');
        } else {
            $('#transferFakturNumberGroup').slideUp(150);
            $('#transferTaxNotice').text('');
        }
    });

    // Sinkronisasi otomatis No. Faktur dan No. Reff pada Modal Sesuaikan Faktur
    $(document).on('input change', '#fakturInvoiceNumberInput', function() {
        $('#fakturPoNumberInput').val($(this).val());
    });

    // Hitung awal saat modal dibuka (dukung show.bs.modal dan shown.bs.modal)
    $('#editFakturModal').on('show.bs.modal shown.bs.modal', function() {
        if (!$('#fakturTerbilangInput').val() || $('#fakturTerbilangInput').val() === 'Nol Rupiah') {
            recalculateFakturTotals();
        }
    });

    // Intercept Ctrl+P / Cmd+P on this page so the clean invoice is printed directly, not the webpage UI
    @if($invoice)
    $(document).on('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.keyCode === 80)) {
            e.preventDefault();
            if ($('#editFakturModal').hasClass('show')) {
                $('#faktur-action').val('print_html');
                $('#formEditFaktur').submit();
            } else {
                window.open("{{ route('sales-finance.invoices.pdf', $invoice) }}?action=print_html", "_blank");
            }
        }
    });
    @endif
});
</script>
@endpush
