@extends('layouts.dashboard',
[
    'title' => 'Edit Warehouse Task',
    'pageTitle' => 'Warehouse Task',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('warehouse-task.index').'">Warehouse Task</a></li><li class="breadcrumb-item">Edit Warehouse Task</li>'
])

@section('content')

<div class="row justify-content-center">
    <div class="col-xl-10 col-lg-11">
        <div class="card">

            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="mb-1">Edit Warehouse Task: {{ $warehouseTask->id }}</h5>
                    <small class="text-muted">
                        Status:
                        <span class="font-monospace">{{ $warehouseTask->status }}</span>
                    </small>
                </div>

                <a href="{{ route('warehouse-task.index') }}" class="btn btn-outline-secondary btn-sm">
                    Kembali
                </a>
            </div>

            <div class="card-body">

                <x-dashboard.form-alerts />

                <form method="POST" action="{{ route('warehouse-task.update', $warehouseTask->id) }}">
                    @csrf
                    @method('PUT')

                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label class="form-label">ID Task</label>
                            <input type="text"
                                   class="form-control"
                                   value="{{ $warehouseTask->id }}"
                                   disabled>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">
                                Sales Order <span class="text-danger">*</span>
                            </label>

                            <select name="sales_order_id"
                                    class="form-select @error('sales_order_id') is-invalid @enderror"
                                    required>
                                <option value="">Pilih Sales Order</option>

                                @foreach($salesOrders as $salesOrder)
                                    <option value="{{ $salesOrder->id }}"
                                        {{ old('sales_order_id', $warehouseTask->sales_order_id) == $salesOrder->id ? 'selected' : '' }}>
                                        {{ $salesOrder->id }}
                                    </option>
                                @endforeach
                            </select>

                            @error('sales_order_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label class="form-label">
                                Invoice <span class="text-danger">*</span>
                            </label>

                            <select name="invoice_id"
                                    class="form-select @error('invoice_id') is-invalid @enderror"
                                    required>
                                <option value="">Pilih Invoice</option>

                                @foreach($invoices as $invoice)
                                    <option value="{{ $invoice->id }}"
                                        {{ old('invoice_id', $warehouseTask->invoice_id) == $invoice->id ? 'selected' : '' }}>
                                        {{ $invoice->invoice_number ?: $invoice->id }}
                                    </option>
                                @endforeach
                            </select>

                            @error('invoice_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">
                                PIC Gudang
                            </label>

                            <input type="text"
                                   name="assigned_to"
                                   class="form-control @error('assigned_to') is-invalid @enderror"
                                   value="{{ old('assigned_to', $warehouseTask->assigned_to) }}"
                                   placeholder="Masukkan nama PIC gudang">

                            @error('assigned_to')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Pembuat SO</label>
                            <input type="text"
                                   class="form-control bg-light fw-semibold"
                                   value="{{ $warehouseTask->so_creator_name ?: '-' }}"
                                   readonly>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Tanggal Order / Invoice</label>
                            <input type="text"
                                   class="form-control bg-light"
                                   value="{{ $warehouseTask->salesOrder?->order_date ? $warehouseTask->salesOrder->order_date->format('d/m/Y') : ($warehouseTask->invoice?->invoice_date ? \Carbon\Carbon::parse($warehouseTask->invoice->invoice_date)->format('d/m/Y') : '-') }}"
                                   readonly>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Tanggal Dibuat Task</label>
                            <input type="text"
                                   class="form-control bg-light"
                                   value="{{ $warehouseTask->created_at ? $warehouseTask->created_at->format('d/m/Y H:i') : '-' }}"
                                   readonly>
                        </div>
                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label class="form-label">
                                Status <span class="text-danger">*</span>
                            </label>

                            <select name="status"
                                    class="form-select @error('status') is-invalid @enderror"
                                    required>
                                <option value="waiting" {{ old('status', $warehouseTask->status) == 'waiting' ? 'selected' : '' }}>
                                    Waiting
                                </option>

                                <option value="process" {{ old('status', $warehouseTask->status) == 'process' ? 'selected' : '' }}>
                                    Process
                                </option>

                                <option value="completed" {{ old('status', $warehouseTask->status) == 'completed' ? 'selected' : '' }}>
                                    Completed
                                </option>
                            </select>

                            @error('status')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">
                                Note
                            </label>

                            <textarea name="note"
                                      class="form-control @error('note') is-invalid @enderror"
                                      rows="3"
                                      placeholder="Catatan task gudang">{{ old('note', $warehouseTask->note) }}</textarea>

                            @error('note')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>

                    {{-- Rincian Barang yang Dipesan dalam Task --}}
                    @php
                        $orderedItems = $warehouseTask->ordered_items;
                    @endphp
                    <div class="card border my-3">
                        <div class="card-header bg-light py-2 d-flex align-items-center justify-content-between">
                            <h6 class="mb-0 fw-bold"><i class="feather icon-package me-1 text-primary"></i> Rincian Barang yang Dipesan</h6>
                            <span class="badge bg-primary">{{ $orderedItems->count() }} Item Barang</span>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-striped align-middle mb-0">
                                    <thead class="table-light small">
                                        <tr>
                                            <th style="width: 40px;" class="text-center">#</th>
                                            <th>Kode Barang / SKU</th>
                                            <th>Nama Barang</th>
                                            <th class="text-center">Qty</th>
                                            <th>Satuan</th>
                                            <th>Lokasi Rak</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($orderedItems as $idx => $it)
                                            <tr>
                                                <td class="text-center text-muted small">{{ $idx + 1 }}</td>
                                                <td><code>{{ $it->product_code ?: '-' }}</code></td>
                                                <td><span class="fw-semibold text-dark">{{ $it->product_name }}</span></td>
                                                <td class="text-center fw-bold">{{ number_format($it->quantity) }}</td>
                                                <td>{{ $it->unit ?? 'pcs' }}</td>
                                                <td>
                                                    <select name="item_racks[{{ $it->id }}]" class="form-select form-select-sm">
                                                        <option value="">-- Default / Multi Rak --</option>
                                                        @foreach(($racks ?? collect()) as $rk)
                                                            <option value="{{ $rk->rak_kode }}" @selected($it->rack_id === $rk->rak_kode)>
                                                                {{ $rk->rak_kode }} ({{ strtoupper($rk->gudang ?: '-') }} - {{ $rk->location ?: '-' }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center text-muted py-3">Tidak ada data rincian barang untuk task ini.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            Update Warehouse Task
                        </button>

                        <a href="{{ route('warehouse-task.print', $warehouseTask->id) }}" class="btn btn-outline-info">
                            <i class="feather icon-printer me-1"></i> Cetak Task
                        </a>

                        <a href="{{ route('warehouse-task.index') }}" class="btn btn-outline-secondary">
                            Batal
                        </a>
                    </div>

                </form>

            </div>

        </div>
    </div>
</div>

@endsection