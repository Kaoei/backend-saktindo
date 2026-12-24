@extends('layouts.dashboard', [
    'title' => 'Sales & Finance',
    'pageTitle' => 'Sales & Finance Flow',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Sales & Finance</li>',
])

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')

@php
    /*
    |--------------------------------------------------------------------------
    | NORMALISASI INVOICE
    |--------------------------------------------------------------------------
    */

    $allInvoices = collect();

    foreach ($orders as $order) {
        $collection = collect($order->invoices_collection ?? []);

        foreach ($collection as $inv) {
            if ($inv) {
                $allInvoices->push($inv);
            }
        }

        if ($order->invoice_record) {
            $allInvoices->push($order->invoice_record);
        }
    }

    $allInvoices = $allInvoices
        ->filter()
        ->unique('id')
        ->values();


    /*
    |--------------------------------------------------------------------------
    | CARI INVOICE GABUNGAN
    |--------------------------------------------------------------------------
    */

    $combinedInvoices = $allInvoices->filter(function ($invoice) {
        $type = strtolower(trim((string) ($invoice->invoice_type ?? '')));

        return in_array($type, [
            'gabungan',
            'combined',
            'combination',
            'merge',
            'merged',
        ], true);
    })->values();


    /*
    |--------------------------------------------------------------------------
    | INVOICE YANG AKAN DITAMPILKAN
    |
    | Jika ada invoice gabungan, invoice normal yang berhubungan
    | dengan merge tidak dihitung lagi sebagai invoice outstanding.
    |--------------------------------------------------------------------------
    */

    $displayInvoices = collect();

    foreach ($orders as $order) {

        $orderInvoices = collect($order->invoices_collection ?? [])
            ->filter();

        if ($order->invoice_record) {
            $orderInvoices->push($order->invoice_record);
        }

        $orderInvoices = $orderInvoices
            ->unique('id')
            ->values();

        $combined = $orderInvoices->first(function ($invoice) {
            $type = strtolower(trim((string) ($invoice->invoice_type ?? '')));

            return in_array($type, [
                'gabungan',
                'combined',
                'combination',
                'merge',
                'merged',
            ], true);
        });

        if ($combined) {
            $displayInvoices->push($combined);
            continue;
        }

        $normal = $orderInvoices->first(function ($invoice) {
            $type = strtolower(trim((string) ($invoice->invoice_type ?? '')));

            return !in_array($type, [
                'gabungan',
                'combined',
                'combination',
                'merge',
                'merged',
            ], true);
        });

        if ($normal) {
            $displayInvoices->push($normal);
        }
    }

    $displayInvoices = $displayInvoices
        ->filter()
        ->unique('id')
        ->values();


    /*
    |--------------------------------------------------------------------------
    | INVOICE OUTSTANDING
    |--------------------------------------------------------------------------
    */

    $outstandingInvoices = $displayInvoices->filter(function ($invoice) {
        return strtolower(trim((string) ($invoice->status ?? ''))) === 'outstanding';
    });


    /*
    |--------------------------------------------------------------------------
    | TOTAL OUTSTANDING
    |--------------------------------------------------------------------------
    */

    $outstanding = $outstandingInvoices->sum(function ($invoice) {
        return (float) ($invoice->outstanding_amount ?? 0);
    });


    /*
    |--------------------------------------------------------------------------
    | TOTAL SALES ORDER
    |
    | Untuk dashboard, invoice gabungan dihitung sebagai satu transaksi
    | dan tidak menyebabkan invoice/order gabungan dihitung berulang.
    |--------------------------------------------------------------------------
    */

    $totalSalesOrder = $orders
        ->filter()
        ->count();


    /*
    |--------------------------------------------------------------------------
    | PENDING STOCK
    |--------------------------------------------------------------------------
    */

    $pendingStock = $orders
        ->where('stock_status', 'pending')
        ->count();

@endphp


<div class="row mt-3">
    <div class="col-md-3 col-sm-6">
        <div class="card">
            <div class="card-body">
                <div class="text-muted small">Total Sales Order</div>
                <h3 class="mb-0">{{ $totalSalesOrder }}</h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-sm-6">
        <div class="card">
            <div class="card-body">
                <div class="text-muted small">Pending Stock</div>
                <h3 class="mb-0">{{ $pendingStock }}</h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-sm-6">
        <div class="card">
            <div class="card-body">
                <div class="text-muted small">Invoice Outstanding</div>
                <h3 class="mb-0">{{ $outstandingInvoices->count() }}</h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-sm-6">
        <div class="card">
            <div class="card-body">
                <div class="text-muted small">Outstanding</div>
                <h5 class="mb-0">
                    Rp {{ number_format($outstanding, 0, ',', '.') }}
                </h5>
            </div>
        </div>
    </div>
</div>


@if(auth()->user()?->hasPermission('sales_finance.create'))

<form
    method="POST"
    action="{{ route('sales-finance.invoice.consolidate') }}"
    class="card shadow-sm border-0 mb-4"
    style="border-radius: 10px; overflow: hidden;"
>
    @csrf

    <div class="card-header bg-white py-3 border-bottom">
        <h5 class="mb-1 fw-bold text-dark d-flex align-items-center">
            <i class="feather icon-layers text-primary me-2 fs-5"></i>
            Invoice Gabungan Bulanan
        </h5>

        <small class="text-muted">
            Gabungkan beberapa Sales Order dari customer yang sama dalam satu periode transaksi.
        </small>
    </div>

    <div class="card-body p-4 bg-light">

        <div class="row g-3">

            <div class="col-lg-3 col-md-6">
                <label class="form-label fw-bold text-secondary small">
                    Customer
                </label>

                <select
                    name="customer_id"
                    class="form-select bg-white"
                    required
                >
                    <option value="">-- Pilih Customer --</option>

                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}">
                            {{ $customer->nama_customer }}
                        </option>
                    @endforeach
                </select>
            </div>


            <div class="col-lg-2 col-md-6">
                <label class="form-label fw-bold text-secondary small">
                    Periode Awal
                </label>

                <input
                    type="date"
                    name="period_start"
                    class="form-control bg-white"
                    value="{{ now()->startOfMonth()->toDateString() }}"
                    required
                >
            </div>


            <div class="col-lg-2 col-md-6">
                <label class="form-label fw-bold text-secondary small">
                    Periode Akhir
                </label>

                <input
                    type="date"
                    name="period_end"
                    class="form-control bg-white"
                    value="{{ now()->endOfMonth()->toDateString() }}"
                    required
                >
            </div>


            <div class="col-lg-2 col-md-6">
                <label class="form-label fw-bold text-secondary small">
                    Jenis Faktur
                </label>

                <select
                    name="tax_type"
                    class="form-select bg-white"
                    required
                >
                    <option value="js">JS</option>
                    <option value="sjb_non_pajak">SJB Non Pajak</option>
                    <option value="sjb_pajak">SJB Pajak</option>
                </select>
            </div>


            <div class="col-lg-3 col-md-6">
                <label class="form-label fw-bold text-secondary small">
                    Tanggal Invoice
                </label>

                <input
                    type="date"
                    name="invoice_date"
                    class="form-control bg-white"
                    value="{{ now()->toDateString() }}"
                    required
                >
            </div>

            <input
                type="date"
                name="due_date"
                class="form-control d-none"
            >

        </div>

    </div>


    <div class="card-footer bg-white py-3 px-4 text-end border-top">

        <button
            type="submit"
            class="btn btn-success px-4 py-2 rounded-pill shadow-sm fw-semibold"
        >
            <i class="feather icon-plus-circle me-1"></i>
            Buat Invoice Gabungan
        </button>

    </div>

</form>

@endif


<div class="row">

    <div class="col-12">

        <div class="card">

            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">

                <div class="d-flex flex-wrap align-items-center gap-3">
                    <h5 class="mb-0">
                        {{ $pageScopeTitle ?? 'Follow Up Sales' }}
                    </h5>
                    <div class="btn-group btn-group-sm" role="group">
                        <a href="{{ route('sales-finance.index') }}" class="btn {{ ($scope ?? 'draft') === 'draft' ? 'btn-primary' : 'btn-outline-primary' }}">Order Draft</a>
                        <a href="{{ route('sales-finance.invoices.js') }}" class="btn {{ ($scope ?? '') === 'js' ? 'btn-primary' : 'btn-outline-primary' }}">Invoice JS</a>
                        <a href="{{ route('sales-finance.invoices.sjb') }}" class="btn {{ ($scope ?? '') === 'sjb' ? 'btn-primary' : 'btn-outline-primary' }}">Invoice SJB</a>
                        <a href="{{ route('sales-finance.invoices.nearby') }}" class="btn {{ ($scope ?? '') === 'nearby' ? 'btn-primary' : 'btn-outline-primary' }}">Invoice Nearby</a>
                    </div>
                    <form method="GET" action="{{ url()->current() }}" class="d-inline-flex align-items-center gap-1">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" title="Filter Status Order">
                            <option value="all" @selected(($activeStatus ?? 'all') === 'all')>{{ ($scope ?? 'draft') === 'draft' ? 'Semua Status' : 'Invoiced & Completed' }}</option>
                            <option value="draft" @selected(($activeStatus ?? '') === 'draft')>Draft Saja</option>
                            <option value="invoiced" @selected(($activeStatus ?? '') === 'invoiced')>Invoiced Saja</option>
                            <option value="completed" @selected(($activeStatus ?? '') === 'completed')>Completed Saja</option>
                        </select>
                    </form>
                </div>


                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button
                        type="button"
                        id="btn-print-selected-invoices"
                        class="btn btn-outline-dark fw-semibold"
                        disabled
                        title="{{ ($scope ?? 'draft') === 'draft' ? 'Cetak semua Order Draft yang dicentang' : 'Cetak semua invoice yang dicentang' }}"
                    >
                        <i class="feather icon-printer me-1"></i>
                        {{ ($scope ?? 'draft') === 'draft' ? 'Print Draft Terpilih' : 'Print Terpilih' }} (<span id="selected-print-count">0</span>)
                    </button>

                    @if(($scope ?? '') === 'js' && auth()->user()?->hasPermission('sales_finance.edit'))
                        <button
                            type="button"
                            id="btn-open-transfer-merge-sjb"
                            class="btn btn-warning text-dark fw-semibold"
                            data-bs-toggle="modal"
                            data-bs-target="#transferMergeJsToSjbModal"
                            data-toggle="modal"
                            data-target="#transferMergeJsToSjbModal"
                            disabled
                        >
                            <i class="feather icon-repeat me-1"></i>
                            Pindah &amp; Gabung ke SJB (<span id="selected-js-count">0</span>)
                        </button>
                    @endif

                    @if(($scope ?? '') === 'nearby' && auth()->user()?->hasPermission('sales_finance.edit'))
                        <button
                            type="button"
                            id="btn-open-merge-nearby"
                            class="btn btn-success text-white fw-semibold"
                            data-bs-toggle="modal"
                            data-bs-target="#mergeNearbyModal"
                            data-toggle="modal"
                            data-target="#mergeNearbyModal"
                            disabled
                        >
                            <i class="feather icon-layers me-1"></i>
                            Gabung TT Nearby Terpilih (<span id="selected-nearby-count">0</span>)
                        </button>
                    @endif

                    @if(auth()->user()?->hasPermission('sales_finance.create'))

                        <a
                            href="{{ ($scope ?? '') === 'nearby' ? route('sales-finance.create', ['sales_type' => 'nearby_store']) : route('sales-finance.create') }}"
                            class="btn btn-primary"
                        >
                            <i class="material-icons-two-tone text-white">
                                add_shopping_cart
                            </i>

                            {{ ($scope ?? '') === 'nearby' ? 'Input TT Nearby' : 'Input SO' }}
                        </a>

                    @endif
                </div>

            </div>


            <div class="card-body">

                @if(session('status'))

                    <div
                        class="alert alert-success alert-dismissible fade show"
                        role="alert"
                    >
                        {{ session('status') }}

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                        ></button>
                    </div>

                @endif

                @if(session('error'))

                    <div
                        class="alert alert-danger alert-dismissible fade show"
                        role="alert"
                    >
                        {{ session('error') }}

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                        ></button>
                    </div>

                @endif

                @if($errors->any())

                    <div
                        class="alert alert-danger alert-dismissible fade show"
                        role="alert"
                    >
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                        ></button>
                    </div>

                @endif


                <div class="table-responsive">

                    <table
                        id="sales-finance-table"
                        class="table table-hover m-b-0"
                    >

                        <thead>

                            <tr>

                                <th class="text-center" style="width: 36px;">
                                    <input
                                        type="checkbox"
                                        id="select-all-js-invoices"
                                        class="form-check-input"
                                        title="Pilih semua invoice"
                                    >
                                </th>

                                <th>Sales Order</th>

                                <th>Customer</th>

                                <th>Keterangan Barang</th>

                                <th>PO</th>

                                <th>Status Order</th>

                                <th>Stok</th>

                                <th>Invoice</th>

                                <th class="text-end">
                                    Total
                                </th>

                                <th class="text-end">
                                    Action
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                        @forelse($orders as $order)

                            @php

                                /*
                                |--------------------------------------------------------------------------
                                | AMBIL SEMUA INVOICE MILIK ORDER
                                |--------------------------------------------------------------------------
                                */

                                $orderInvoices = collect(
                                    $order->invoices_collection ?? []
                                )->filter();

                                if ($order->invoice_record) {
                                    $orderInvoices->push(
                                        $order->invoice_record
                                    );
                                }

                                $orderInvoices = $orderInvoices
                                    ->unique('id')
                                    ->values();


                                /*
                                |--------------------------------------------------------------------------
                                | CARI INVOICE GABUNGAN
                                |--------------------------------------------------------------------------
                                */

                                $combinedInvoice = $orderInvoices->first(
                                    function ($inv) {

                                        $type = strtolower(
                                            trim(
                                                (string) (
                                                    $inv->invoice_type ?? ''
                                                )
                                            )
                                        );

                                        return in_array(
                                            $type,
                                            [
                                                'gabungan',
                                                'combined',
                                                'combination',
                                                'merge',
                                                'merged',
                                            ],
                                            true
                                        );
                                    }
                                );


                                /*
                                |--------------------------------------------------------------------------
                                | INVOICE NORMAL
                                |--------------------------------------------------------------------------
                                */

                                $normalInvoice = $orderInvoices->first(
                                    function ($inv) {

                                        $type = strtolower(
                                            trim(
                                                (string) (
                                                    $inv->invoice_type ?? ''
                                                )
                                            )
                                        );

                                        return !in_array(
                                            $type,
                                            [
                                                'gabungan',
                                                'combined',
                                                'combination',
                                                'merge',
                                                'merged',
                                            ],
                                            true
                                        );
                                    }
                                );


                                /*
                                |--------------------------------------------------------------------------
                                | PRIORITASKAN INVOICE GABUNGAN
                                |--------------------------------------------------------------------------
                                */

                                $invoice = $combinedInvoice ?: $normalInvoice;


                                /*
                                |--------------------------------------------------------------------------
                                | CEK APAKAH ORDER DIALIHKAN KE MERGE
                                |--------------------------------------------------------------------------
                                */

                                $isRedirectedToCombined =
                                    $combinedInvoice &&
                                    $normalInvoice &&
                                    $combinedInvoice->id !== $normalInvoice->id;


                            @endphp


                            <tr>

                                @php
                                    $canSelectInvoice = $invoice
                                        && ($invoice->status !== 'cancelled')
                                        && empty($invoice->merged_into_invoice_id);
                                    $isNearbyOrder = ($order->sales_type === 'nearby_store');
                                @endphp
                                <td class="align-middle text-center">
                                    @if($canSelectInvoice)
                                        <input
                                            type="checkbox"
                                            class="form-check-input js-invoice-checkbox"
                                            value="{{ $invoice->id }}"
                                            data-tax-type="{{ $invoice->tax_type }}"
                                            data-invoice-number="{{ $invoice->invoice_number }}"
                                            data-customer-id="{{ $order->customer_id }}"
                                            data-customer-name="{{ $order->customer_name }}"
                                            data-subtotal="{{ (float) $invoice->subtotal }}"
                                            data-grand-total="{{ (float) $invoice->grand_total }}"
                                            data-print-url="{{ route('finance.invoices.print', ['invoice' => $invoice->id, 'mode' => 'html']) }}"
                                            aria-label="Pilih Invoice {{ $invoice->invoice_number }}"
                                        >
                                    @else
                                        <input
                                            type="checkbox"
                                            class="form-check-input js-invoice-checkbox"
                                            value="DRAFT-{{ $order->id }}"
                                            data-tax-type="draft"
                                            data-is-draft="1"
                                            data-order-id="{{ $order->id }}"
                                            data-invoice-number="{{ $order->id }}"
                                            data-customer-id="{{ $order->customer_id }}"
                                            data-customer-name="{{ $order->customer_name }}"
                                            data-subtotal="{{ (float) $order->subtotal }}"
                                            data-grand-total="{{ (float) $order->grand_total }}"
                                            data-print-url="{{ route('sales-finance.draft.print', $order->id) }}"
                                            aria-label="Pilih Draft {{ $order->id }}"
                                        >
                                    @endif
                                </td>

                                <td class="align-middle">

                                    <span class="badge bg-light-secondary font-monospace">
                                        {{ $order->id }}
                                    </span>
                                    @if($order->creator)
                                        <small class="text-muted d-block mt-1">
                                            Input: <span class="fw-semibold text-dark">{{ $order->creator->name }}</span>
                                        </small>
                                    @endif

                                </td>


                                <td class="align-middle">

                                    {{ $order->customer_name }}

                                </td>


                                <td class="align-middle">

                                    @php
                                        $soItems = $order->items;
                                        $firstItem = $soItems->first();
                                    @endphp
                                    @if($firstItem)
                                        <div class="fw-semibold text-dark small" title="{{ $firstItem->product_name }}">
                                            {{ \Illuminate\Support\Str::limit($firstItem->product_name, 35) }}
                                        </div>
                                        <small class="text-muted d-block">
                                            {{ number_format($firstItem->quantity) }} {{ $firstItem->unit ?? 'pcs' }}
                                            @if($soItems->count() > 1)
                                                <span class="badge bg-light text-primary border ms-1">+{{ $soItems->count() - 1 }} item lainnya</span>
                                            @endif
                                        </small>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif

                                </td>


                                <td class="align-middle">

                                    {{ $order->customer_po_number }}

                                    <div class="small text-muted">

                                        {{
                                            optional($order->po_date)->format('d M Y')
                                            ?: '-'
                                        }}

                                    </div>

                                </td>


                                <td class="align-middle">

                                    <span class="badge bg-light-primary">

                                        {{
                                            str_replace(
                                                '_',
                                                ' ',
                                                ucfirst(
                                                    $order->order_status
                                                )
                                            )
                                        }}

                                    </span>

                                </td>


                                <td class="align-middle">

                                    <span
                                        class="badge {{
                                            $order->stock_status === 'pending'
                                                ? 'bg-light-warning'
                                                : (
                                                    $order->stock_status === 'available'
                                                        ? 'bg-light-success'
                                                        : 'bg-light-secondary'
                                                )
                                        }}"
                                    >

                                        {{
                                            str_replace(
                                                '_',
                                                ' ',
                                                ucfirst(
                                                    $order->stock_status
                                                )
                                            )
                                        }}

                                    </span>


                                    @if($order->warehouse_task_reference)

                                        <div class="small text-muted">

                                            {{ $order->warehouse_task_reference }}

                                        </div>

                                    @endif

                                </td>


                                {{-- ========================================================= --}}
                                {{-- INVOICE --}}
                                {{-- ========================================================= --}}

                                <td class="align-middle">

                                    @if($isRedirectedToCombined)

                                        {{-- INVOICE NORMAL SUDAH DIALIHKAN KE MERGE --}}

                                        <div class="d-flex flex-column">

                                            <span
                                                class="badge bg-light-warning text-warning mb-1"
                                                style="width: fit-content;"
                                            >
                                                Dialihkan ke Invoice Gabungan
                                            </span>


                                            <a
                                                href="{{ route('sales-finance.show', $order) }}"
                                                class="fw-semibold text-primary"
                                            >
                                                {{ $combinedInvoice->invoice_number }}
                                            </a>


                                            <div class="small text-muted">

                                                Gabungan /
                                                {{
                                                    ucfirst(
                                                        $combinedInvoice->status
                                                    )
                                                }}

                                            </div>


                                            @if($combinedInvoice->warehouseTask)

                                                <div class="small text-muted">

                                                    Task:
                                                    {{
                                                        $combinedInvoice
                                                            ->warehouseTask
                                                            ->id
                                                    }}

                                                    /

                                                    {{
                                                        ucfirst(
                                                            $combinedInvoice
                                                                ->warehouseTask
                                                                ->status
                                                        )
                                                    }}

                                                </div>

                                            @endif

                                        </div>


                                    @elseif($combinedInvoice)

                                        {{-- INVOICE GABUNGAN --}}

                                        <div class="d-flex flex-column">

                                            <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                                <span
                                                    class="badge bg-light-success text-success"
                                                    style="width: fit-content;"
                                                >
                                                    Invoice Gabungan
                                                </span>
                                                <span class="badge {{ str_starts_with((string) $combinedInvoice->tax_type, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}" style="font-size: 9px;">
                                                    {{ strtoupper(str_replace('_', ' ', (string) $combinedInvoice->tax_type)) }}
                                                </span>
                                                @if($combinedInvoice->is_revised)
                                                    <span
                                                        class="badge bg-warning text-dark"
                                                        style="font-size: 10px;"
                                                        title="Diubah {{ $combinedInvoice->revised_at ? $combinedInvoice->revised_at->format('d/m/Y H:i') : '' }} oleh {{ $combinedInvoice->revised_by ?? 'Admin' }}{{ $combinedInvoice->revision_note ? ' — ' . $combinedInvoice->revision_note : '' }}"
                                                    >
                                                        Sudah Diubah{{ ($combinedInvoice->revision_count ?? 0) > 1 ? ' (' . $combinedInvoice->revision_count . 'x)' : '' }}
                                                    </span>
                                                @endif
                                            </div>

                                            @if(!empty($combinedInvoice->transferred_from_display))
                                                <span class="badge bg-light-warning text-dark mb-1" style="font-size: 10px; width: fit-content;" title="Pindahan &amp; gabungan dari: {{ $combinedInvoice->transferred_from_display }}">
                                                    <i class="feather icon-repeat me-1"></i>Dari JS: {{ \Illuminate\Support\Str::limit($combinedInvoice->transferred_from_display, 38) }}
                                                </span>
                                            @endif


                                            <a
                                                href="{{ route('sales-finance.show', $order) }}"
                                                class="fw-semibold text-primary"
                                            >
                                                {{ $combinedInvoice->invoice_number }}
                                            </a>


                                            <div class="small text-muted">

                                                Gabungan /
                                                {{
                                                    ucfirst(
                                                        $combinedInvoice->status
                                                    )
                                                }}

                                            </div>


                                            @if($combinedInvoice->warehouseTask)

                                                <div class="small text-muted">

                                                    Task:
                                                    {{
                                                        $combinedInvoice
                                                            ->warehouseTask
                                                            ->id
                                                    }}

                                                    /

                                                    {{
                                                        ucfirst(
                                                            $combinedInvoice
                                                                ->warehouseTask
                                                                ->status
                                                        )
                                                    }}

                                                </div>

                                            @endif

                                        </div>


                                    @elseif($normalInvoice)

                                        {{-- INVOICE NORMAL --}}

                                        @if(!empty($normalInvoice->transferred_from_invoice_number))
                                            <span class="badge bg-light-warning text-dark mb-1" style="font-size: 10px;" title="Hasil pemindahan dari {{ $normalInvoice->transferred_from_invoice_number }}">
                                                <i class="feather icon-repeat me-1"></i>Pindahan dari {{ $normalInvoice->transferred_from_invoice_number }}
                                            </span>
                                        @elseif(!empty($normalInvoice->transferred_to_invoice_number))
                                            <span class="badge bg-light-secondary text-muted mb-1" style="font-size: 10px;" title="Telah dipindahkan ke {{ $normalInvoice->transferred_to_invoice_number }}">
                                                <i class="feather icon-arrow-right me-1"></i>Dialihkan ke {{ $normalInvoice->transferred_to_invoice_number }}
                                            </span>
                                        @endif

                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <a
                                                href="{{ route('sales-finance.show', $order) }}"
                                                class="fw-semibold text-primary"
                                            >
                                                {{ $normalInvoice->invoice_number }}
                                            </a>
                                            <span class="badge {{ str_starts_with($normalInvoice->tax_type, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}" style="font-size: 9px;">
                                                {{ $isNearbyOrder
                                                    ? ($normalInvoice->tax_type === 'sjb_pajak' ? 'NEARBY PAJAK' : 'NEARBY NON PAJAK')
                                                    : strtoupper(str_replace('_', ' ', $normalInvoice->tax_type))
                                                }}
                                            </span>
                                            @if($normalInvoice->is_revised)
                                                <span
                                                    class="badge bg-warning text-dark"
                                                    style="font-size: 10px;"
                                                    title="Diubah {{ $normalInvoice->revised_at ? $normalInvoice->revised_at->format('d/m/Y H:i') : '' }} oleh {{ $normalInvoice->revised_by ?? 'Admin' }}{{ $normalInvoice->revision_note ? ' — ' . $normalInvoice->revision_note : '' }}"
                                                >
                                                    Sudah Diubah{{ ($normalInvoice->revision_count ?? 0) > 1 ? ' (' . $normalInvoice->revision_count . 'x)' : '' }}
                                                </span>
                                            @endif
                                        </div>


                                        <div class="small text-muted">

                                            {{
                                                ucfirst(
                                                    $normalInvoice->invoice_type
                                                )
                                            }}

                                            /

                                            <span class="{{ $normalInvoice->status === 'paid' ? 'text-success fw-semibold' : ($normalInvoice->status === 'outstanding' ? 'text-warning-emphasis fw-semibold' : '') }}">
                                                {{
                                                    ucfirst(
                                                        $normalInvoice->status
                                                    )
                                                }}
                                            </span>
                                            @php
                                                $latestPayMethod = $normalInvoice->payments?->last()?->method;
                                                $payMethodLabels = [
                                                    'cash' => 'Cash',
                                                    'transfer_bank' => 'Transfer Bank',
                                                    'qris' => 'QRIS',
                                                    'giro' => 'Giro',
                                                ];
                                            @endphp
                                            @if($normalInvoice->status === 'paid' && $latestPayMethod)
                                                <span class="badge bg-light text-success border ms-1" style="font-size: 10px;">
                                                    {{ $payMethodLabels[$latestPayMethod] ?? strtoupper(str_replace('_', ' ', $latestPayMethod)) }}
                                                </span>
                                            @elseif($normalInvoice->status !== 'paid' && $normalInvoice->status !== 'cancelled' && (float) $normalInvoice->outstanding_amount > 0 && !auth()->user()?->canConfirmPayment())
                                                <div class="text-warning-emphasis" style="font-size: 11px;">
                                                    Menunggu konfirmasi Finance
                                                </div>
                                            @endif

                                        </div>


                                        @if($normalInvoice->warehouseTask)

                                            <div class="small text-muted">

                                                Task:
                                                {{
                                                    $normalInvoice
                                                        ->warehouseTask
                                                        ->id
                                                }}

                                                /

                                                {{
                                                    ucfirst(
                                                        $normalInvoice
                                                            ->warehouseTask
                                                            ->status
                                                    )
                                                }}

                                            </div>

                                        @endif


                                    @else

                                        <span class="text-muted">
                                            Belum ada
                                        </span>

                                    @endif

                                </td>


                                <td class="align-middle text-end">

                                    Rp
                                    {{
                                        number_format(
                                            (float) $order->grand_total,
                                            0,
                                            ',',
                                            '.'
                                        )
                                    }}

                                </td>


                                <td class="align-middle text-end">

                                    @php
                                        $canQuickConfirmPayment = $invoice
                                            && auth()->user()?->canConfirmPayment()
                                            && $invoice->status !== 'paid'
                                            && $invoice->status !== 'cancelled'
                                            && empty($invoice->merged_into_invoice_id)
                                            && (float) $invoice->outstanding_amount > 0;
                                    @endphp

                                    <div class="d-inline-flex align-items-center justify-content-end gap-2">
                                        @if($canQuickConfirmPayment)
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-success text-white fw-semibold btn-sf-confirm-payment"
                                                data-id="{{ $invoice->id }}"
                                                data-number="{{ $invoice->invoice_number }}"
                                                data-customer="{{ $order->customer_name ?? '-' }}"
                                                data-tax-type="{{ $invoice->tax_type }}"
                                                data-outstanding="{{ (float) $invoice->outstanding_amount }}"
                                                data-action="{{ route('finance.payment.store', $invoice->id) }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#sfConfirmPaymentModal"
                                                data-toggle="modal"
                                                data-target="#sfConfirmPaymentModal"
                                                title="Konfirmasi Pembayaran Finance"
                                            >
                                                <i class="feather icon-check-circle me-1"></i>Konfirmasi Bayar
                                            </button>
                                        @endif

                                        <a
                                            href="{{ route('sales-finance.show', $order) }}"
                                            class="text-primary"
                                            title="Detail"
                                        >

                                            <i class="feather icon-eye f-16 text-primary"></i>

                                        </a>


                                        @php
                                            $isOrderInvoiced = in_array($order->order_status, ['invoiced', 'completed'], true) || !empty($order->invoice_id);
                                            $isSuperAdminUser = (bool) auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN);
                                            $canEditThisOrder = $isOrderInvoiced
                                                ? $isSuperAdminUser
                                                : (bool) auth()->user()?->hasPermission('sales_finance.edit');
                                        @endphp

                                        @if($canEditThisOrder)

                                            <a
                                                href="{{ route('sales-finance.edit', $order) }}"
                                                class="text-success"
                                                title="Edit"
                                            >

                                                <i class="feather icon-edit f-16 text-success"></i>

                                            </a>

                                        @endif
                                    </div>

                                </td>

                            </tr>

                        @empty

                        @endforelse

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>

@if(($scope ?? '') === 'js' && auth()->user()?->hasPermission('sales_finance.edit'))
<!-- Modal Pindah & Gabung Invoice JS ke SJB -->
<div class="modal fade" id="transferMergeJsToSjbModal" tabindex="-1" aria-labelledby="transferMergeJsToSjbModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('sales-finance.invoices.transfer-merge-js-to-sjb') }}" id="formTransferMergeJsToSjb" class="modal-content">
            @csrf
            <div id="transfer-merge-hidden-inputs"></div>

            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-semibold" id="transferMergeJsToSjbModalLabel">
                    <i class="feather icon-repeat me-2"></i>Pindah &amp; Gabung Invoice JS ke SJB
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="alert alert-light border mb-3">
                    <div class="fw-semibold text-dark mb-1">Invoice JS Terpilih (<span id="modal-js-count">0</span>)</div>
                    <div id="modal-js-list" class="small text-secondary">Belum ada invoice dipilih.</div>
                    <div class="d-flex flex-wrap gap-3 mt-2 pt-2 border-top small">
                        <div>Subtotal Gabungan: <strong id="modal-js-subtotal">Rp 0</strong></div>
                        <div id="modal-js-ppn-wrap">PPN 11%: <strong id="modal-js-ppn">Rp 0</strong></div>
                        <div>Estimasi Total SJB: <strong class="text-primary" id="modal-js-grandtotal">Rp 0</strong></div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="transfer-target-type" class="form-label fw-semibold">Jenis SJB Tujuan <span class="text-danger">*</span></label>
                        <select name="target_type" id="transfer-target-type" class="form-select" required>
                            <option value="sjb_pajak">SJB Pajak (PPN 11%)</option>
                            <option value="sjb_non_pajak">SJB Non Pajak (0%)</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="transfer-customer-id" class="form-label fw-semibold">Customer pada Invoice SJB</label>
                        <select name="customer_id" id="transfer-customer-id" class="form-select">
                            <option value="">-- Ikuti Customer Invoice Pertama --</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}">{{ $customer->nama_customer }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">Admin bebas memilih customer tujuan jika menggabungkan lintas customer.</small>
                    </div>

                    <div class="col-md-4">
                        <label for="transfer-invoice-date" class="form-label fw-semibold">Tanggal Invoice SJB <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_date" id="transfer-invoice-date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>

                    <div class="col-md-4">
                        <label for="transfer-due-date" class="form-label fw-semibold">Jatuh Tempo (Opsional)</label>
                        <input type="date" name="due_date" id="transfer-due-date" class="form-control">
                    </div>

                    <div class="col-md-4" id="transfer-faktur-group">
                        <label for="transfer-faktur-number" class="form-label fw-semibold">No. Faktur Pajak</label>
                        <input type="text" name="faktur_number" id="transfer-faktur-number" class="form-control" placeholder="Otomatis jika dikosongkan">
                    </div>

                    <div class="col-12">
                        <label for="transfer-reason" class="form-label fw-semibold">Alasan Pemindahan &amp; Penggabungan <span class="text-danger">*</span></label>
                        <textarea name="reason" id="transfer-reason" class="form-control" rows="2" minlength="5" required placeholder="Contoh: Penggabungan beberapa tagihan JS ke SJB untuk penagihan & pelunasan Finance"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" id="btn-submit-transfer-merge-sjb" class="btn btn-primary fw-semibold">
                    <i class="feather icon-check-circle me-1"></i>Pindah &amp; Gabung ke SJB
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@if(($scope ?? '') === 'nearby' && auth()->user()?->hasPermission('sales_finance.edit'))
<div class="modal fade" id="mergeNearbyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('sales-finance.invoices.merge-nearby') }}" class="modal-content">
            @csrf
            <div id="merge-nearby-hidden-inputs"></div>
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title text-white fw-semibold">
                    <i class="feather icon-layers me-1"></i> Gabung TT Nearby Terpilih (<span id="modal-nearby-count">0</span> Transaksi)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border mb-3">
                    <div class="fw-semibold text-dark mb-1">Daftar TT Nearby yang Dipilih (Hanya yang Dicentang):</div>
                    <div id="modal-nearby-list" class="small text-secondary">Belum ada TT Nearby dipilih.</div>
                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                        <span class="fw-semibold">Total Subtotal Gabungan:</span>
                        <span class="fs-6 fw-bold text-success" id="modal-nearby-subtotal">Rp 0</span>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Jenis Invoice Gabungan <span class="text-danger">*</span></label>
                        <select name="target_tax_type" id="nearby-merge-tax-type" class="form-select" required>
                            <option value="sjb_non_pajak" selected>Nearby Non-Pajak (0% — Default)</option>
                            <option value="sjb_pajak">Nearby Pajak (PPN 11%)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Invoice Gabungan <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="col-12" id="nearby-merge-faktur-group" style="display: none;">
                        <label class="form-label fw-semibold">No. Seri Faktur Pajak (Opsional)</label>
                        <input type="text" name="faktur_number" class="form-control" placeholder="Otomatis jika dikosongkan">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Catatan (Opsional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Catatan penggabungan TT Nearby"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success fw-semibold">
                    <i class="feather icon-check-circle me-1"></i> Gabung Menjadi 1 Invoice Nearby
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@if(auth()->user()?->canConfirmPayment())
<!-- Modal Konfirmasi Pembayaran Finance -->
<div class="modal fade" id="sfConfirmPaymentModal" tabindex="-1" aria-labelledby="sfConfirmPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="sfConfirmPaymentForm" action="" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="type" value="ar">
            <input type="hidden" name="id" id="sf-modal-invoice-id" value="">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title text-white fw-semibold" id="sfConfirmPaymentModalLabel">
                    <i class="feather icon-check-circle me-1"></i> Konfirmasi Pembayaran Finance
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 pb-2 border-bottom">
                    <div class="col-6">
                        <div class="small text-muted">No. Invoice</div>
                        <div class="fw-bold text-dark" id="sf-modal-invoice-number">-</div>
                    </div>
                    <div class="col-6">
                        <div class="small text-muted">Customer</div>
                        <div class="fw-bold text-dark" id="sf-modal-customer-name">-</div>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="small text-muted">Sisa Tagihan (Outstanding)</div>
                        <div class="fs-5 fw-bold text-danger" id="sf-modal-outstanding-display">Rp 0</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="sf-modal-payment-date" class="form-label fw-semibold">Tanggal Pembayaran <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="sf-modal-payment-date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>

                <div class="mb-3">
                    <label for="sf-modal-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                    <select name="method" id="sf-modal-payment-method" class="form-select" required>
                        <option value="">-- Pilih Metode Pembayaran --</option>
                        <option value="cash">Tunai / Cash</option>
                        <option value="transfer_bank">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="giro">Giro / Cheque</option>
                    </select>
                </div>

                <div id="sf-modal-giro-fields" class="card bg-light border p-3 mb-3" style="display: none;">
                    <div class="fw-bold text-primary small mb-2">Detail Warkat Giro</div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label for="sf-modal-giro-bank" class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
                            <input type="text" name="bank_name" id="sf-modal-giro-bank" class="form-control form-control-sm" placeholder="Contoh: BCA / Mandiri">
                        </div>
                        <div class="col-md-6">
                            <label for="sf-modal-giro-number" class="form-label small fw-semibold">No. Bilyet Giro <span class="text-danger">*</span></label>
                            <input type="text" name="giro_number" id="sf-modal-giro-number" class="form-control form-control-sm" placeholder="Nomor Bilyet Giro">
                        </div>
                        <div class="col-md-6">
                            <label for="sf-modal-giro-due-date" class="form-label small fw-semibold">Tgl Jatuh Tempo Giro <span class="text-danger">*</span></label>
                            <input type="date" name="giro_due_date" id="sf-modal-giro-due-date" class="form-control form-control-sm" value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                        </div>
                        <div class="col-md-6">
                            <label for="sf-modal-giro-status" class="form-label small fw-semibold">Status Giro</label>
                            <select name="giro_status" id="sf-modal-giro-status" class="form-select form-select-sm">
                                <option value="pending">Pending (Menunggu Jatuh Tempo)</option>
                                <option value="cleared">Cleared (Langsung Cair)</option>
                                <option value="rejected">Rejected (Ditolak)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="sf-modal-receiving-account" class="form-label fw-semibold">Kas / Rekening Penerimaan <span class="text-danger">*</span></label>
                    <select name="receiving_account" id="sf-modal-receiving-account" class="form-select" required>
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
                        <label for="sf-modal-payment-amount" class="form-label fw-semibold mb-0" id="sf-modal-amount-label">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                        <button type="button" id="btn-sf-modal-exact-cash" class="btn btn-xs btn-outline-secondary" style="display: none;">Uang Pas</button>
                    </div>
                    <input type="number" name="amount" id="sf-modal-payment-amount" class="form-control" min="0" step="any" required>
                    <small class="form-text text-muted mt-1" id="sf-modal-cash-hint" style="display: none;">
                        Masukkan uang tunai yang diterima dari customer (contoh: tagihan 30.000, bayar 50.000 &rarr; kembalian 20.000).
                    </small>
                </div>
                <div id="sf-modal-cash-change-box" class="border rounded p-2 mb-3 bg-light" style="display: none;">
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Tagihan Efektif</span>
                        <span class="fw-semibold text-dark" id="sf-cash-net-due">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Uang Tunai Diterima</span>
                        <span class="fw-semibold text-dark" id="sf-cash-received">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Nominal Dibukukan (Pelunasan)</span>
                        <span class="fw-semibold text-primary" id="sf-cash-booked">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                        <span class="fw-bold text-dark" id="sf-cash-change-label">Kembalian</span>
                        <span class="fw-bold fs-6 text-success" id="sf-cash-change-amount">Rp 0</span>
                    </div>
                </div>
                <div class="card bg-light border p-2 mb-3">
                    <div class="fw-semibold small text-dark mb-1">Penghapusan Selisih / Pembulatan (Opsional)</div>
                    <div class="row g-2">
                        <div class="col-6">
                            <select name="rounding_type" id="sf-modal-rounding-type" class="form-select form-select-sm">
                                <option value="none">Tidak Ada Selisih</option>
                                <option value="underpayment">Hapus Sisa Selisih (Write-off)</option>
                                <option value="overpayment">Kelebihan Bayar</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input type="number" name="rounding_amount" id="sf-modal-rounding-amount" class="form-control form-control-sm" min="0" step="any" value="0" placeholder="Nominal selisih">
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="sf-modal-reference" class="form-label fw-semibold">Nomor Referensi (Opsional)</label>
                    <input type="text" name="reference_number" id="sf-modal-reference" class="form-control" placeholder="Contoh: No. Transfer / Bukti Setor">
                </div>

                <div class="mb-0">
                    <label for="sf-modal-notes" class="form-label fw-semibold">Catatan (Opsional)</label>
                    <textarea name="notes" id="sf-modal-notes" class="form-control" rows="2" placeholder="Catatan konfirmasi Finance"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" id="btn-submit-sf-confirm-payment" class="btn btn-success fw-semibold">
                    <i class="feather icon-check me-1"></i> Konfirmasi Pembayaran
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@endsection


@push('scripts')

<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>


<script>

    $(function () {
        $('#sales-finance-table').DataTable({

            pageLength: 10,

            order: [[1, 'desc']],

            language: {
                emptyTable: 'Belum ada data Sales.'
            },

            columnDefs: [
                {
                    orderable: false,
                    searchable: false,
                    targets: [0, 9]
                }
            ]

        });

        const selectedMap = new Map();

        function formatRupiah(num) {
            return 'Rp ' + Math.round(num || 0).toLocaleString('id-ID');
        }

        function refreshSelectionUI() {
            const count = selectedMap.size;
            $('#selected-print-count').text(count);
            $('#btn-print-selected-invoices').prop('disabled', count === 0);

            // Hitung khusus invoice JS untuk modal Pindah & Gabung ke SJB
            let jsCount = 0;
            const $hidden = $('#transfer-merge-hidden-inputs').empty();
            let subtotal = 0;
            const listHtml = [];
            let firstCustomerId = '';

            selectedMap.forEach(function (item, id) {
                if (item.taxType === 'js') {
                    jsCount++;
                    if (!firstCustomerId && item.customerId) {
                        firstCustomerId = item.customerId;
                    }
                    subtotal += item.subtotal;
                    $hidden.append($('<input>', { type: 'hidden', name: 'invoice_ids[]', value: id }));
                    listHtml.push(
                        '<div class="d-flex justify-content-between py-1 border-bottom">' +
                        '<span><strong>' + $('<div>').text(item.number).html() + '</strong> &mdash; ' + $('<div>').text(item.customerName).html() + '</span>' +
                        '<span class="fw-semibold">' + formatRupiah(item.subtotal) + '</span>' +
                        '</div>'
                    );
                }
            });

            if ($('#btn-open-merge-nearby').length) {
                let nearbyCount = 0;
                let nearbySub = 0;
                const nearbyList = [];
                const $nearbyHidden = $('#merge-nearby-hidden-inputs').empty();
                selectedMap.forEach(function (item, id) {
                    if (item.taxType !== 'draft') {
                        nearbyCount++;
                        nearbySub += item.subtotal;
                        $nearbyHidden.append($('<input>', { type: 'hidden', name: 'invoice_ids[]', value: id }));
                        nearbyList.push(
                            '<div class="d-flex justify-content-between py-1 border-bottom">' +
                            '<span><strong>' + $('<div>').text(item.number).html() + '</strong> &mdash; ' + $('<div>').text(item.customerName).html() + '</span>' +
                            '<span class="fw-semibold">' + formatRupiah(item.subtotal) + '</span>' +
                            '</div>'
                        );
                    }
                });
                $('#selected-nearby-count').text(nearbyCount);
                $('#modal-nearby-count').text(nearbyCount);
                $('#btn-open-merge-nearby').prop('disabled', nearbyCount === 0);
                $('#modal-nearby-list').html(nearbyList.length ? nearbyList.join('') : 'Belum ada TT Nearby dipilih.');
                $('#modal-nearby-subtotal').text(formatRupiah(nearbySub));
                $('#nearby-merge-faktur-group').toggle($('#nearby-merge-tax-type').val() === 'sjb_pajak');
            }

            if ($('#btn-open-transfer-merge-sjb').length) {
                $('#selected-js-count').text(jsCount);
                $('#modal-js-count').text(jsCount);
                $('#btn-open-transfer-merge-sjb').prop('disabled', jsCount === 0);
                $('#modal-js-list').html(listHtml.length ? listHtml.join('') : 'Belum ada invoice dipilih.');

                const isPajak = $('#transfer-target-type').val() === 'sjb_pajak';
                const ppn = isPajak ? Math.round(subtotal * 0.11) : 0;
                const grandTotal = subtotal + ppn;

                $('#modal-js-subtotal').text(formatRupiah(subtotal));
                $('#modal-js-ppn').text(formatRupiah(ppn));
                $('#modal-js-grandtotal').text(formatRupiah(grandTotal));
                $('#transfer-faktur-group').toggle(isPajak);

                if (firstCustomerId && !$('#transfer-customer-id').data('userChanged')) {
                    $('#transfer-customer-id').val(firstCustomerId);
                }
            }
        }

        $(document).on('change', '.js-invoice-checkbox', function () {
            const $cb = $(this);
            const id = String($cb.val());
            if ($cb.is(':checked')) {
                selectedMap.set(id, {
                    taxType: String($cb.data('tax-type') || ''),
                    isDraft: String($cb.data('is-draft') || '') === '1',
                    orderId: String($cb.data('order-id') || ''),
                    number: $cb.data('invoice-number') || id,
                    customerId: String($cb.data('customer-id') || ''),
                    customerName: $cb.data('customer-name') || '-',
                    subtotal: parseFloat($cb.data('subtotal')) || 0,
                    printUrl: $cb.data('print-url') || '',
                });
            } else {
                selectedMap.delete(id);
                $('#select-all-js-invoices').prop('checked', false);
            }
            refreshSelectionUI();
        });

        $('#select-all-js-invoices').on('change', function () {
            const checked = $(this).is(':checked');
            $('.js-invoice-checkbox').each(function () {
                $(this).prop('checked', checked).trigger('change');
            });
        });

        $('#btn-print-selected-invoices').on('click', function () {
            const draftIds = [];
            const nonDraftUrls = [];

            selectedMap.forEach(function (item) {
                if (item.isDraft && item.orderId) {
                    draftIds.push(item.orderId);
                } else if (item.printUrl) {
                    nonDraftUrls.push(item.printUrl);
                }
            });

            if (draftIds.length > 0) {
                const batchUrl = '{{ route('sales-finance.draft.print-batch') }}?ids=' + encodeURIComponent(draftIds.join(','));
                window.open(batchUrl, '_blank');
            }

            nonDraftUrls.forEach(function (url) {
                window.open(url, '_blank');
            });
        });

        $('#nearby-merge-tax-type').on('change', function () {
            $('#nearby-merge-faktur-group').toggle($(this).val() === 'sjb_pajak');
        });

        $('#transfer-target-type').on('change', refreshSelectionUI);
        $('#transfer-customer-id').on('change', function () {
            $(this).data('userChanged', true);
        });

        $('#formTransferMergeJsToSjb').on('submit', function () {
            const $btn = $('#btn-submit-transfer-merge-sjb');
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
        });

        @if(auth()->user()?->canConfirmPayment())
        // Modal Konfirmasi Pembayaran Finance langsung dari daftar Invoice JS / SJB / Nearby
        let sfActiveTaxType = 'sjb_non_pajak';
        let sfActiveOutstanding = 0;

        function formatIdrSfModal(value) {
            const num = Number(value) || 0;
            const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
            return 'Rp ' + new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: hasDecimals ? 2 : 0,
                maximumFractionDigits: hasDecimals ? 2 : 0
            }).format(num);
        }

        function updateSfModalCashChange() {
            const method = $('#sf-modal-payment-method').val();
            const roundingType = $('#sf-modal-rounding-type').val() || 'none';
            const roundingAmount = Math.max(0, parseFloat($('#sf-modal-rounding-amount').val()) || 0);
            const inputVal = Math.max(0, parseFloat($('#sf-modal-payment-amount').val()) || 0);

            if (method === 'cash' && roundingType !== 'overpayment') {
                $('#sf-modal-amount-label').html('Uang Tunai Diterima (Rp) <span class="text-danger">*</span>');
                $('#sf-modal-cash-hint').show();
                $('#btn-sf-modal-exact-cash').show();
                $('#sf-modal-cash-change-box').show();
                $('#sf-modal-payment-amount').removeAttr('max');

                const netDue = roundingType === 'underpayment'
                    ? Math.max(0, Math.round((sfActiveOutstanding - roundingAmount) * 100) / 100)
                    : Math.round(sfActiveOutstanding * 100) / 100;
                const booked = Math.min(inputVal, netDue);
                const change = Math.max(0, Math.round((inputVal - netDue) * 100) / 100);
                const remaining = Math.max(0, Math.round((netDue - inputVal) * 100) / 100);

                $('#sf-cash-net-due').text(formatIdrSfModal(netDue));
                $('#sf-cash-received').text(formatIdrSfModal(inputVal));
                $('#sf-cash-booked').text(formatIdrSfModal(booked));

                if (change > 0) {
                    $('#sf-cash-change-label').text('Kembalian');
                    $('#sf-cash-change-amount').removeClass('text-warning').addClass('text-success').text(formatIdrSfModal(change));
                } else if (remaining > 0) {
                    $('#sf-cash-change-label').text('Sisa Belum Terbayar (Sebagian)');
                    $('#sf-cash-change-amount').removeClass('text-success').addClass('text-warning').text(formatIdrSfModal(remaining));
                } else {
                    $('#sf-cash-change-label').text('Kembalian');
                    $('#sf-cash-change-amount').removeClass('text-warning').addClass('text-success').text('Rp 0 (Uang Pas)');
                }
            } else {
                $('#sf-modal-amount-label').html('Jumlah Pembayaran (Rp) <span class="text-danger">*</span>');
                $('#sf-modal-cash-hint').hide();
                $('#btn-sf-modal-exact-cash').hide();
                $('#sf-modal-cash-change-box').hide();
                if (sfActiveOutstanding > 0 && roundingType !== 'overpayment') {
                    $('#sf-modal-payment-amount').attr('max', sfActiveOutstanding);
                } else {
                    $('#sf-modal-payment-amount').removeAttr('max');
                }
            }
        }

        function toggleSfPaymentGiro() {
            const method = $('#sf-modal-payment-method').val();
            if (method === 'giro') {
                $('#sf-modal-giro-fields').slideDown(200);
                $('#sf-modal-giro-bank, #sf-modal-giro-number, #sf-modal-giro-due-date').prop('required', true);
            } else {
                $('#sf-modal-giro-fields').slideUp(200);
                $('#sf-modal-giro-bank, #sf-modal-giro-number, #sf-modal-giro-due-date').prop('required', false);
            }

            if (method === 'cash' && !$('#sf-modal-receiving-account').val()) {
                $('#sf-modal-receiving-account').val(sfActiveTaxType === 'js' ? 'js' : 'sjb').trigger('change');
            }

            updateSfModalCashChange();
        }

        $('#sf-modal-payment-method').on('change', toggleSfPaymentGiro);
        $('#sf-modal-payment-amount, #sf-modal-rounding-type, #sf-modal-rounding-amount').on('input change', updateSfModalCashChange);
        $('#btn-sf-modal-exact-cash').on('click', function () {
            const roundingType = $('#sf-modal-rounding-type').val() || 'none';
            const roundingAmount = Math.max(0, parseFloat($('#sf-modal-rounding-amount').val()) || 0);
            const netDue = roundingType === 'underpayment'
                ? Math.max(0, Math.round((sfActiveOutstanding - roundingAmount) * 100) / 100)
                : Math.round(sfActiveOutstanding * 100) / 100;
            $('#sf-modal-payment-amount').val(netDue).trigger('input');
        });

        $('#sfConfirmPaymentForm').on('submit', function () {
            $('#btn-submit-sf-confirm-payment').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
        });

        $(document).on('click', '.btn-sf-confirm-payment', function (e) {
            e.preventDefault();
            const $btn = $(this);
            const action = $btn.data('action');
            const id = $btn.data('id');
            const number = $btn.data('number') || '-';
            const customer = $btn.data('customer') || '-';
            const outstanding = parseFloat($btn.data('outstanding')) || 0;
            sfActiveOutstanding = outstanding;
            sfActiveTaxType = String($btn.data('tax-type') || 'sjb_non_pajak');

            $('#sfConfirmPaymentForm').attr('action', action);
            $('#sf-modal-invoice-id').val(id);
            $('#sf-modal-invoice-number').text(number);
            $('#sf-modal-customer-name').text(customer);
            $('#sf-modal-outstanding-display').text(formatRupiah(outstanding));
            $('#sf-modal-payment-amount').val(outstanding).removeAttr('max');
            $('#sf-modal-rounding-type').val('none');
            $('#sf-modal-rounding-amount').val(0);
            $('#sf-modal-payment-method').val('');
            $('#sf-modal-receiving-account').val('');
            $('#sf-modal-reference').val('');
            $('#sf-modal-notes').val('');
            $('#btn-submit-sf-confirm-payment').prop('disabled', false).html('<i class="feather icon-check me-1"></i> Konfirmasi Pembayaran');
            toggleSfPaymentGiro();

            if (typeof $.fn.modal !== 'undefined') {
                $('#sfConfirmPaymentModal').modal('show');
            } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                new bootstrap.Modal(document.getElementById('sfConfirmPaymentModal')).show();
            }
        });
        @endif

    });

</script>

@endpush